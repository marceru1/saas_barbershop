<?php

use App\Enums\AgendamentoStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Jobs\EnviarLembreteJob;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Cliente;
use App\Models\Lembrete;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;

/*
 * Task 4.1 — geração de lembretes (comando lembretes:gerar).
 * Relógio travado: 2026-11-26 10:00:00. Alvo 24h do dia seguinte 09:55
 * cai em "hoje 09:55" (5 min atrás — dentro da janela default de 10 min).
 */
beforeEach(function () {
    Carbon::setTestNow(Carbon::parse('2026-11-26 10:00:00'));
    Queue::fake();

    $this->barbearia = Barbearia::factory()->create(['nome' => 'BarberFlow']);
    $this->cliente = Cliente::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Marcelo',
        'telefone' => '5592999123456',
    ]);
});

afterEach(function () {
    Carbon::setTestNow(); // restaura o relógio real
});

function criarAgendamentoLembrete(
    Barbearia $barbearia,
    Cliente $cliente,
    string $data,
    string $horario,
    AgendamentoStatus $status = AgendamentoStatus::Pendente,
): Agendamento {
    return Agendamento::factory()->create([
        'barbearia_id' => $barbearia->id,
        'cliente_id' => $cliente->id,
        'data' => $data,
        'horario_inicio' => $horario,
        'horario_fim' => Carbon::parse($horario)->addMinutes(30)->format('H:i'),
        'status' => $status,
    ]);
}

it('gera lembrete 24h pendente e despacha o job dentro da janela', function () {
    $agendamento = criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55');

    $this->artisan('lembretes:gerar')->assertSuccessful();

    $lembrete = Lembrete::query()->sole();

    expect($lembrete->agendamento_id)->toBe($agendamento->id)
        ->and($lembrete->tipo)->toBe(LembreteTipo::VinteQuatroHoras)
        ->and($lembrete->status)->toBe(LembreteStatus::Pendente)
        ->and($lembrete->enviado_em)->toBeNull();

    Queue::assertPushed(EnviarLembreteJob::class, 1);
    Queue::assertPushed(EnviarLembreteJob::class, fn (EnviarLembreteJob $job) => $job->lembreteId === $lembrete->id);
});

it('é idempotente: rodar duas vezes não duplica nem reenvia', function () {
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55');

    $this->artisan('lembretes:gerar')->assertSuccessful();
    $this->artisan('lembretes:gerar')->assertSuccessful();

    expect(Lembrete::query()->count())->toBe(1);
    Queue::assertPushed(EnviarLembreteJob::class, 1);
});

it('gera lembrete 1h com o alvo correto', function () {
    $agendamento = criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-26', '10:55');

    $this->artisan('lembretes:gerar')->assertSuccessful();

    $lembrete = Lembrete::query()->sole();

    expect($lembrete->tipo)->toBe(LembreteTipo::UmaHora)
        ->and($lembrete->agendamento_id)->toBe($agendamento->id);
});

it('respeita a opção --janela para alvos mais antigos que o default', function () {
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:48'); // alvo 24h = 09:48 (12 min atrás)

    $this->artisan('lembretes:gerar')->assertSuccessful(); // janela default (10 min): fora
    expect(Lembrete::query()->count())->toBe(0);

    $this->artisan('lembretes:gerar', ['--janela' => '15'])->assertSuccessful();
    expect(Lembrete::query()->count())->toBe(1);
    Queue::assertPushed(EnviarLembreteJob::class, 1);
});

it('não gera lembrete fora da janela do alvo', function () {
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '10:10'); // alvo 24h no futuro (+10 min)
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-28', '09:55'); // alvo 24h a 24h no futuro
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-26', '18:00'); // alvo 1h a 3h no passado

    $this->artisan('lembretes:gerar')->assertSuccessful();

    expect(Lembrete::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('não gera lembrete para agendamento cancelado/concluído/no_show, mas gera para confirmado', function () {
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55', AgendamentoStatus::Cancelado);
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55', AgendamentoStatus::Concluido);
    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55', AgendamentoStatus::NoShow);
    $confirmado = criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:56', AgendamentoStatus::Confirmado);

    $this->artisan('lembretes:gerar')->assertSuccessful();

    expect(Lembrete::query()->sole()->agendamento_id)->toBe($confirmado->id);
});

it('varre apenas barbearias ativas e respeita o filtro --barbearia', function () {
    $outraAtiva = Barbearia::factory()->create();
    $inativa = Barbearia::factory()->create(['ativa' => false]);

    criarAgendamentoLembrete($this->barbearia, $this->cliente, '2026-11-27', '09:55');

    foreach ([$outraAtiva, $inativa] as $barbearia) {
        $cliente = Cliente::factory()->create(['barbearia_id' => $barbearia->id]);
        criarAgendamentoLembrete($barbearia, $cliente, '2026-11-27', '09:55');
    }

    $this->artisan('lembretes:gerar')->assertSuccessful(); // só as 2 ativas geram
    expect(Lembrete::query()->count())->toBe(2);

    $this->artisan('lembretes:gerar', ['--barbearia' => (string) $outraAtiva->id])->assertSuccessful();
    $this->artisan('lembretes:gerar')->assertSuccessful(); // idempotente

    expect(Lembrete::query()->count())->toBe(2);
});
