<?php

use App\Actions\Agendamento\CriarAgendamentoAction;
use App\Enums\AgendamentoOrigem;
use App\Enums\AgendamentoStatus;
use App\Events\AgendamentoCriado;
use App\Exceptions\SlotIndisponivelException;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use App\Models\Cliente;
use App\Models\Servico;
use Illuminate\Support\Facades\Event;

// Data fixa dos testes: 2026-11-26 é quinta-feira ('thu'), dentro do seed.
beforeEach(function () {
    $this->dia = '2026-11-26';

    $this->barbearia = Barbearia::factory()->create([
        'horario_abertura' => '08:00',
        'horario_fechamento' => '19:00',
        'dias_funcionamento' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
        'intervalo_agendamento' => 30,
    ]);

    $this->barbeiro = Barbeiro::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'ativo' => true,
    ]);
    BarbeiroHorario::create([
        'barbeiro_id' => $this->barbeiro->id,
        'dia_semana' => 'thu',
        'hora_inicio' => '09:00',
        'hora_fim' => '18:00',
        'ativo' => true,
    ]);

    $this->corte = Servico::create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Corte Masculino',
        'preco' => 45.00,
        'duracao_minutos' => 30,
        'ativo' => true,
    ]);
    $this->barba = Servico::create([
        'barbearia_id' => $this->barbearia->id,
        'nome' => 'Barba',
        'preco' => 55.00,
        'duracao_minutos' => 20,
        'ativo' => true,
    ]);

    $this->agora = new DateTimeImmutable($this->dia.' 07:00');
    $this->acao = app(CriarAgendamentoAction::class);
});

it('cria agendamento com pivot, horario_fim calculado e cliente novo', function () {
    $agendamento = $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id, $this->barba->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Douglas',
        telefone: '5511987654321',
        observacoes: 'Primeira visita',
        origem: AgendamentoOrigem::Whatsapp,
        agora: $this->agora,
    );

    expect(Agendamento::count())->toBe(1);
    expect($agendamento->status)->toBe(AgendamentoStatus::Pendente);
    expect($agendamento->origem)->toBe(AgendamentoOrigem::Whatsapp);
    expect((int) $agendamento->barbeiro_id)->toBe($this->barbeiro->id);
    expect($agendamento->data->format('Y-m-d'))->toBe($this->dia);
    expect($agendamento->horario_inicio->format('H:i'))->toBe('10:00');
    // 30 + 20 = 50 minutos de serviço.
    expect($agendamento->horario_fim->format('H:i'))->toBe('10:50');

    // Cliente criado via find-or-create.
    expect(Cliente::count())->toBe(1);
    expect($agendamento->cliente->nome)->toBe('Douglas');
    expect($agendamento->cliente->telefone)->toBe('5511987654321');

    // Pivot com snapshot de preço + total consistente.
    $servicos = $agendamento->servicos()->get();
    expect($servicos)->toHaveCount(2);
    expect((float) $servicos->firstWhere('id', $this->corte->id)->pivot->preco_cobrado)->toBe(45.0);
    expect((float) $servicos->firstWhere('id', $this->barba->id)->pivot->preco_cobrado)->toBe(55.0);
    expect($agendamento->totalServicos())->toBe(100.0);
});

it('lança SlotIndisponivelException em colisão e não grava nada', function () {
    $existente = Agendamento::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'barbeiro_id' => $this->barbeiro->id,
        'data' => $this->dia,
        'horario_inicio' => '10:00',
        'horario_fim' => '10:50',
        'status' => AgendamentoStatus::Pendente,
    ]);

    try {
        $this->acao->execute(
            barbearia: $this->barbearia,
            data: $this->dia,
            horarioInicio: '10:30', // overlap parcial (10:30–11:00 ∩ 10:00–10:50)
            servicoIds: [$this->corte->id],
            barbeiroId: $this->barbeiro->id,
            nome: 'Outro Cliente',
            telefone: '5521999999999',
            agora: $this->agora,
        );
        $this->fail('Deveria lançar SlotIndisponivelException.');
    } catch (SlotIndisponivelException $excecao) {
        expect($excecao->getMessage())->toContain('não está mais disponível');
        expect($excecao->data)->toBe($this->dia);
        expect($excecao->horarioInicio)->toBe('10:30');
    }

    // Nada além do agendamento existente foi gravado.
    expect(Agendamento::count())->toBe(1);
    expect((int) Agendamento::findOrFail($existente->id)->cliente_id)->toBe((int) $existente->cliente_id);
    expect(Cliente::count())->toBe(1); // só o cliente do factory
});

it('reaproveita o cliente pelo telefone normalizado', function () {
    $primeiro = $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Pedro',
        telefone: '5592998887777',
        agora: $this->agora,
    );

    // Mesmo telefone digitado de forma diferente e sem DDI (BR comum).
    $segundo = $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '11:00',
        servicoIds: [$this->corte->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Pedro Tavares',
        telefone: '(92) 99888-7777', // mesmo número, sem DDI e com pontuação
        agora: $this->agora,
    );

    expect(Agendamento::count())->toBe(2);
    expect(Cliente::count())->toBe(1);
    expect((int) $primeiro->cliente_id)->toBe((int) $segundo->cliente_id);
    // A segunda criação REAPROVEITA o cliente: o nome não é sobrescrito.
    expect($primeiro->cliente()->first()->nome)->toBe('Pedro');
});

it('resolve e grava o barbeiro quando a reserva é qualquer-barbeiro', function () {
    $agendamento = $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id],
        barbeiroId: null,
        nome: 'Rita',
        telefone: '5531987654325',
        agora: $this->agora,
    );

    // "Qualquer barbeiro" = o único da base (primeiro livre) vira barbeiro real.
    expect((int) $agendamento->barbeiro_id)->toBe($this->barbeiro->id);
    // Uma segunda reserva "qualquer" no mesmo slot colide: já foi alocado.
    expect(fn () => $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id],
        barbeiroId: null,
        nome: 'Zeca',
        telefone: '5531999777444',
        agora: $this->agora,
    ))->toThrow(SlotIndisponivelException::class);
});

it('dispara o evento AgendamentoCriado após criar', function () {
    Event::fake([AgendamentoCriado::class]);

    $agendamento = $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Ana',
        telefone: '5511977776666',
        origem: AgendamentoOrigem::Sistema,
        agora: $this->agora,
    );

    Event::assertDispatched(
        AgendamentoCriado::class,
        fn (AgendamentoCriado $evento) => $evento->agendamento->is($agendamento),
    );
});

it('recusa dia não funcionante e horário fora da grade sem gravar', function () {
    // 2026-11-29 é domingo (barbearia funcionaria? não está em dias_funcionamento).
    expect(fn () => $this->acao->execute(
        barbearia: $this->barbearia,
        data: '2026-11-29',
        horarioInicio: '10:00',
        servicoIds: [$this->corte->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Zé',
        telefone: '5511911112222',
        agora: new DateTimeImmutable('2026-11-29 07:00'),
    ))->toThrow(SlotIndisponivelException::class);

    // Antes do expediente do barbeiro (09:00): 08:30 não está na grade.
    expect(fn () => $this->acao->execute(
        barbearia: $this->barbearia,
        data: $this->dia,
        horarioInicio: '08:30',
        servicoIds: [$this->corte->id],
        barbeiroId: $this->barbeiro->id,
        nome: 'Zé',
        telefone: '5511911112222',
        agora: $this->agora,
    ))->toThrow(SlotIndisponivelException::class);

    expect(Agendamento::count())->toBe(0);
    expect(Cliente::count())->toBe(0);
});
