<?php

namespace App\Machines;

use App\Contracts\WhatsAppSender;
use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemProcessadoPor;
use App\Enums\MensagemTipo;
use App\Exceptions\DecisionClientException;
use App\Machines\Support\CalendarioGateway;
use App\Models\Agendamento;
use App\Models\Barbeiro;
use App\Models\Conversa;
use App\Models\Mensagem;
use App\Models\Servico;
use App\Services\LLM\Decision;
use App\Services\LLM\DecisionClientFactory;
use App\Services\LLM\Question;
use App\Services\LLM\TipoPergunta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Máquina do agendamento guiado por WhatsApp.
 *
 * O bot NÃO é chat livre: cada turno envia ao clef (System One API da Ollama,
 * cloud) um `state` — texto da conversa — e UMA pergunta tipada (choice/noul).
 * O clef devolve a decisão e o mapeamento rótulo => entidade é FEITO AQUI:
 * as listas são regeneradas do banco a cada turno, na mesma ordem (orderBy id,
 * slots cronológicos) — determinístico e idempotente, nunca vindo do LLM.
 *
 * Trilha LLM: intencao -> escolher_servico -> escolher_barbeiro (opcional,
 * pulada com 0/1 barbeiros) -> escolher_horario -> confirmar -> reservado;
 * consultas/cancelamentos têm estados próprios mínimos. Slot vencido/erro de
 * domínio manda mensagem simpática e VOLTA um estado. Decisão malformada/
 * falha HTTP contam tentativas_llm e, ao atingir Conversa::MAX_TENTATIVAS_LLM,
 * degradam para ConversaModo::Menu (menu de dígitos, processado sem clef).
 *
 * Cada turno: grava Mensagem sai (processado_por llm|menu), envia via
 * WhatsAppSender e marca a mensagem de ENTRADA com o caminho usado — esse
 * marcador também dá idempotência ao ProcessarMensagemLLMJob.
 */
final class AgendamentoFlow
{
    /** Resumo da decisão clef do turno (vai para mensagens.llm_response). */
    private ?array $resumoTurno = null;

    /** Mensagem de entrada do turno (ganha processado_por no 1º responder). */
    private ?Mensagem $entradaTurno = null;

    /** Memoização de listagens por turno (evita listas divergentes no mesmo turno). */
    private ?array $cacheSlotsTurno = null;

    private ?Collection $cacheMeusHorariosTurno = null;

    public function __construct(
        private readonly DecisionClientFactory $decisoes,
        private readonly WhatsAppSender $whatsapp,
        private readonly CalendarioGateway $agenda,
    ) {
    }

    /**
     * Ponto de entrada. O webhook salva (Conversa, Mensagem de entrada com
     * processado_por NULL) e enfileira ProcessarMensagemLLMJob; o comando
     * barbearia:simular-zap chama este método sincronamente.
     */
    public function processar(Mensagem $entrada, Conversa $conversa): void
    {
        $this->resumoTurno = null;
        $this->entradaTurno = $entrada;
        $this->cacheSlotsTurno = null;
        $this->cacheMeusHorariosTurno = null;

        $cliente = $conversa->cliente;
        if ($cliente === null) {
            Log::warning('AgendamentoFlow sem cliente na conversa', ['conversa_id' => $conversa->id]);

            return;
        }

        $contexto = ContextoConversa::fromArray($conversa->contexto);

        // Estados terminais não recebem turno (o webhook abre conversa nova
        // após Concluida); defesa extra para recomeço limpo.
        if ($contexto->estado->terminal()) {
            $contexto = new ContextoConversa();
        }

        try {
            if ($conversa->deveUsarMenu()) {
                $this->processarMenu($conversa, $contexto);

                return;
            }

            $this->processarLlm($conversa, $entrada, $contexto);
        } catch (DecisionClientException $e) {
            $this->registrarFalha($conversa, $contexto, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Erro inesperado no fluxo do agendamento', [
                'conversa_id' => $conversa->id,
                'estado' => $contexto->estado->value,
                'erro' => $e->getMessage(),
            ]);
            $this->voltarUmEstadoComSimpatia($conversa, $contexto);
        }
    }

    // -----------------------------------------------------------------
    // Trilha LLM (clef)
    // -----------------------------------------------------------------

    private function processarLlm(Conversa $conversa, Mensagem $entrada, ContextoConversa $contexto): void
    {
        $pergunta = $this->perguntaDoEstado($conversa, $contexto);

        if ($pergunta === null) {
            return; // turno fechado dentro (salto de estado, vazio ou terminal)
        }

        $decisor = $this->decisoes->criar();
        $decisoes = $decisor->decidir($this->montarState($conversa, $entrada), [$pergunta]);

        $decisao = $decisoes[0];

        // Parse OK -> zera falhas consecutivas (coluna + espelho no contexto).
        $contexto->tentativasLlm = 0;
        $this->resumoTurno = ['estado' => $contexto->estado->value, 'decisao' => $decisao->toArray()];

        $this->rotearDecisao($conversa, $contexto, $decisao);
    }

    /**
     * Pergunta tipada do estado corrente. Primeiro `textoDoEstado` resolve
     * estados vazios/quebrados (podem transitar o estado: saltos sem clef);
     * a pergunta é construída sobre o estado FINAL do turno.
     */
    private function perguntaDoEstado(Conversa $conversa, ContextoConversa $contexto): ?Question
    {
        if ($this->textoDoEstado($conversa, $contexto, 0) === null) {
            return null;
        }

        return match ($contexto->estado) {
            EstadoFluxo::Identificar => new Question(
                'nome',
                TipoPergunta::Noul,
                'A mensagem do cliente contém APENAS o nome próprio dele? (nome de pessoa, 1 a 4 palavras, sem saudação, sem pedido, sem número de menu)',
                [
                    'true'  => 'apenas o nome da pessoa (ex.: "Marcelo")',
                    'false' => 'não é só um nome: contém saudação, pedido/agendamento, número, menu ou outra coisa',
                ],
            ),
            EstadoFluxo::Intencao => new Question(
                'intencao',
                TipoPergunta::Choice,
                'Qual é a intenção do cliente nesta mensagem?',
                [
                    'agendar'   => 'O cliente quer agendar/marcar um novo horário ou serviço',
                    'consultar' => 'O cliente quer ver/conferir os horários que já agendou',
                    'cancelar'  => 'O cliente quer cancelar um horário agendado',
                    'humano'    => 'O cliente quer falar com atendente humano do estabelecimento',
                ],
            ),
            EstadoFluxo::EscolherServico => new Question(
                'servico',
                TipoPergunta::Choice,
                'Qual serviço o cliente quer? Escolha pelo número (rótulo) do menu enviado.',
                $this->criteriaServico($conversa),
            ),
            EstadoFluxo::EscolherBarbeiro => new Question(
                'barbeiro',
                TipoPergunta::Choice,
                'Com qual barbeiro o cliente quer o serviço? O rótulo 1 é "qualquer barbeiro", os demais escolhem por nome.',
                $this->criteriaBarbeiro($conversa),
            ),
            EstadoFluxo::EscolherHorario => new Question(
                'horario',
                TipoPergunta::Choice,
                'Qual dia e horário o cliente quer? Escolha pelo número (rótulo) do menu enviado.',
                $this->criteriaHorario($conversa, $contexto),
            ),
            EstadoFluxo::Confirmar => new Question(
                'confirmar',
                TipoPergunta::Noul,
                'O cliente confirma o agendamento proposto na mensagem anterior?',
                [
                    'true'  => 'Resposta de confirmação (sim / ok / pode / fechado / pode marcar)',
                    'false' => 'Resposta negativa (não / mudei de ideia / outro horário / ainda não)',
                ],
            ),
            EstadoFluxo::CancelarEscolher => new Question(
                'cancelar_escolha',
                TipoPergunta::Choice,
                'Qual dos horários agendados o cliente quer cancelar? Escolha pelo número (rótulo) do menu enviado.',
                $this->criteriaMeusHorarios($conversa),
            ),
            EstadoFluxo::CancelarConfirmar => new Question(
                'cancelar_ok',
                TipoPergunta::Noul,
                'O cliente confirma o cancelamento do horário indicado na mensagem anterior?',
                [
                    'true'  => 'Sim, cancela / desmarca / pode desmarcar',
                    'false' => 'Não cancela / mantém / deixa assim / mudei de ideia',
                ],
            ),
            // Reservado/Consultar/Humano/Menu não recebem decisão.
            default => null,
        };
    }

    /**
     * Interpreta a decisão do clef e avança a máquina, enviando o prompt do
     * novo estado.
     */
    private function rotearDecisao(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        match ($contexto->estado) {
            EstadoFluxo::Identificar => $this->rotearIdentificar($conversa, $contexto, $decisao),
            EstadoFluxo::Intencao => $this->rotearIntencao($conversa, $contexto, $decisao),
            EstadoFluxo::EscolherServico => $this->rotearEscolherServico($conversa, $contexto, $decisao),
            EstadoFluxo::EscolherBarbeiro => $this->rotearEscolherBarbeiro($conversa, $contexto, $decisao),
            EstadoFluxo::EscolherHorario => $this->rotearEscolherHorario($conversa, $contexto, $decisao),
            EstadoFluxo::Confirmar => $this->rotearConfirmar($conversa, $contexto, $decisao),
            EstadoFluxo::CancelarEscolher => $this->rotearCancelarEscolher($conversa, $contexto, $decisao),
            EstadoFluxo::CancelarConfirmar => $this->rotearCancelarConfirmar($conversa, $contexto, $decisao),
            default => $this->recomecarIntencao($conversa, $contexto, 'Vamos recomeçar!'),
        };
    }

    /**
     * Estado do 1º contato (cliente novo / nome genérico no banco).
     *
     * O texto cru da mensagem é o candidato a nome; o clef valida via noul
     * ("é apenas um nome próprio?") porque o System One só responde perguntas
     * tipadas — extração de texto livre não é suportada. Falhas: pergunta 1x
     * com saudação; na 2ª segue SEM travar o agendamento (o nome continua o
     * pushName que o webhook gravou).
     */
    private function rotearIdentificar(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $nome = $this->limparNome((string) ($this->entradaTurno?->conteudo ?? ''));

        if ($decisao->valor === true && $nome !== '') {
            $conversa->cliente?->update(['nome' => $nome]);

            $contexto->estado = EstadoFluxo::Intencao;
            $contexto->tentativasNome = 0;
            $this->persistir($conversa, $contexto);
            $this->responder($conversa, 'Prazer, '.$nome.'! 😊 '.$this->textoIntencao());

            return;
        }

        // 1ª falha: a saudação É a pergunta do nome (é aqui que o cliente a vê).
        if ($contexto->tentativasNome < 1) {
            $contexto->tentativasNome++;
            $this->persistir($conversa, $contexto);
            $this->responder($conversa, $this->textoIdentificar($conversa));

            return;
        }

        // 2ª falha: não trava o agendamento — segue com o nome que já tem.
        $contexto->estado = EstadoFluxo::Intencao;
        $contexto->tentativasNome = 0;
        $this->persistir($conversa, $contexto);
        $this->responder($conversa, 'Sem problema! '.$this->textoIntencao());
    }

    /** Nome a partir da mensagem: espaços colapsados, trim, cap 60 chars. */
    private function limparNome(string $texto): string
    {
        $colapsado = preg_replace('/\s+/u', ' ', $texto) ?? $texto;

        return trim(mb_substr($colapsado, 0, 60));
    }

    private function rotearIntencao(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $intencao = (string) $decisao->valor;

        match ($intencao) {
            'agendar'   => $this->recomecarAgendamento($conversa, $contexto),
            'consultar' => $this->listarMeusHorarios($conversa, $contexto),
            'cancelar'  => $this->iniciarCancelamento($conversa, $contexto),
            'humano'    => $this->repassarHumano($conversa, $contexto),
            default     => $this->registrarFalha($conversa, $contexto, "intencao inesperada: {$intencao}"),
        };
    }

    private function rotearEscolherServico(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $servicos = $this->servicosAtivos($conversa)->take(20)->values();
        $indice = (int) (string) $decisao->valor - 1;

        if ($indice < 0 || $indice >= $servicos->count()) {
            $this->registrarFalha($conversa, $contexto, "servico fora da lista: {$decisao->valor}");

            return;
        }

        $servico = $servicos[$indice];
        $contexto->servicoId = (int) $servico->id;
        $contexto->slot = null;
        $contexto->menu = null;

        $barbeiros = $this->barbeirosAtivos($conversa);
        if ($barbeiros->count() > 1) {
            $contexto->estado = EstadoFluxo::EscolherBarbeiro;
        } else {
            // 0 ou 1 barbeiro: escolha é opcional -> passa direto.
            $contexto->barbeiroId = $barbeiros->count() === 1 ? (int) $barbeiros->first()->id : null;
            $contexto->estado = EstadoFluxo::EscolherHorario;
        }

        $this->persistir($conversa, $contexto);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function rotearEscolherBarbeiro(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $rotulos = [];
        foreach ($this->linhasBarbeiro($this->barbeirosAtivos($conversa)) as $linha) {
            $rotulos[$linha['rotulo']] = $linha['entidade'];
        }

        $rotulo = (string) $decisao->valor;
        if (! array_key_exists($rotulo, $rotulos)) {
            $this->registrarFalha($conversa, $contexto, "barbeiro fora da lista: {$rotulo}");

            return;
        }

        $contexto->barbeiroId = $rotulos[$rotulo];
        $contexto->estado = EstadoFluxo::EscolherHorario;
        $this->persistir($conversa, $contexto);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function rotearEscolherHorario(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $slots = $this->slotsProximos($conversa, $contexto->barbeiroId, $contexto->servicoId);
        $indice = (int) (string) $decisao->valor - 1;

        if ($indice < 0 || $indice >= count($slots)) {
            $this->registrarFalha($conversa, $contexto, "horario fora da lista: {$decisao->valor}");

            return;
        }

        $slot = $slots[$indice]['entidade'];
        $contexto->slot = $slot;
        $contexto->estado = EstadoFluxo::Confirmar;
        $this->persistir($conversa, $contexto);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function rotearConfirmar(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $slot = $contexto->slot;

        if (! $this->slotValido($slot) || (int) $contexto->servicoId === 0) {
            $this->recomecarIntencao($conversa, $contexto, 'Perdi os dados desse agendamento, desculpa!');

            return;
        }

        $barbeiro = $slot['barbeiro_id'] ? $this->barbeiroDaBarbearia($conversa, (int) $slot['barbeiro_id']) : null;

        try {
            $agendamento = $this->agenda->criarAgendamento(
                $conversa->barbearia,
                $conversa->cliente,
                $barbeiro,
                (string) $slot['data'],
                (string) $slot['inicio'],
                (string) $slot['fim'],
                [(int) $contexto->servicoId],
                AgendamentoOrigem::Whatsapp,
            );
        } catch (Throwable $e) {
            // Slot vencido / erro de domínio: simpático e volta um estado.
            Log::notice('Reserva recusada; voltando à escolha de horário', [
                'conversa_id' => $conversa->id,
                'slot' => $slot,
                'erro' => $e->getMessage(),
            ]);
            $this->slotRecusado($conversa, $contexto);

            return;
        }

        $contexto->estado = EstadoFluxo::Reservado;
        $contexto->slot = null;
        $contexto->menu = null;
        $servico = $this->servicoDaBarbearia($conversa, (int) $contexto->servicoId);
        $this->persistir($conversa, $contexto, [
            'status' => ConversaStatus::Concluida,
            'agendamento_id' => $agendamento->id,
        ]);

        $comBarbeiro = $barbeiro ? ' com '.$barbeiro->nome : '';
        $this->responder(
            $conversa,
            'Prontinho! Reservado: '.($servico?->nome ?? 'seu horário')
                .' em '.$this->rotuloRelativo((string) $slot['data'], false)
                .' às '.(string) $slot['inicio'].$comBarbeiro.'.',
            MensagemTipo::Texto,
            MensagemProcessadoPor::Llm
        );
    }

    private function rotearCancelarEscolher(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $agendamentos = $this->agendamentosAtivos($conversa)->values();
        $indice = (int) (string) $decisao->valor - 1;

        if ($indice < 0 || $indice >= count($agendamentos)) {
            $this->registrarFalha($conversa, $contexto, "cancelamento fora da lista: {$decisao->valor}");

            return;
        }

        $escolhido = $agendamentos[$indice];
        $contexto->agendamentoId = (int) $escolhido->id;
        $contexto->menu = null;
        $contexto->estado = EstadoFluxo::CancelarConfirmar;
        $this->persistir($conversa, $contexto);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function rotearCancelarConfirmar(Conversa $conversa, ContextoConversa $contexto, Decision $decisao): void
    {
        $agendamento = $this->agendamentoDoContexto($conversa, $contexto);
        $contexto->menu = null;
        $contexto->agendamentoId = null;
        $contexto->estado = EstadoFluxo::Intencao;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);

        if ($agendamento !== null && $decisao->valor === true) {
            $agendamento->update([
                'status' => AgendamentoStatus::Cancelado,
                'cancelamento_motivo' => 'cancelado pelo cliente via WhatsApp',
            ]);
            $this->responder($conversa, 'Feito! Horário cancelado. Qualquer coisa, manda mensagem aqui.');

            return;
        }

        $this->responder($conversa, 'Fiquei feliz em manter seu horário. Até breve!');
    }

    // -----------------------------------------------------------------
    // Trilha Menu (modo dígitos, pós-falhas do clef; sem LLM)
    // -----------------------------------------------------------------

    private function processarMenu(Conversa $conversa, ContextoConversa $contexto): void
    {
        $texto = trim((string) $this->entradaTurno?->conteudo);
        $sub = $contexto->menu ?? 'menu';

        if ($sub === 'cancelar_escolher') {
            if ($texto === '0') {
                $this->voltarMenuPrincipal($conversa, $contexto);

                return;
            }

            $agendamentos = $this->agendamentosAtivos($conversa)->values();
            $indice = ctype_digit($texto) ? (int) $texto - 1 : -1;

            if ($indice < 0 || $indice >= count($agendamentos)) {
                $this->responder($conversa, 'Responde com o número do horário que quer cancelar (ou 0 pra voltar):'."\n\n".$this->textoMeusHorarios($conversa), MensagemTipo::Menu, MensagemProcessadoPor::Menu);

                return;
            }

            $escolhido = $agendamentos[$indice];
            $contexto->agendamentoId = (int) $escolhido->id;
            $contexto->menu = 'cancelar_confirmar';
            $this->persistir($conversa, $contexto);
            $this->responder($conversa, 'Cancela '.$this->rotuloAgendamento($escolhido).'? Responde 1 pra cancelar, 2 pra manter.', MensagemTipo::Menu, MensagemProcessadoPor::Menu);

            return;
        }

        if ($sub === 'cancelar_confirmar') {
            if (! in_array($texto, ['0', '1', '2'], true)) {
                $this->responder($conversa, 'Responde 1 pra cancelar, 2 pra manter ou 0 pra voltar.', MensagemTipo::Menu, MensagemProcessadoPor::Menu);

                return;
            }

            if ($texto === '0') {
                $this->voltarMenuPrincipal($conversa, $contexto);

                return;
            }

            $agendamento = $this->agendamentoDoContexto($conversa, $contexto);
            $contexto->menu = null;
            $contexto->agendamentoId = null;
            $contexto->estado = EstadoFluxo::Intencao;

            if ($texto === '1' && $agendamento !== null) {
                $agendamento->update([
                    'status' => AgendamentoStatus::Cancelado,
                    'cancelamento_motivo' => 'cancelado pelo cliente via WhatsApp',
                ]);
                $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);
                $this->responder($conversa, 'Feito! Horário cancelado. Qualquer coisa, manda mensagem aqui.', MensagemTipo::Menu, MensagemProcessadoPor::Menu);

                return;
            }

            $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);
            $this->responder($conversa, 'Fiquei feliz em manter seu horário. Até breve!', MensagemTipo::Menu, MensagemProcessadoPor::Menu);

            return;
        }

        // sub = 'menu'
        match (true) {
            $texto === '1' => $this->menuAgendar($conversa, $contexto),
            $texto === '2' => $this->listarMeusHorarios($conversa, $contexto, MensagemTipo::Menu, MensagemProcessadoPor::Menu),
            $texto === '3' => $this->menuIniciarCancelamento($conversa, $contexto),
            $texto === '0' => $this->repassarHumano($conversa, $contexto, MensagemTipo::Menu, MensagemProcessadoPor::Menu),
            default => $this->voltarMenuPrincipal($conversa, $contexto),
        };
    }

    private function menuAgendar(Conversa $conversa, ContextoConversa $contexto): void
    {
        // Reativa o fluxo guiado (clef) zerando as falhas acumuladas.
        $contexto->menu = null;
        $contexto->servicoId = null;
        $contexto->barbeiroId = null;
        $contexto->slot = null;
        $contexto->agendamentoId = null;
        $contexto->tentativasLlm = 0;
        $contexto->estado = EstadoFluxo::EscolherServico;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa, 'modo' => ConversaModo::Llm]);
        $this->enviarPromptDoEstado($conversa, $contexto, MensagemTipo::Menu, MensagemProcessadoPor::Menu);
    }

    private function menuIniciarCancelamento(Conversa $conversa, ContextoConversa $contexto): void
    {
        if ($this->agendamentosAtivos($conversa)->isEmpty()) {
            $this->responder($conversa, 'Não achei nenhum horário ativo seu pra cancelar.', MensagemTipo::Menu, MensagemProcessadoPor::Menu);

            return;
        }

        $contexto->menu = 'cancelar_escolher';
        $this->persistir($conversa, $contexto);
        $this->responder($conversa, 'Escolhe o número do horário que quer cancelar (0 pra voltar):'."\n\n".$this->textoMeusHorarios($conversa), MensagemTipo::Menu, MensagemProcessadoPor::Menu);
    }

    private function voltarMenuPrincipal(Conversa $conversa, ContextoConversa $contexto): void
    {
        $contexto->menu = null;
        $this->persistir($conversa, $contexto);
        $this->responder($conversa, $this->menuTexto(), MensagemTipo::Menu, MensagemProcessadoPor::Menu);
    }

    // -----------------------------------------------------------------
    // Ações compartilhadas (LLM e Menu)
    // -----------------------------------------------------------------

    private function recomecarAgendamento(Conversa $conversa, ContextoConversa $contexto): void
    {
        $contexto->servicoId = null;
        $contexto->barbeiroId = null;
        $contexto->slot = null;
        $contexto->agendamentoId = null;
        $contexto->menu = null;
        $contexto->estado = EstadoFluxo::EscolherServico;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa]);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function recomecarIntencao(Conversa $conversa, ContextoConversa $contexto, string $prefixo): void
    {
        $contexto->menu = null;
        $contexto->slot = null;
        $contexto->estado = EstadoFluxo::Intencao;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa]);
        $this->responder($conversa, $prefixo.' Vamos do começo.'."\n\n".$this->textoIntencao());
    }

    private function listarMeusHorarios(
        Conversa $conversa,
        ContextoConversa $contexto,
        MensagemTipo $tipo = MensagemTipo::Texto,
        MensagemProcessadoPor $por = MensagemProcessadoPor::Llm,
    ): void {
        $contexto->estado = EstadoFluxo::Consultar;
        $contexto->menu = null;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);
        $this->responder($conversa, $this->textoMeusHorarios($conversa), $tipo, $por);
    }

    private function iniciarCancelamento(Conversa $conversa, ContextoConversa $contexto): void
    {
        $contexto->estado = EstadoFluxo::CancelarEscolher;
        $contexto->menu = null;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa]);
        $this->enviarPromptDoEstado($conversa, $contexto);
    }

    private function repassarHumano(
        Conversa $conversa,
        ContextoConversa $contexto,
        MensagemTipo $tipo = MensagemTipo::Texto,
        MensagemProcessadoPor $por = MensagemProcessadoPor::Llm,
    ): void {
        $contexto->estado = EstadoFluxo::Humano;
        $contexto->menu = null;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);
        $this->responder($conversa, 'Certo! Em seguida um atendente humano vai te responder por aqui.', $tipo, $por);
    }

    // -----------------------------------------------------------------
    // Prompts por estado (texto pt-BR do bot; regenerados a cada turno)
    // -----------------------------------------------------------------

    /**
     * Envia o prompt do estado corrente (texto do textoDoEstado).
     * Estados vazios geram texto de simpátia com o prompt do estado anterior.
     */
    private function enviarPromptDoEstado(
        Conversa $conversa,
        ContextoConversa $contexto,
        MensagemTipo $tipo = MensagemTipo::Texto,
        MensagemProcessadoPor $por = MensagemProcessadoPor::Llm,
    ): void {
        $texto = $this->textoDoEstado($conversa, $contexto, 0);

        if ($texto !== null) {
            $this->responder($conversa, $texto, $tipo, $por);
        }
    }

    /**
     * Texto do prompt do estado. Resolve estados incoerentes (dados que
     * sumiram, listas vazias): transita o estado, persiste e devolve o
     * prompt do estado final (com as mensagens de simpátia do caminho).
     * NUNCA envia — quem envia é o chamador. null = estado sem prompt.
     *
     * @return string|null
     */
    private function textoDoEstado(Conversa $conversa, ContextoConversa $contexto, int $profundidade): ?string
    {
        if ($profundidade > 3) {
            return 'Por enquanto estou com problemas na agenda. Tenta de novo mais tarde!';
        }

        switch ($contexto->estado) {
            case EstadoFluxo::Identificar:
                return $this->textoIdentificar($conversa);

            case EstadoFluxo::Intencao:
                return $this->textoIntencao();

            case EstadoFluxo::EscolherServico:
                $linhas = $this->linhasServico($conversa);
                if ($linhas === []) {
                    $this->limparFluxo($contexto, EstadoFluxo::Intencao);
                    $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);

                    return 'Eita, não tem serviço aberto pra agendar agora. Chama por aqui mais tarde!';
                }

                return 'Boa! Escolhe o serviço:'."\n".implode("\n", array_column($linhas, 'texto'));

            case EstadoFluxo::EscolherBarbeiro:
                $barbeiros = $this->barbeirosAtivos($conversa);
                if ($barbeiros->count() <= 1) {
                    // Escolha de barbeiro é opcional: define e avança.
                    $contexto->barbeiroId = $barbeiros->count() === 1 ? (int) $barbeiros->first()->id : null;
                    $contexto->estado = EstadoFluxo::EscolherHorario;
                    $this->persistir($conversa, $contexto);

                    return 'Escolhi '.$this->rotuloBarbeiroDaEscolha($conversa, $contexto).'. '.
                        ($this->textoDoEstado($conversa, $contexto, $profundidade + 1) ?? '');
                }

                return 'Top! Com qual barbeiro?'."\n".implode("\n", array_column($this->linhasBarbeiro($barbeiros), 'texto'));

            case EstadoFluxo::EscolherHorario:
                $slots = $this->slotsProximos($conversa, $contexto->barbeiroId, $contexto->servicoId);
                if ($slots === []) {
                    // Slot vencido/regra de negócio: mensagem simpática e VOLTA um estado.
                    $contexto->estado = $this->estadoAnteriorDe($conversa, EstadoFluxo::EscolherHorario);
                    $contexto->slot = null;
                    $this->persistir($conversa, $contexto);

                    $texto = $this->textoDoEstado($conversa, $contexto, $profundidade + 1);

                    return 'Eita, não achei horário livre nesses próximos dias. Desculpa!'.
                        ($texto !== null ? "\n\n".$texto : '');
                }

                return 'Escolhe um horário:'."\n".implode("\n", array_column($slots, 'texto'));

            case EstadoFluxo::Confirmar:
                if (! $this->slotValido($contexto->slot) || (int) $contexto->servicoId === 0) {
                    $contexto->slot = null;
                    $contexto->estado = EstadoFluxo::EscolherHorario;
                    $this->persistir($conversa, $contexto);

                    return 'Perdi a referência do horário, desculpa! '.
                        ($this->textoDoEstado($conversa, $contexto, $profundidade + 1) ?? '');
                }

                return $this->textoConfirmacao($conversa, $contexto);

            case EstadoFluxo::CancelarEscolher:
                $linhas = $this->linhasMeusHorarios($conversa);
                if ($linhas === []) {
                    $this->limparFluxo($contexto, EstadoFluxo::Intencao);
                    $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);

                    return 'Não achei nenhum horário ativo seu pra cancelar.';
                }

                return 'Escolhe o horário que quer cancelar:'."\n".implode("\n", array_column($linhas, 'texto'));

            case EstadoFluxo::CancelarConfirmar:
                $agendamento = $this->agendamentoDoContexto($conversa, $contexto);
                if ($agendamento === null) {
                    $this->limparFluxo($contexto, EstadoFluxo::Intencao);
                    $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Concluida]);

                    return 'Esse horário já não está mais agendado.';
                }

                return 'Cancela '.$this->rotuloAgendamento($agendamento).'? (sim / não)';

            default:
                $this->limparFluxo($contexto, EstadoFluxo::Intencao);

                return $this->textoIntencao();
        }
    }

    private function textoIntencao(): string
    {
        return 'Podemos: agendar um horário, ver seus horários, cancelar um agendamento ou falar com atendente. O que você prefere?';
    }

    /** Saudação do 1º contato com a pergunta do nome (usa o nome da barbearia). */
    private function textoIdentificar(Conversa $conversa): string
    {
        $nomeBarbearia = (string) ($conversa->barbearia?->nome ?? 'da barbearia');

        return 'Oi! Aqui é do '.$nomeBarbearia.' 😊 Como posso te chamar?';
    }

    private function textoConfirmacao(Conversa $conversa, ContextoConversa $contexto): string
    {
        $servico = $this->servicoDaBarbearia($conversa, (int) $contexto->servicoId);
        $slot = $contexto->slot ?? [];
        $barbeiro = isset($slot['barbeiro_id']) ? $this->barbeiroDaBarbearia($conversa, (int) $slot['barbeiro_id']) : null;

        $descricao = ($servico?->nome ?? 'Seu horário')
            .($barbeiro ? ' com '.$barbeiro->nome : '')
            .' em '.$this->rotuloRelativo((string) $slot['data'], false)
            .' às '.(string) $slot['inicio'];

        return 'Confirma: '.$descricao.'? (sim / não)';
    }

    private function textoMeusHorarios(Conversa $conversa): string
    {
        $agendamentos = $this->agendamentosAtivos($conversa);

        if ($agendamentos->isEmpty()) {
            return 'Você não tem horários marcados.';
        }

        $linhas = [];
        foreach ($agendamentos as $agendamento) {
            $linhas[] = '- '.$this->rotuloAgendamento($agendamento);
        }

        return 'Seus horários:'."\n".implode("\n", $linhas);
    }

    // -----------------------------------------------------------------
    // Listagens rótulo <-> entidade (determinístico, base do mapeamento)
    // -----------------------------------------------------------------

    /** @return list<array{rotulo: string, texto: string, criterio: string}> */
    private function linhasServico(Conversa $conversa): array
    {
        $linhas = [];
        foreach ($this->servicosAtivos($conversa)->take(20)->values() as $indice => $servico) {
            $linhas[] = [
                'rotulo' => (string) ($indice + 1),
                'texto' => ($indice + 1).'. '.$servico->nome.' (R$ '.number_format((float) $servico->preco, 2, ',', '.').')',
                'criterio' => $servico->nome.', R$ '.number_format((float) $servico->preco, 2, ',', '.').', duração '.$servico->duracao_minutos.' minutos',
            ];
        }

        return $linhas;
    }

    /** @return array<string, string> */
    private function criteriaServico(Conversa $conversa): array
    {
        return array_combine(array_column($this->linhasServico($conversa), 'rotulo'), array_column($this->linhasServico($conversa), 'criterio'));
    }

    /**
     * @param  Collection<int, Barbeiro>  $barbeiros
     * @return list<array{rotulo: string, texto: string, criterio: string, entidade: int|null}>
     */
    private function linhasBarbeiro(Collection $barbeiros): array
    {
        $linhas = [[
            'rotulo' => '1',
            'texto' => '1. Qualquer barbeiro',
            'criterio' => 'Qualquer barbeiro disponível (sem preferência do cliente)',
            'entidade' => null,
        ]];

        foreach ($barbeiros->take(24)->values() as $indice => $barbeiro) {
            $linhas[] = [
                'rotulo' => (string) ($indice + 2),
                'texto' => ($indice + 2).'. '.$barbeiro->nome,
                'criterio' => 'Com o barbeiro '.$barbeiro->nome,
                'entidade' => (int) $barbeiro->id,
            ];
        }

        return $linhas;
    }

    /** @return array<string, string> */
    private function criteriaBarbeiro(Conversa $conversa): array
    {
        $linhas = $this->linhasBarbeiro($this->barbeirosAtivos($conversa));

        return array_combine(array_column($linhas, 'rotulo'), array_column($linhas, 'criterio'));
    }

    /**
     * Slots dos próximos dias no formato da AgendaGateway, rotulados
     * 1..n (mais cedo primeiro). Memoizado por turno.
     *
     * @return list<array{rotulo: string, texto: string, criterio: string, entidade: array{data: string, inicio: string, fim: string, barbeiro_id: int|null}}>
     */
    private function slotsProximos(Conversa $conversa, ?int $barbeiroId, ?int $servicoId, int $dias = 5, int $limite = 8): array
    {
        $chave = md5($conversa->id.'|'.(int) $barbeiroId.'|'.(int) $servicoId.'|'.$dias.'|'.$limite);

        if (is_array($this->cacheSlotsTurno) && ($this->cacheSlotsTurno['chave'] ?? null) === $chave) {
            return $this->cacheSlotsTurno['slots'];
        }

        $slots = [];

        if ($servicoId) {
            $barbeiro = $barbeiroId ? $this->barbeiroDaBarbearia($conversa, $barbeiroId) : null;
            $nomes = $this->nomesBarbeiros($conversa);
            $base = today();

            for ($i = 0; $i < $dias && count($slots) < $limite; $i++) {
                $dia = $base->copy()->addDays($i)->toDateString();

                foreach ($this->agenda->consultarSlots($conversa->barbearia, $barbeiro, $dia, [$servicoId]) as $slot) {
                    $rotulo = (string) (count($slots) + 1);
                    $nomeBarbeiro = isset($slot['barbeiro_id']) ? ($nomes[(int) $slot['barbeiro_id']] ?? null) : null;
                    $slots[] = [
                        'rotulo' => $rotulo,
                        'texto' => $rotulo.'. '.$this->rotuloRelativo($dia, true).' às '.$slot['inicio'].($nomeBarbeiro !== null ? ' ('.$nomeBarbeiro.')' : ''),
                        'criterio' => $this->rotuloRelativo($dia, false).' às '.$slot['inicio'].($nomeBarbeiro !== null ? ' com o barbeiro '.$nomeBarbeiro : ''),
                        'entidade' => [
                            'data' => $dia,
                            'inicio' => (string) $slot['inicio'],
                            'fim' => (string) $slot['fim'],
                            'barbeiro_id' => $slot['barbeiro_id'] ?? null,
                        ],
                    ];

                    if (count($slots) >= $limite) {
                        break;
                    }
                }
            }
        }

        $this->cacheSlotsTurno = ['chave' => $chave, 'slots' => $slots];

        return $slots;
    }

    /** @return array<string, string> */
    private function criteriaHorario(Conversa $conversa, ContextoConversa $contexto): array
    {
        $slots = $this->slotsProximos($conversa, $contexto->barbeiroId, $contexto->servicoId);

        return array_combine(array_column($slots, 'rotulo'), array_column($slots, 'criterio'));
    }

    /**
     * Agendamentos ativos do cliente (memoizado por turno).
     *
     * @return Collection<int, Agendamento>
     */
    private function agendamentosAtivos(Conversa $conversa): Collection
    {
        if ($this->cacheMeusHorariosTurno !== null) {
            return $this->cacheMeusHorariosTurno;
        }

        $lista = Agendamento::query()
            ->where('barbearia_id', $conversa->barbearia_id)
            ->where('cliente_id', $conversa->cliente_id)
            ->whereIn('status', [
                AgendamentoStatus::Pendente,
                AgendamentoStatus::Confirmado,
                AgendamentoStatus::EmAndamento,
            ])
            ->orderBy('data')
            ->orderBy('horario_inicio')
            ->limit(20)
            ->get();

        $this->cacheMeusHorariosTurno = $lista;

        return $lista;
    }

    /** @return list<array{rotulo: string, texto: string, criterio: string, entidade: Agendamento}> */
    private function linhasMeusHorarios(Conversa $conversa): array
    {
        $linhas = [];
        foreach ($this->agendamentosAtivos($conversa)->values() as $indice => $agendamento) {
            $linhas[] = [
                'rotulo' => (string) ($indice + 1),
                'texto' => ($indice + 1).'. '.$this->rotuloAgendamento($agendamento),
                'criterio' => $this->rotuloAgendamento($agendamento).' (status '.$agendamento->status->label().')',
                'entidade' => $agendamento,
            ];
        }

        return $linhas;
    }

    /** @return array<string, string> */
    private function criteriaMeusHorarios(Conversa $conversa): array
    {
        $linhas = $this->linhasMeusHorarios($conversa);

        return array_combine(array_column($linhas, 'rotulo'), array_column($linhas, 'criterio'));
    }

    // -----------------------------------------------------------------
    // helpers de domínio
    // -----------------------------------------------------------------

    /** Falha de parse/HTTP do clef: conta e, no limite, degrada para Menu. */
    private function registrarFalha(Conversa $conversa, ContextoConversa $contexto, string $motivo): void
    {
        Log::notice('AgendamentoFlow: decisão não aproveitada', [
            'conversa_id' => $conversa->id,
            'estado' => $contexto->estado->value,
            'motivo' => $motivo,
        ]);

        $contexto->tentativasLlm = min($conversa->tentativas_llm + 1, 255);

        if ($contexto->tentativasLlm >= Conversa::MAX_TENTATIVAS_LLM) {
            // 2 falhas seguidas -> menu de dígitos (sem clef).
            $this->limparFluxo($contexto, EstadoFluxo::Menu);
            $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa, 'modo' => ConversaModo::Menu]);
            $this->responder($conversa, $this->menuTexto(), MensagemTipo::Menu, MensagemProcessadoPor::Menu);

            return;
        }

        $this->persistir($conversa, $contexto);
        $texto = $this->textoDoEstado($conversa, $contexto, 0);
        $this->responder($conversa, 'Opa, me embaralhei um pouco aqui. Vamos tentar de novo!'.($texto !== null ? "\n\n".$texto : ''));
    }

    /** Erro inesperado (gateway/agenda em estados variados). */
    private function voltarUmEstadoComSimpatia(Conversa $conversa, ContextoConversa $contexto): void
    {
        $contexto->estado = $this->estadoAnteriorDe($conversa, $contexto->estado);
        $contexto->slot = null;
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa]);

        $texto = $this->textoDoEstado($conversa, $contexto, 0);
        $this->responder($conversa, 'Eita! Deu um problema aqui pra fechar essa etapa, desculpa!'.($texto !== null ? "\n\n".$texto : ''));
    }

    /** Slot recusado na reserva: mensagem simpática + volta para horário. */
    private function slotRecusado(Conversa $conversa, ContextoConversa $contexto): void
    {
        $contexto->slot = null;
        $contexto->estado = $this->estadoAnteriorDe($conversa, EstadoFluxo::EscolherHorario);
        $this->persistir($conversa, $contexto, ['status' => ConversaStatus::Ativa]);

        $texto = $this->textoDoEstado($conversa, $contexto, 0);
        $this->responder($conversa, 'Essa hora acabou de ser ocupada, desculpa!'.($texto !== null ? "\n\n".$texto : ''));
    }

    /**
     * Estado imediatamente anterior no fluxo guiado; para escolher_horario
     * depende de existir escolha de barbeiro (determinístico pelo banco).
     */
    private function estadoAnteriorDe(Conversa $conversa, EstadoFluxo $estado): EstadoFluxo
    {
        return match ($estado) {
            EstadoFluxo::EscolherHorario => $this->barbeirosAtivos($conversa)->count() > 1
                ? EstadoFluxo::EscolherBarbeiro
                : EstadoFluxo::EscolherServico,
            EstadoFluxo::Confirmar => EstadoFluxo::EscolherHorario,
            EstadoFluxo::CancelarConfirmar => EstadoFluxo::CancelarEscolher,
            default => EstadoFluxo::Intencao,
        };
    }

    private function limparFluxo(ContextoConversa $contexto, EstadoFluxo $estado): void
    {
        $contexto->servicoId = null;
        $contexto->barbeiroId = null;
        $contexto->slot = null;
        $contexto->agendamentoId = null;
        $contexto->menu = null;
        $contexto->estado = $estado;
    }

    // -----------------------------------------------------------------
    // persistência / envio / formatação
    // -----------------------------------------------------------------

    private function persistir(Conversa $conversa, ContextoConversa $contexto, array $extras = []): void
    {
        $conversa->update(array_merge([
            'contexto' => $contexto->toArray(),
            'tentativas_llm' => $contexto->tentativasLlm,
        ], $extras));
    }

    /**
     * Grava a Mensagem de saída, envia via WhatsAppSender (contrato
     * send(string $phone, string $text): void) e marca a mensagem de
     * ENTRADA do turno com o caminho usado (marcador de idempotência).
     */
    private function responder(
        Conversa $conversa,
        string $texto,
        MensagemTipo $tipo = MensagemTipo::Texto,
        MensagemProcessadoPor $por = MensagemProcessadoPor::Llm,
    ): void {
        Mensagem::create([
            'barbearia_id' => $conversa->barbearia_id,
            'conversa_id' => $conversa->id,
            'direcao' => MensagemDirecao::Saida,
            'conteudo' => $texto,
            'tipo' => $tipo,
            'processado_por' => $por,
            'llm_response' => $this->resumoTurno,
        ]);

        $telefone = (string) ($conversa->cliente?->telefone ?? '');
        if ($telefone !== '') {
            $this->whatsapp->send($telefone, $texto);
        }

        if ($this->entradaTurno !== null && $this->entradaTurno->processado_por === null) {
            $this->entradaTurno->update(['processado_por' => $por]);
        }
    }

    /** `state` do clef: última pergunta do bot + mensagem do cliente. */
    private function montarState(Conversa $conversa, Mensagem $entrada): string
    {
        $ultimaSaida = $conversa->mensagens()
            ->where('direcao', MensagemDirecao::Saida->value)
            ->orderByDesc('id')
            ->value('conteudo');

        $partes = [];
        if (is_string($ultimaSaida) && $ultimaSaida !== '') {
            $partes[] = 'PERGUNTA ATUAL DO BOT: '.$ultimaSaida;
        }
        $partes[] = 'MENSAGEM DO CLIENTE: '.trim((string) $entrada->conteudo);

        return implode("\n", $partes);
    }

    private function menuTexto(): string
    {
        return 'Desculpe, tô com dificuldade de entender pelo texto. Digita o número:'
            ."\n".'1 - agendar horário'
            ."\n".'2 - meus horários'
            ."\n".'3 - cancelar horário'
            ."\n".'0 - falar com humano';
    }

    // -----------------------------------------------------------------
    // lookups de entidades da barbearia
    // -----------------------------------------------------------------

    /** @return Collection<int, Servico> */
    private function servicosAtivos(Conversa $conversa): Collection
    {
        return $conversa->barbearia->servicos()
            ->where('ativo', true)
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, Barbeiro> */
    private function barbeirosAtivos(Conversa $conversa): Collection
    {
        return $conversa->barbearia->barbeiros()
            ->where('ativo', true)
            ->orderBy('id')
            ->get();
    }

    private function barbeiroDaBarbearia(Conversa $conversa, int $id): ?Barbeiro
    {
        return Barbeiro::query()
            ->where('barbearia_id', $conversa->barbearia_id)
            ->where('id', $id)
            ->where('ativo', true)
            ->first();
    }

    private function servicoDaBarbearia(Conversa $conversa, int $id): ?Servico
    {
        return Servico::query()
            ->where('barbearia_id', $conversa->barbearia_id)
            ->where('id', $id)
            ->where('ativo', true)
            ->first();
    }

    /** @return array<int, string> id => nome */
    private function nomesBarbeiros(Conversa $conversa): array
    {
        return $conversa->barbearia->barbeiros()
            ->where('ativo', true)
            ->pluck('nome', 'id')
            ->all();
    }

    private function rotuloBarbeiroDaEscolha(Conversa $conversa, ContextoConversa $contexto): string
    {
        $nome = $contexto->barbeiroId
            ? ($this->nomesBarbeiros($conversa)[$contexto->barbeiroId] ?? null)
            : null;

        return $nome !== null ? 'o barbeiro '.$nome : 'o primeiro barbeiro disponível';
    }

    private function agendamentoDoContexto(Conversa $conversa, ContextoConversa $contexto): ?Agendamento
    {
        $id = (int) ($contexto->agendamentoId ?? 0);
        if ($id === 0) {
            return null;
        }

        return Agendamento::query()
            ->where('barbearia_id', $conversa->barbearia_id)
            ->where('cliente_id', $conversa->cliente_id)
            ->whereIn('status', [
                AgendamentoStatus::Pendente,
                AgendamentoStatus::Confirmado,
                AgendamentoStatus::EmAndamento,
            ])
            ->find($id);
    }

    private function slotValido(mixed $slot): bool
    {
        return is_array($slot)
            && isset($slot['data'], $slot['inicio'], $slot['fim'])
            && is_string($slot['data'])
            && is_string($slot['inicio'])
            && $slot['data'] !== ''
            && $slot['inicio'] !== '';
    }

    /**
     * Rótulo humano do dia: "Hoje", "Amanhã" ou "Sábado (27/07)".
     */
    private function rotuloRelativo(string $data, bool $curto): string
    {
        $dia = Carbon::parse($data);

        if ($dia->isToday()) {
            return 'Hoje';
        }

        if ($dia->isTomorrow()) {
            return 'Amanhã';
        }

        $semanaCurta = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
        $semanaLonga = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
        $indice = (int) $dia->format('w');

        return ($curto ? $semanaCurta[$indice] : $semanaLonga[$indice]).' ('.$dia->format('d/m').')';
    }

    private function rotuloAgendamento(Agendamento $agendamento): string
    {
        $servicos = $agendamento->servicos->pluck('nome')->implode(' + ');
        $data = Carbon::parse($agendamento->data instanceof \DateTimeInterface ? $agendamento->data->format('Y-m-d') : (string) $agendamento->data);

        $rotulos = $servicos !== '' ? $servicos : 'Agendamento';

        return $rotulos.', '.$this->rotuloRelativo($data->toDateString(), true).' às '.(string) $agendamento->horario_inicio?->format('H:i');
    }
}
