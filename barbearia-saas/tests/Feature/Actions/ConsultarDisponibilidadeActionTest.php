<?php

use App\Actions\Agendamento\ConsultarDisponibilidadeAction;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\BarbeiroHorario;
use App\Models\Servico;

// 2026-11-26 é quinta-feira ('thu').
const DIA_CONSULTA = '2026-11-26';

function agoraConsulta(): DateTimeImmutable
{
    return new DateTimeImmutable(DIA_CONSULTA.' 07:00');
}

/**
 * @return array{0: Barbeiro, 1: Servico}
 */
function prepararCenarioConsulta(Barbearia $barbearia): array
{
    $barbeiro = Barbeiro::factory()->create([
        'barbearia_id' => $barbearia->id,
        'ativo' => true,
    ]);
    BarbeiroHorario::create([
        'barbeiro_id' => $barbeiro->id,
        'dia_semana' => 'thu',
        'hora_inicio' => '09:00',
        'hora_fim' => '18:00',
        'ativo' => true,
    ]);

    $servico = Servico::create([
        'barbearia_id' => $barbearia->id,
        'nome' => 'Corte Masculino',
        'preco' => 45.00,
        'duracao_minutos' => 30,
        'ativo' => true,
    ]);

    return [$barbeiro, $servico];
}

beforeEach(function () {
    $this->dia = DIA_CONSULTA;
    $this->agora = agoraConsulta();

    $this->barbearia = Barbearia::factory()->create([
        'horario_abertura' => '08:00',
        'horario_fechamento' => '19:00',
        'dias_funcionamento' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
        'intervalo_agendamento' => 30,
    ]);

    $this->acao = app(ConsultarDisponibilidadeAction::class);
});

it('devolve slots por hora alimentados pelo banco', function () {
    [$barbeiro, $servico] = prepararCenarioConsulta($this->barbearia);

    $resposta = $this->acao->execute($this->barbearia, $this->dia, [$servico->id], $barbeiro->id, $this->agora);

    expect($resposta['data'])->toBe(DIA_CONSULTA);
    // Janela efetiva 09:00–18:00, passo 30 → 18 slots.
    expect($resposta['total_slots'])->toBe(18);
    expect($resposta['slots'][0])->toBe([
        'inicio' => '09:00',
        'fim' => '09:30',
        'barbeiro_id' => $barbeiro->id,
    ]);
    expect($resposta['por_hora']['09'])->toBe(['09:00', '09:30']);
    expect(array_key_first($resposta['por_hora']))->toBe('09');
    expect(count($resposta['slots']))->toBe($resposta['total_slots']);
});

it('consulta qualquer barbeiro e devolve o primeiro barbeiro livre por slot', function () {
    [$primeiro, $servico] = prepararCenarioConsulta($this->barbearia);

    // Segundo barbeiro pega só o turno da tarde.
    $segundo = Barbeiro::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'ativo' => true,
    ]);
    BarbeiroHorario::create([
        'barbeiro_id' => $segundo->id,
        'dia_semana' => 'thu',
        'hora_inicio' => '12:00',
        'hora_fim' => '18:00',
        'ativo' => true,
    ]);

    // Ocupações do primeiro barbeiro: manhã (09–12) e 12:00–13:00.
    foreach ([
        ['09:00', '12:00'],
        ['12:00', '13:00'],
    ] as [$inicio, $fim]) {
        Agendamento::factory()->create([
            'barbearia_id' => $this->barbearia->id,
            'barbeiro_id' => $primeiro->id,
            'data' => DIA_CONSULTA,
            'horario_inicio' => $inicio,
            'horario_fim' => $fim,
        ]);
    }

    $resposta = $this->acao->execute($this->barbearia, $this->dia, [$servico->id], null, $this->agora);

    $porInicio = [];
    foreach ($resposta['slots'] as $slot) {
        $porInicio[$slot['inicio']] = $slot['barbeiro_id'];
    }

    // 09:00–11:30: barbeiro 1 ocupado e barbeiro 2 ainda sem janela.
    expect($porInicio)->not->toHaveKey('09:00');
    expect($porInicio)->not->toHaveKey('11:30');

    // 12:00–12:30: barbeiro 1 ocupado → primeiro livre é o 2.
    expect($porInicio['12:00'])->toBe((int) $segundo->id);
    expect($porInicio['12:30'])->toBe((int) $segundo->id);

    // 13:00 em diante: barbeiro 1 liberou → volta a ser o primeiro da lista.
    expect($porInicio['13:00'])->toBe((int) $primeiro->id);
    expect($porInicio['17:30'])->toBe((int) $primeiro->id);
});

it('valida serviços e barbeiro da barbearia', function () {
    [, $servico] = prepararCenarioConsulta($this->barbearia);

    // Sem serviços.
    expect(fn () => $this->acao->execute($this->barbearia, $this->dia, []))
        ->toThrow(InvalidArgumentException::class);

    // Serviço de outra barbearia / inexistente.
    $outra = Barbearia::factory()->create();
    $alien = Servico::create([
        'barbearia_id' => $outra->id,
        'nome' => 'Serviço de outra barbearia',
        'preco' => 20.00,
        'duracao_minutos' => 30,
        'ativo' => true,
    ]);

    expect(fn () => $this->acao->execute($this->barbearia, $this->dia, [$alien->id]))
        ->toThrow(InvalidArgumentException::class);

    // Barbeiro inexistente/inativo.
    expect(fn () => $this->acao->execute($this->barbearia, $this->dia, [$servico->id], 999))
        ->toThrow(InvalidArgumentException::class);

    // Dia não funcionante → a engine devolve zero slots (sem exception).
    $resposta = $this->acao->execute(
        $this->barbearia,
        '2026-11-29',
        [$servico->id],
        null,
        new DateTimeImmutable('2026-11-29 07:00'),
    );
    expect($resposta['total_slots'])->toBe(0);
    expect($resposta['slots'])->toBe([]);
});
