<?php

namespace Database\Seeders;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemProcessadoPor;
use App\Enums\MensagemTipo;
use App\Models\Agendamento;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Lembrete;
use App\Models\Servico;
use Illuminate\Database\Seeder;

class AgendamentoSeeder extends Seeder
{
    /**
     * Agendamentos passados (histórico), de hoje (grades variadas p/ dashboard)
     * e futuros — sempre com serviços anexados na pivot (preco_cobrado).
     * Também semeia lembretes e conversas de WhatsApp p/ as páginas demo.
     */
    public function run(): void
    {
        $clientes  = Cliente::where('barbearia_id', 1)->get();
        $barbeiros = Barbeiro::where('barbearia_id', 1)->get();
        $servicos  = Servico::where('barbearia_id', 1)->ativo()->get();

        if ($clientes->isEmpty() || $barbeiros->isEmpty() || $servicos->isEmpty()) {
            return;
        }

        // Anexa 1-2 serviços com preço cobrado (pivot agendamento_servicos)
        $anexarServicos = function (Agendamento $agendamento) use ($servicos): void {
            $escolhidos = $servicos->random(min(fake()->numberBetween(1, 2), $servicos->count()));

            foreach ($escolhidos as $servico) {
                $agendamento->servicos()->attach($servico->id, [
                    'preco_cobrado' => $servico->preco,
                ]);
            }
        };

        // Horários variados (factory fixa 10:00–11:00)
        $horarios = [
            'horario_inicio' => fn () => sprintf('%02d:00', fake()->numberBetween(9, 17)),
            'horario_fim'    => fn (array $attributes) => sprintf(
                '%02d:00',
                min(20, (int) substr((string) $attributes['horario_inicio'], 0, 2) + 1)
            ),
        ];

        // Histórico — status variados
        Agendamento::factory()
            ->count(30)
            ->afterCreating($anexarServicos)
            ->create([
                'barbearia_id' => 1,
                'cliente_id'   => fn () => $clientes->random()->id,
                'barbeiro_id'  => fn () => $barbeiros->random()->id,
                'data'         => fn () => fake()->dateTimeBetween('-30 days', '-1 day')->format('Y-m-d'),
                'status'       => fn () => fake()->randomElement([
                    AgendamentoStatus::Concluido,
                    AgendamentoStatus::Cancelado,
                    AgendamentoStatus::NoShow,
                ]),
            ] + $horarios);

        // Hoje — agenda com todas as fases p/ dashboard e transições de status
        $agendaHoje = [
            ['09:00' => AgendamentoStatus::Pendente],
            ['10:00' => AgendamentoStatus::Confirmado],
            ['11:00' => AgendamentoStatus::EmAndamento],
            ['14:00' => AgendamentoStatus::Confirmado],
            ['16:00' => AgendamentoStatus::Pendente],
            ['18:00' => AgendamentoStatus::Concluido],
        ];

        foreach ($agendaHoje as $slot) {
            $inicio = array_key_first($slot);
            $status = $slot[$inicio];

            Agendamento::factory()
                ->afterCreating($anexarServicos)
                ->create([
                    'barbearia_id'   => 1,
                    'cliente_id'     => fn () => $clientes->random()->id,
                    'barbeiro_id'    => fn () => $barbeiros->random()->id,
                    'data'           => now()->format('Y-m-d'),
                    'horario_inicio' => $inicio,
                    'horario_fim'    => sprintf('%02d:00', (int) substr($inicio, 0, 2) + 1),
                    'status'         => $status,
                    'origem'         => $status === AgendamentoStatus::Pendente
                        ? AgendamentoOrigem::Whatsapp
                        : AgendamentoOrigem::Admin,
                ]);
        }

        // Futuros — para testar lembretes
        $futuros = Agendamento::factory()
            ->count(10)
            ->afterCreating($anexarServicos)
            ->create([
                'barbearia_id' => 1,
                'cliente_id'   => fn () => $clientes->random()->id,
                'barbeiro_id'  => fn () => $barbeiros->random()->id,
                'data'         => fn () => fake()->dateTimeBetween('+1 day', '+14 days')->format('Y-m-d'),
                'status'       => AgendamentoStatus::Pendente,
            ] + $horarios);

        $this->semearLembretes($futuros);
        $this->semearConversas($clientes);
    }

    /**
     * Lembretes 24h (enviados) e 1h (pendentes) para os futuros,
     * confirmação p/ os confirmados de hoje e um com erro p/ demo.
     *
     * @param  \Illuminate\Support\Collection<int, Agendamento>  $futuros
     */
    private function semearLembretes($futuros): void
    {
        foreach ($futuros as $agendamento) {
            Lembrete::create([
                'barbearia_id'   => $agendamento->barbearia_id,
                'agendamento_id' => $agendamento->id,
                'tipo'           => LembreteTipo::VinteQuatroHoras,
                'status'         => LembreteStatus::Enviado,
                'enviado_em'     => \Illuminate\Support\Carbon::parse($agendamento->data)->subDay(),
            ]);

            Lembrete::create([
                'barbearia_id'   => $agendamento->barbearia_id,
                'agendamento_id' => $agendamento->id,
                'tipo'           => LembreteTipo::UmaHora,
                'status'         => LembreteStatus::Pendente,
            ]);
        }

        // Um lembrete com erro (badge "Erro" na página de lembretes)
        if ($futuros->isNotEmpty()) {
            Lembrete::create([
                'barbearia_id'   => $futuros->first()->barbearia_id,
                'agendamento_id' => $futuros->first()->id,
                'tipo'           => LembreteTipo::Confirmacao,
                'status'         => LembreteStatus::Erro,
                'erro_msg'       => 'Timeout da Evolution API ao enviar mensagem.',
            ]);
        }

        // Confirmações já enviadas para os confirmados de hoje
        foreach (Agendamento::where('status', AgendamentoStatus::Confirmado)->take(2)->get() as $agendamento) {
            Lembrete::create([
                'barbearia_id'   => $agendamento->barbearia_id,
                'agendamento_id' => $agendamento->id,
                'tipo'           => LembreteTipo::Confirmacao,
                'status'         => LembreteStatus::Enviado,
                'enviado_em'     => now(),
            ]);
        }
    }

    /**
     * Conversas de WhatsApp de demonstração com mensagens trocadas.
     *
     * @param  \Illuminate\Support\Collection<int, Cliente>  $clientes
     */
    private function semearConversas($clientes): void
    {
        $roteiros = [
            ['status' => ConversaStatus::Ativa, 'modo' => ConversaModo::Llm, 'mensagens' => [
                [MensagemDirecao::Entrada, 'Oi! Ainda tem horário hoje pra cortar?', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'Olá! Temos às 09h, 16h e 18h com nosso time. Qual prefere?', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Entrada, 'O das 16h tá bom!', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'Reservado! ✂️ Hoje às 16h. Enviamos um lembrete antes. Até lá!', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
            ]],
            ['status' => ConversaStatus::Concluida, 'modo' => ConversaModo::Llm, 'mensagens' => [
                [MensagemDirecao::Entrada, 'Boa tarde, consigo remarcar meu horário de sexta?', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'Boa tarde! Claro. Qual horário prefere no sábado?', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Entrada, 'Sábado às 10h', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'Remarcado pra sábado às 10h com o Pedro. ✂️', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
            ]],
            ['status' => ConversaStatus::Ativa, 'modo' => ConversaModo::Menu, 'mensagens' => [
                [MensagemDirecao::Entrada, 'quero saber os precos', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, "Escolha uma opção:\n1 - Preços\n2 - Meus horários\n3 - Falar com a barbearia", MensagemProcessadoPor::Menu, MensagemTipo::Menu],
            ]],
            ['status' => ConversaStatus::Concluida, 'modo' => ConversaModo::Llm, 'mensagens' => [
                [MensagemDirecao::Entrada, 'Bom dia! Quero um corte + barba pro amanhã as 10h', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'Bom dia! Corte + barba às 10h amanhã com o João. Confirmado ✅', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
            ]],
            ['status' => ConversaStatus::Abandonada, 'modo' => ConversaModo::Llm, 'mensagens' => [
                [MensagemDirecao::Entrada, 'quanto custa barba', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
                [MensagemDirecao::Saida, 'A barba custa R$ 25,00. Quer agendar?', MensagemProcessadoPor::Llm, MensagemTipo::Texto],
            ]],
        ];

        foreach ($roteiros as $i => $roteiro) {
            $cliente = $clientes->get($i % max(1, min(5, $clientes->count())));

            if (! $cliente) {
                continue;
            }

            $conversa = Conversa::create([
                'barbearia_id' => $cliente->barbearia_id,
                'cliente_id'   => $cliente->id,
                'status'       => $roteiro['status'],
                'modo'         => $roteiro['modo'],
                'canal'        => 'whatsapp',
                'contexto'     => $roteiro['status'] === ConversaStatus::Ativa
                    ? ['intencao' => 'agendar', 'servico' => 'corte']
                    : null,
                'tentativas_llm' => $roteiro['modo'] === ConversaModo::Menu ? 2 : 0,
            ]);

            foreach ($roteiro['mensagens'] as [$direcao, $conteudo, $processadoPor, $tipo]) {
                $conversa->mensagens()->create([
                    'barbearia_id'   => $conversa->barbearia_id,
                    'direcao'        => $direcao,
                    'conteudo'       => $conteudo,
                    'tipo'           => $tipo,
                    'processado_por' => $direcao === MensagemDirecao::Entrada ? $processadoPor : null,
                ]);
            }
        }
    }
}
