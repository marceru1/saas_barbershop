<?php

namespace App\Machines\Support;

use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Exceptions\AgendaIndisponivelException;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Servico;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Implementação de produção do AgendaGateway.
 *
 * Integra os componentes oficiais de agenda do agent do webhook (D3/D4):
 *   - \App\Actions\Agendamento\ConsultarDisponibilidadeAction::execute(
 *        Barbearia, string $data 'Y-m-d', int[] $servicoIds, ?int $barbeiroId,
 *        ?DateTimeInterface $agora) => ['data', 'total_slots',
 *        'slots' => [['inicio' => 'H:i', 'fim' => 'H:i', 'barbeiro_id' => ?int]]]
 *   - \App\Actions\Agendamento\CriarAgendamentoAction::execute(
 *        Barbearia, data, horarioInicio, servicoIds, barbeiroId, nome,
 *        telefone, observacoes, origem[, agora]) => Agendamento
 *        (lança App\Exceptions\SlotIndisponivelException).
 *
 * Enquanto alguma dessas classes não existir, um agendador simples interno
 * (horário da barbearia + intervalo + conflitos por barbeiro) mantém o bot
 * E2E funcionando. Referências por ::class (string) para não depender de
 * import de classe possivelmente ausente.
 */
class CalendarioGateway implements AgendaGateway
{
    /**
     * @param  list<int>  $servicoIds
     * @return list<array{inicio: string, fim: string, barbeiro_id: int|null}>
     */
    public function consultarSlots(Barbearia $barbearia, ?Barbeiro $barbeiro, string $data, array $servicoIds): array
    {
        $action = '\App\Actions\Agendamento\ConsultarDisponibilidadeAction';

        if (class_exists($action)) {
            // 'agora' = agora: corta slots já iniciados na CONSULTA (a criação
            // revalida com o mesmo corte) — oferta e reserva ficam coerentes.
            $resposta = app($action)->execute(
                barbearia: $barbearia,
                data: $data,
                servicoIds: array_values(array_map('intval', $servicoIds)),
                barbeiroId: $barbeiro?->id,
                agora: new \DateTimeImmutable('now'),
            );

            $brutos = is_array($resposta) ? ($resposta['slots'] ?? []) : [];

            return array_values(array_filter(array_map($this->normalizarSlot(...), is_array($brutos) ? $brutos : [])));
        }

        return $this->consultarFallback($barbearia, $barbeiro, $data, $servicoIds);
    }

    public function criarAgendamento(
        Barbearia $barbearia,
        Cliente $cliente,
        ?Barbeiro $barbeiro,
        string $data,
        string $inicio,
        string $fim,
        array $servicoIds,
        AgendamentoOrigem $origem,
    ): Agendamento {
        $action = '\App\Actions\Agendamento\CriarAgendamentoAction';

        if (class_exists($action)) {
            try {
                // A action revalida o slot transacionalmente e lança
                // SlotIndisponivelException (nada gravado). 'fim' não é enviado:
                // a própria action calcula fim = início + Σ duração.
                $agendamento = app($action)->execute(
                    barbearia: $barbearia,
                    data: $data,
                    horarioInicio: $inicio,
                    servicoIds: array_values(array_map('intval', $servicoIds)),
                    barbeiroId: $barbeiro?->id,
                    nome: (string) ($cliente->nome ?? 'Cliente'),
                    telefone: (string) $cliente->telefone,
                    observacoes: null,
                    origem: $origem,
                );

                if ($agendamento instanceof Agendamento) {
                    return $agendamento;
                }
            } catch (\TypeError $e) {
                // Assinatura divergiu do contrato: repassa com contexto (a
                // máquina captura Throwable e manda a mensagem simpática).
                throw new AgendaIndisponivelException(
                    'CriarAgendamentoAction com shape divergente do contrato do bot: '.$e->getMessage(), 0, $e
                );
            }
        }

        return $this->criarFallback($barbearia, $cliente, $barbeiro, $data, $inicio, $fim, $servicoIds, $origem);
    }

    /** @param  mixed  $slot */
    private function normalizarSlot(mixed $slot): ?array
    {
        if (! is_array($slot)) {
            return null;
        }

        $inicio = $slot['inicio'] ?? null;
        $fim = $slot['fim'] ?? null;
        if (! is_string($inicio) || ! is_string($fim)) {
            return null;
        }

        return [
            'inicio' => $inicio,
            'fim' => $fim,
            'barbeiro_id' => isset($slot['barbeiroId']) && is_numeric($slot['barbeiroId'])
                ? (int) $slot['barbeiroId']
                : (isset($slot['barbeiro_id']) && is_numeric($slot['barbeiro_id']) ? (int) $slot['barbeiro_id'] : null),
        ];
    }

    /**
     * ------------------------------------------------------------------
     | AGENDADOR SIMPLES DE FALLBACK (usado só quando as Actions oficiais
     | ainda não existem). Regras: dias/intervalo/prancheta de horário da
     | barbearia; conflito por barbeiro contra agendamentos ativos.
     * ------------------------------------------------------------------
     */
    private function consultarFallback(Barbearia $barbearia, ?Barbeiro $barbeiro, string $data, array $servicoIds): array
    {
        $duracao = (int) $this->duracaoTotal($barbearia, $servicoIds);
        $passo = max((int) $barbearia->intervalo_agendamento, 10);

        if (! $this->barbeariaAberta($barbearia, $data)) {
            return [];
        }

        $abertura = $this->hora($barbearia->horario_abertura);
        $fechamentoMinutos = $this->paraMinutos($this->hora($barbearia->horario_fechamento) ?? '00:00');
        if ($abertura === null) {
            return [];
        }

        $candidatos = $barbeiro
            ? [$barbeiro->id]
            : $barbearia->barbeiros()->where('ativo', true)->orderBy('id')->pluck('id')->all();

        // Sem barbeiros cadastrados: agenda no barbeiro_id NULL ("qualquer").
        if ($candidatos === []) {
            $candidatos = [null];
        }

        $agora = now();
        $diaSelecionado = Carbon::parse($data);
        $slots = [];

        for ($minutoInicio = $this->paraMinutos($abertura); $minutoInicio + $duracao <= $fechamentoMinutos; $minutoInicio += $passo) {
            $fimMinuto = $minutoInicio + $duracao;

            $inicio = $this->formatoHora($minutoInicio);
            $fim = $this->formatoHora($fimMinuto);

            // Sem slots no passado (só importa se o dia pedido for hoje).
            if ($diaSelecionado->isSameDay($agora) && $minutoInicio <= $agora->hour * 60 + $agora->minute) {
                continue;
            }

            foreach ($candidatos as $barbeiroId) {
                if ($this->conflita($barbearia->id, $barbeiroId, $data, $inicio, $fim)) {
                    continue;
                }

                $slots[] = ['inicio' => $inicio, 'fim' => $fim, 'barbeiro_id' => $barbeiroId];
                break; // primeiro barbeiro livre neste horário
            }
        }

        return $slots;
    }

    private function criarFallback(
        Barbearia $barbearia,
        Cliente $cliente,
        ?Barbeiro $barbeiro,
        string $data,
        string $inicio,
        string $fim,
        array $servicoIds,
        AgendamentoOrigem $origem,
    ): Agendamento {
        if ($this->conflita($barbearia->id, $barbeiro?->id, $data, $inicio, $fim)) {
            throw new AgendaIndisponivelException('Slot ocupado (fallback) para '.$data.' '.$inicio.'-'.$fim.'.');
        }

        $agendamento = Agendamento::create([
            'barbearia_id' => $barbearia->id,
            'cliente_id' => $cliente->id,
            'barbeiro_id' => $barbeiro?->id,
            'data' => $data,
            'horario_inicio' => $inicio,
            'horario_fim' => $fim,
            'status' => AgendamentoStatus::Pendente,
            'origem' => $origem,
        ]);

        $precos = Servico::where('barbearia_id', $barbearia->id)
            ->whereIn('id', $servicoIds)
            ->pluck('preco', 'id');

        foreach ($servicoIds as $servicoId) {
            $agendamento->servicos()->attach($servicoId, ['preco_cobrado' => $precos->get($servicoId) ?? 0]);
        }

        return $agendamento;
    }

    /** Conflito de janelas [inicio, fim) contra agendamentos ativos do dia. */
    private function conflita(int $barbeariaId, ?int $barbeiroId, string $data, string $inicio, string $fim): bool
    {
        return Agendamento::query()
            ->where('barbearia_id', $barbeariaId)
            ->whereIn('status', [AgendamentoStatus::Pendente, AgendamentoStatus::Confirmado, AgendamentoStatus::EmAndamento])
            ->whereDate('data', $data)
            ->where(function ($query) use ($barbeiroId) {
                // Slot para barbeiro concreto: conflita com agendamento dele OU
                // com agendamento sem barbeiro ("qualquer"). Slot NULL conflita
                // apenas com NULL.
                if ($barbeiroId !== null) {
                    $query->whereNull('barbeiro_id')->orWhere('barbeiro_id', $barbeiroId);
                } else {
                    $query->whereNull('barbeiro_id');
                }
            })
            ->whereTime('horario_inicio', '<', $fim)
            ->whereTime('horario_fim', '>', $inicio)
            ->exists();
    }

    private function barbeariaAberta(Barbearia $barbearia, string $data): bool
    {
        $dow = strtolower(date('D', strtotime($data)));
        $dias = is_array($barbearia->dias_funcionamento) ? $barbearia->dias_funcionamento : [];

        return in_array($dow, $dias, true);
    }

    private function duracaoTotal(Barbearia $barbearia, array $servicoIds): int
    {
        $minutos = Servico::where('barbearia_id', $barbearia->id)
            ->whereIn('id', $servicoIds)
            ->sum('duracao_minutos');

        return $minutos > 0 ? (int) $minutos : 30; // duração desconhecida -> passo default
    }

    /** @return list<int> */
    private function minutosEm(string $hora, int $passo): array
    {
        [$h, $m] = array_map('intval', explode(':', $hora));
        $base = $h * 60 + $m;
        $minutos = [];
        for ($minuto = $base; $minuto < 24 * 60; $minuto += max($passo, 1)) {
            $minutos[] = $minuto;
        }

        return $minutos;
    }

    /** 'H:i' -> minutos desde 00:00 */
    private function paraMinutos(string $hora): int
    {
        [$h, $m] = array_map('intval', explode(':', $hora));

        return $h * 60 + $m;
    }

    private function formatoHora(int $minutos): string
    {
        return sprintf('%02d:%02d', intdiv($minutos, 60), $minutos % 60);
    }

    private function hora(?CarbonInterface $valor): ?string
    {
        return $valor ? $valor->format('H:i') : null;
    }
}
