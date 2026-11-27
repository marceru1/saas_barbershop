<?php

namespace App\Console\Commands;

use App\Enums\AgendamentoStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Jobs\EnviarLembreteJob;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Lembrete;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Task 4.1 — pipeline de geração de lembretes (agendado a cada 1 min).
 *
 * Para as barbearias ativas, varre agendamentos pendentes/confirmados cujo
 * "alvo" entrou na janela do relógio local:
 *
 *   alvo(tipo) = (data do agendamento + horario_inicio) - {24h | 1h}
 *   gera quando: alvo <= agora <= alvo + --janela (default: 10 min)
 *
 * Idempotência: unique(agendamento_id, tipo) + firstOrCreate — rodar 2x
 * seguidas não duplica registro e só DESPACHA os lembretes recém-criados
 * (retry/reenvio ficam a cargo da fila e do EnviarLembreteJob).
 */
final class GerarLembretes extends Command
{
    protected $signature = 'lembretes:gerar
        {--janela=10 : minutos da janela de geração a partir do alvo (para testes/demo)}
        {--barbearia= : id de uma única barbearia a processar (default: todas as ativas)}';

    protected $description = 'Gera lembretes 24h/1h e enfileira EnviarLembreteJob para agendamentos no alvo';

    public function handle(): int
    {
        $janela = max(0, (int) $this->option('janela'));
        $agora = CarbonImmutable::now();

        // Limites largos de data para a varredura. Derivação: alvo =
        // (data + horario_inicio) - offset, offset ∈ {1h, 24h}, e a condição de
        // geração é alvo ∈ [agora, agora + janela] ⇒ data + inicio ∈
        // [agora + 1h, agora + 24h + janela]. Como inicio < 24h e inicio >= 0h,
        // data ∈ [agora - janela - 25h, agora + janela + 25h] com folga de 1h.
        $de = $agora->subMinutes($janela + 60)->subDay()->toDateString();
        $ate = $agora->addMinutes($janela + 60)->addDay()->toDateString();

        $barbearias = Barbearia::query()
            ->ativa()
            ->when(
                $this->option('barbearia') !== null,
                fn ($consulta) => $consulta->whereKey((int) $this->option('barbearia')),
            )
            ->orderBy('id')
            ->get();

        $criados = 0;

        foreach ($barbearias as $barbearia) {
            $agendamentos = Agendamento::query()
                ->where('barbearia_id', $barbearia->id)
                ->whereIn('status', [AgendamentoStatus::Pendente, AgendamentoStatus::Confirmado])
                ->whereDate('data', '>=', $de)
                ->whereDate('data', '<=', $ate)
                ->orderBy('data')
                ->orderBy('horario_inicio')
                ->get();

            foreach ($agendamentos as $agendamento) {
                $criados += $this->gerarLembretes($agendamento, $agora, $janela);
            }
        }

        if ($criados > 0) {
            $this->info("Lembretes gerados: {$criados}.");
        }

        return self::SUCCESS;
    }

    /**
     * Cria (e enfileira) o lembrete de cada tipo cujo alvo está na janela.
     * Retorna quantos lembretes novos foram criados.
     */
    private function gerarLembretes(Agendamento $agendamento, CarbonImmutable $agora, int $janela): int
    {
        // O cast datetime:H:i traz uma Carbon com data de base errada (a data
        // do INSERT) — ancoramos só a hora do dia na data do agendamento.
        $inicio = CarbonImmutable::instance($agendamento->data)
            ->setTimeFrom($agendamento->horario_inicio);

        $novos = 0;

        // Pares [tipo, horas-antes] — enums NÃO servem como chave de array.
        foreach ([
            [LembreteTipo::VinteQuatroHoras, 24],
            [LembreteTipo::UmaHora, 1],
        ] as [$tipo, $horas]) {
            $alvo = $inicio->subHours($horas);

            if (! $agora->between($alvo, $alvo->addMinutes($janela))) {
                continue;
            }

            try {
                $lembrete = Lembrete::firstOrCreate(
                    ['agendamento_id' => $agendamento->id, 'tipo' => $tipo->value],
                    ['barbearia_id' => $agendamento->barbearia_id, 'status' => LembreteStatus::Pendente],
                );
            } catch (UniqueConstraintViolationException) {
                continue; // corrida: outro worker inseriu antes — será enviado por ele
            }

            if (! $lembrete->wasRecentlyCreated) {
                continue; // já existia: idempotência, não despacha de novo
            }

            EnviarLembreteJob::dispatch($lembrete->id);
            $novos++;
        }

        return $novos;
    }
}
