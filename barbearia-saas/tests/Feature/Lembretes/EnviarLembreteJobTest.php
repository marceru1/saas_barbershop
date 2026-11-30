<?php

use App\Contracts\WhatsAppSender;
use App\Enums\AgendamentoStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Jobs\EnviarLembreteJob;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Cliente;
use App\Models\Lembrete;

/*
 * Task 4.2 — envio (job) testado isolado da fila: handle() é chamado
 * direto com o fake do sender — determinismo total, sem driver de queue.
 */
beforeEach(function () {
    $this->barbearia = Barbearia::factory()->create(['nome' => 'BarberFlow']);
    $this->cliente = Cliente::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Marcelo',
        'telefone' => '5592999123456',
    ]);
    $this->agendamento = Agendamento::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'cliente_id' => $this->cliente->id,
        'data' => '2026-11-27',
        'horario_inicio' => '14:30',
        'horario_fim' => '15:00',
        'status' => AgendamentoStatus::Confirmado,
    ]);
    $this->lembrete = Lembrete::create([
        'barbearia_id' => $this->barbearia->id,
        'agendamento_id' => $this->agendamento->id,
        'tipo' => LembreteTipo::VinteQuatroHoras,
        'status' => LembreteStatus::Pendente,
    ]);
});

function senderLembreteQueRegistra(): WhatsAppSender
{
    return new class implements WhatsAppSender
    {
        public array $enviados = [];

        public function send(string $phone, string $text): void
        {
            $this->enviados[] = [$phone, $text];
        }
    };
}

it('envia o texto 24h pelo sender e grava status enviado + enviado_em', function () {
    $sender = senderLembreteQueRegistra();
    $this->app->instance(WhatsAppSender::class, $sender);

    (new EnviarLembreteJob($this->lembrete->id))->handle($sender);

    $this->lembrete->refresh();

    expect($this->lembrete->status)->toBe(LembreteStatus::Enviado)
        ->and($this->lembrete->enviado_em)->not->toBeNull()
        ->and($this->lembrete->erro_msg)->toBeNull()
        ->and($sender->enviados)->toHaveCount(1)
        ->and($sender->enviados[0][0])->toBe('5592999123456')
        ->and($sender->enviados[0][1])->toBe(
            'Olá, Marcelo! Passando pra lembrar do seu horário ✂️ 27/11/2026 às 14:30 na BarberFlow. Confirmado? Responda SIM ou CANCELAR.',
        );
});

it('envia o texto 1h quando o lembrete é do tipo 1h', function () {
    $lembrete1h = Lembrete::create([
        'barbearia_id' => $this->barbearia->id,
        'agendamento_id' => $this->agendamento->id,
        'tipo' => LembreteTipo::UmaHora,
        'status' => LembreteStatus::Pendente,
    ]);

    $sender = senderLembreteQueRegistra();
    (new EnviarLembreteJob($lembrete1h->id))->handle($sender);

    expect($sender->enviados)->toHaveCount(1)
        ->and($sender->enviados[0][1])->toBe('Seu horário é HOJE às 14:30 na BarberFlow. Estamos te esperando! ✂️');
});

it('não reenvia lembrete já enviado (handle direto ou despacho em sync)', function () {
    $sender = senderLembreteQueRegistra();
    $this->app->instance(WhatsAppSender::class, $sender);

    (new EnviarLembreteJob($this->lembrete->id))->handle($sender); // 1º (e único) envio
    EnviarLembreteJob::dispatch($this->lembrete->id); // fila sync (phpunit) executa na hora

    expect($sender->enviados)->toHaveCount(1);
});

it('grava status erro + erro_msg quando o sender lança exceção, e re-lança para a fila', function () {
    $sender = new class implements WhatsAppSender
    {
        public function send(string $phone, string $text): void
        {
            throw new RuntimeException('gateway offline');
        }
    };
    $this->app->instance(WhatsAppSender::class, $sender);

    // Re-lançamento é intencional: a fila aplica tries=3/backoff [30,120].
    expect(fn () => (new EnviarLembreteJob($this->lembrete->id))->handle($sender))
        ->toThrow(RuntimeException::class, 'gateway offline');

    $this->lembrete->refresh();

    expect($this->lembrete->status)->toBe(LembreteStatus::Erro)
        ->and($this->lembrete->erro_msg)->toBe('gateway offline')
        ->and($this->lembrete->enviado_em)->toBeNull();
});

it('não envia lembrete cujo agendamento foi cancelado após a geração', function () {
    $this->agendamento->update(['status' => AgendamentoStatus::Cancelado]);

    $sender = senderLembreteQueRegistra();
    (new EnviarLembreteJob($this->lembrete->id))->handle($sender);

    expect($sender->enviados)->toHaveCount(0)
        ->and($this->lembrete->refresh()->status)->toBe(LembreteStatus::Pendente);
});
