<?php

namespace App\Actions\Agendamento;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Events\AgendamentoCriado;
use App\Exceptions\SlotIndisponivelException;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Cliente;
use App\Models\Servico;
use App\Scheduling\AvailabilityEngine;
use App\Scheduling\Slot;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Criação transacional anti-overbooking (D4, tasks/plan.md Task 1.2).
 *
 * Fluxo:
 *  1. valida serviços/barbeiro da barbearia e normaliza o telefone (E.164 simples);
 *  2. pré-verifica o slot FORA da transação (fail-fast barato);
 *  3. dentro de DB::transaction: lockForUpdate nos agendamentos ativos do dia
 *     da barbearia → revalida o slot com a engine usando dados frescos → e só
 *     então find-or-create do cliente + insert + pivot. Se o slot sumiu,
 *     lança SlotIndisponivelException SEM gravar nada;
 *  4. dispara o evento AgendamentoCriado após o commit.
 *
 * Reserva "qualquer barbeiro": o barbeiro resolvido (primeiro livre) é gravado
 * no agendamento — assim colisões futuras são por barbeiro concreto.
 *
 * Nota (D9): SQLite (:memory:) não implementa FOR UPDATE — nos testes o lock
 * é no-op; a corrida real de overbooking é verificada no MySQL no CI.
 */
final class CriarAgendamentoAction
{
    public function __construct(
        private readonly AvailabilityEngine $engine,
        private readonly MontaQueryDisponibilidade $montaQuery,
    ) {}

    /**
     * @param  list<int>  $servicoIds  Serviços ativos da barbearia.
     * @param  int|null  $barbeiroId  Barbeiro específico; null = qualquer barbeiro (primeiro livre).
     * @param  string  $nome  Nome do cliente; vazio usa 'Cliente' (não sobrescreve cliente existente).
     * @param  string  $telefone  Normalizado para E.164 simples; mesmo telefone = mesmo cliente.
     * @param  AgendamentoOrigem|string  $origem  Valor do enum App\Enums\AgendamentoOrigem.
     * @param  DateTimeInterface|null  $agora  Injetável para testes; null = agora de verdade.
     *
     * @throws App\Exceptions\SlotIndisponivelException slot indisponível (nada é gravado).
     * @throws \InvalidArgumentException entradas inválidas (serviços, barbeiro, telefone, data, horário).
     */
    public function execute(
        Barbearia $barbearia,
        string $data,
        string $horarioInicio,
        array $servicoIds,
        ?int $barbeiroId = null,
        string $nome = 'Cliente',
        string $telefone = '',
        ?string $observacoes = null,
        AgendamentoOrigem|string $origem = AgendamentoOrigem::Whatsapp,
        ?DateTimeInterface $agora = null,
    ): Agendamento {
        $agora = $agora === null
            ? new DateTimeImmutable('now')
            : DateTimeImmutable::createFromInterface($agora);

        $origem = $origem instanceof AgendamentoOrigem
            ? $origem
            : (AgendamentoOrigem::tryFrom($origem) ?? throw new \InvalidArgumentException("Origem inválida: '{$origem}'."));

        $ids = array_values(array_unique(array_map('intval', $servicoIds)));

        if ($ids === []) {
            throw new \InvalidArgumentException('Informe ao menos um serviço.');
        }

        $servicos = $this->servicosValidos($barbearia, $ids);
        $duracaoMinutos = (int) $servicos->sum('duracao_minutos');
        $telefone = $this->normalizarTelefone($telefone);
        $nomeCliente = trim($nome) !== '' ? trim($nome) : 'Cliente';

        $this->resolverSlot($barbearia, $data, $horarioInicio, $duracaoMinutos, $barbeiroId, $agora);

        /** @var Agendamento $agendamento */
        $agendamento = DB::transaction(function () use ($barbearia, $data, $horarioInicio, $servicos, $duracaoMinutos, $barbeiroId, $telefone, $nomeCliente, $observacoes, $origem, $agora): Agendamento {
            // D4: serializa as reservas do dia da barbearia antes de revalidar.
            // (SQLite :memory: não implementa FOR UPDATE — no-op nos testes;
            // no MySQL/Postgres do CI o lock faz a corrida ser segura.)
            Agendamento::query()
                ->where('barbearia_id', $barbearia->id)
                ->porData($data)
                ->ativos()
                ->lockForUpdate()
                ->get();

            $slot = $this->resolverSlot($barbearia, $data, $horarioInicio, $duracaoMinutos, $barbeiroId, $agora)
                ?? throw SlotIndisponivelException::paraSlot($data, $horarioInicio);

            $cliente = Cliente::firstOrCreate(
                ['barbearia_id' => $barbearia->id, 'telefone' => $telefone],
                ['nome' => $nomeCliente],
            );

            $agendamento = Agendamento::query()->create([
                'barbearia_id' => $barbearia->id,
                'cliente_id' => $cliente->id,
                // Reserva "qualquer barbeiro" grava o barbeiro de fato alocado.
                'barbeiro_id' => $barbeiroId ?? $slot->barbeiroId,
                'data' => $data,
                'horario_inicio' => $horarioInicio,
                // D3: fim = início + Σ duração dos serviços (saído da engine).
                'horario_fim' => $slot->end->format('H:i:s'),
                'status' => AgendamentoStatus::Pendente,
                'origem' => $origem,
                'observacoes' => $observacoes,
            ]);

            // Pivot com snapshot do preço vigente de cada serviço (D4).
            $agendamento->servicos()->attach(
                $servicos
                    ->mapWithKeys(fn (Servico $servico): array => [$servico->id => ['preco_cobrado' => $servico->preco]])
                    ->all()
            );

            return $agendamento;
        });

        // Após o commit — listeners futuros (lembretes 24h/1h) rodam sem risco
        // de ver dados que podem ser desfeitos.
        event(new AgendamentoCriado($agendamento));

        return $agendamento->load('servicos');
    }

    /**
     * Roda a engine com os dados do dia e devolve o slot do início pedido
     * (null = o horário não está na grade ou colidiu/está no passado).
     */
    private function resolverSlot(Barbearia $barbearia, string $data, string $horarioInicio, int $duracaoMinutos, ?int $barbeiroId, DateTimeImmutable $agora): ?Slot
    {
        $consulta = $this->montaQuery->montar($barbearia, $data, $duracaoMinutos, $barbeiroId, $agora);
        $inicioAlvo = $this->inicioAlvo($data, $horarioInicio);

        foreach ($this->engine->slots($consulta) as $slot) {
            if ($slot->start->getTimestamp() === $inicioAlvo->getTimestamp()) {
                return $slot;
            }
        }

        return null;
    }

    /**
     * Início pedido ancorado no dia (compara timestamps: imune a fuso).
     */
    private function inicioAlvo(string $data, string $horario): DateTimeImmutable
    {
        $valor = trim($horario);

        if (preg_match('/^\d{1,2}:\d{2}$/', $valor) === 1) {
            $valor .= ':00';
        }

        if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $valor) !== 1) {
            throw new \InvalidArgumentException("Horário de início inválido: '{$horario}' (use 'H:i').");
        }

        $inicio = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $data.' '.$valor);

        if ($inicio === false) {
            throw new \InvalidArgumentException("Horário de início inválido: '{$horario}'.");
        }

        return $inicio;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Servico>
     */
    private function servicosValidos(Barbearia $barbearia, array $ids): Collection
    {
        $servicos = Servico::query()
            ->where('barbearia_id', $barbearia->id)
            ->where('ativo', true)
            ->whereIn('id', $ids)
            ->get();

        if ($servicos->count() !== count($ids)) {
            throw new \InvalidArgumentException('Serviço inválido ou inativo para esta barbearia.');
        }

        return $servicos;
    }

    /**
     * Normalização E.164 simples (entry do bot/API):
     *  - mantém '+' + dígitos quando há DDI explícito;
     *  - números BR sem DDI (10–11 dígitos) ganham o prefixo '55';
     *  - '0800...' de teste fica só com dígitos, sem o '55';
     *  - 12+ dígitos assumem que o DDI já veio (ex.: 5592999999999).
     */
    private function normalizarTelefone(string $telefone): string
    {
        $bruto = trim($telefone);
        $temDdi = str_starts_with($bruto, '+');
        $digitos = preg_replace('/\D+/', '', $bruto) ?? '';

        if ($digitos === '') {
            throw new \InvalidArgumentException('Telefone do cliente é obrigatório.');
        }

        if ($temDdi) {
            return '+'.$digitos;
        }

        if (str_starts_with($digitos, '0800')) {
            return $digitos;
        }

        if (strlen($digitos) >= 10 && strlen($digitos) <= 11) {
            return '55'.$digitos;
        }

        return $digitos;
    }
}
