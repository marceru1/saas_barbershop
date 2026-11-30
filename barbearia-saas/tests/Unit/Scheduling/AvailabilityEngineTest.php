<?php

use App\Scheduling\AvailabilityEngine;
use App\Scheduling\AvailabilityQuery;
use App\Scheduling\BusyInterval;
use App\Scheduling\Slot;

// Deterministic test date: 2026-11-26 is a Thursday ('thu').
const DIA_TESTE = '2026-11-26';

function diaTeste(string $hora): DateTimeImmutable
{
    return new DateTimeImmutable(DIA_TESTE.' '.$hora); // fuso default da app
}

/**
 * Janela de trabalho de um barbeiro no formato esperado pela engine.
 *
 * @return array{barbeiro_id: int, inicio: string, fim: string}
 */
function janelaTeste(int $barbeiroId, string $inicio, string $fim): array
{
    return ['barbeiro_id' => $barbeiroId, 'inicio' => $inicio, 'fim' => $fim];
}

/**
 * Cenário padrão (D3): barbearia aberta 08:00–19:00 de seg–sáb com passo 30;
 * barbeiro 1 trabalahando 09:00–18:00; serviço de 30 min; "agora" às 07:00.
 *
 * @param  array<string, mixed>  $overrides
 */
function baseConsulta(array $overrides = []): AvailabilityQuery
{
    $padrao = [
        'data' => DIA_TESTE,
        'duracaoMinutos' => 30,
        'passoMinutos' => 30,
        'abertura' => '08:00',
        'fechamento' => '19:00',
        'diasFuncionamento' => ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'],
        'barbeiroId' => 1,
        'janelasBarbeiros' => [janelaTeste(1, '09:00', '18:00')],
        'ocupados' => [],
        'agora' => diaTeste('07:00'),
        'bufferMinutos' => 0,
    ];

    $valores = [...$padrao, ...$overrides];

    return new AvailabilityQuery(
        data: $valores['data'],
        duracaoMinutos: $valores['duracaoMinutos'],
        passoMinutos: $valores['passoMinutos'],
        abertura: $valores['abertura'],
        fechamento: $valores['fechamento'],
        diasFuncionamento: $valores['diasFuncionamento'],
        barbeiroId: $valores['barbeiroId'],
        janelasBarbeiros: $valores['janelasBarbeiros'],
        ocupados: $valores['ocupados'],
        agora: $valores['agora'],
        bufferMinutos: $valores['bufferMinutos'],
    );
}

/**
 * @param  list<Slot>  $slots
 * @return list<string> inícios em 'H:i'
 */
function iniciosDe(array $slots): array
{
    return array_map(fn (Slot $slot) => $slot->start->format('H:i'), $slots);
}

/**
 * Inícios esperados da grade entre duas horas, no passo dado.
 *
 * @return list<string>
 */
function gradeEsperada(string $inicio, string $fim, int $passoMinutos): array
{
    $esperados = [];
    $cursor = diaTeste($inicio);
    $limite = diaTeste($fim);

    while ($cursor < $limite) {
        $esperados[] = $cursor->format('H:i');
        $cursor = $cursor->modify(sprintf('+%d minutes', $passoMinutos));
    }

    return $esperados;
}

beforeEach(function () {
    $this->engine = new AvailabilityEngine;
});

it('gera slots na grade do passo dentro da janela efetiva, com fim = início + duração', function () {
    $slots = $this->engine->slots(baseConsulta());

    // Janela efetiva = interseção (barbearia 08–19) ∩ (barbeiro 9–18) = 09:00–18:00.
    expect($slots)->toHaveCount(18);
    expect(iniciosDe($slots))->toBe(gradeEsperada('09:00', '18:00', 30));
    expect($slots[0]->end->format('H:i'))->toBe('09:30');
    expect($slots[0]->barbeiroId)->toBe(1);
    expect($slots[0]->start)->toBeInstanceOf(DateTimeImmutable::class);
});

it('retorna vazio em dia não funcionante', function () {
    expect($this->engine->slots(baseConsulta(['diasFuncionamento' => ['mon', 'tue']])))->toBe([]);

    // Domingo (2026-11-29) fora do conjunto base.
    expect($this->engine->slots(baseConsulta(['data' => '2026-11-29'])))->toBe([]);
});

it('retorna vazio quando nenhum slot cabe fora da janela', function () {
    // Duração maior que a janela curta do barbeiro (09:00–10:00 só cabe 60min).
    $curto = $this->engine->slots(baseConsulta([
        'duracaoMinutos' => 90,
        'janelasBarbeiros' => [janelaTeste(1, '09:00', '10:00')],
    ]));
    expect($curto)->toBe([]);

    // Barbeiro trabalha fora do expediente da barbearia → interseção vazia.
    expect($this->engine->slots(baseConsulta([
        'janelasBarbeiros' => [janelaTeste(1, '20:00', '22:00')],
    ])))->toBe([]);
});

it('retorna vazio quando o barbeiro não tem horário cadastrado no dia', function () {
    expect($this->engine->slots(baseConsulta(['janelasBarbeiros' => []])))->toBe([]);

    // Barbeiro 2 não está na lista de janelas.
    expect($this->engine->slots(baseConsulta(['barbeiroId' => 2])))->toBe([]);
});

it('remove slots parcialmente sobrepostos a um intervalo ocupado', function () {
    // Ocupação em horário fora da grade (10:15–11:45) — overlap parcial.
    $ocupados = [new BusyInterval(1, diaTeste('10:15'), diaTeste('11:45'))];

    $slots = $this->engine->slots(baseConsulta(['ocupados' => $ocupados]));
    $inicios = iniciosDe($slots);

    expect($inicios)->not->toContain('10:00', '10:30', '11:00', '11:30');
    // Slot 09:30–10:00 termina antes do ocupado; 12:00 pega logo depois (11:45).
    expect($inicios)->toContain('09:00', '09:30', '12:00', '17:30');
});

it('escolhe o primeiro barbeiro livre em modo qualquer-barbeiro', function () {
    $slots = $this->engine->slots(baseConsulta([
        'barbeiroId' => null,
        'janelasBarbeiros' => [
            janelaTeste(1, '09:00', '18:00'),
            janelaTeste(2, '10:00', '18:00'),
        ],
        'ocupados' => [new BusyInterval(1, diaTeste('09:00'), diaTeste('10:30'))],
    ]));

    $porInicio = [];
    foreach ($slots as $slot) {
        $porInicio[$slot->start->format('H:i')] = $slot->barbeiroId;
    }

    // 09:00/09:30: barbeiro 1 ocupado e barbeiro 2 ainda não começou → sem slot.
    expect($porInicio)->not->toHaveKey('09:00');
    expect($porInicio)->not->toHaveKey('09:30');

    // 10:00: barbeiro 1 ocupado → primeiro LIVRE é o barbeiro 2.
    expect($porInicio['10:00'])->toBe(2);

    // 10:30 em diante: barbeiro 1 liberou → volta a ser o primeiro da lista.
    expect($porInicio['10:30'])->toBe(1);
    expect($porInicio['17:30'])->toBe(1);

    // Cada início aparece uma única vez (um slot = um barbeiro).
    expect(count($slots))->toBe(count($porInicio));
});

it('corta slots que fariam o serviço atravessar o fim do expediente', function () {
    $slots = $this->engine->slots(baseConsulta(['duracaoMinutos' => 60]));
    $inicios = iniciosDe($slots);

    // Barbeiro fecha 18:00: 17:00+60 = 18:00 cabe; 17:30+60 = 18:30 não.
    expect($inicios)->toContain('17:00')->not->toContain('17:30');
    expect(end($inicios))->toBe('17:00');
});

it('corta slots já iniciados usando agora injetado e buffer', function () {
    $cortado = iniciosDe($this->engine->slots(baseConsulta(['agora' => diaTeste('10:15')])));
    expect($cortado)->not->toBe([]);
    // 09:00–10:00 já passaram; 10:30 é o primeiro ainda possível.
    expect($cortado[0])->toBe('10:30');
    expect($cortado)->not->toContain('09:00', '10:00');

    // Buffer de 30 min: 10:30 < 10:15+30 → corta também; 11:00 abre o dia.
    $comBuffer = iniciosDe($this->engine->slots(baseConsulta([
        'agora' => diaTeste('10:15'),
        'bufferMinutos' => 30,
    ])));
    expect($comBuffer[0])->toBe('11:00');
});

it('respeita o passo do intervalo_agendamento', function () {
    $meiaHora = $this->engine->slots(baseConsulta([
        'janelasBarbeiros' => [janelaTeste(1, '09:00', '11:00')],
    ]));
    // Passo 30, duração 30: 09:00, 09:30, 10:00, 10:30 (encosto em 11:00).
    expect(iniciosDe($meiaHora))->toBe(gradeEsperada('09:00', '11:00', 30));

    $umaHora = $this->engine->slots(baseConsulta([
        'janelasBarbeiros' => [janelaTeste(1, '09:00', '11:00')],
        'passoMinutos' => 60,
    ]));
    expect(iniciosDe($umaHora))->toBe(gradeEsperada('09:00', '11:00', 60));
});

it('valida passo e duração mínimos', function () {
    expect(fn () => $this->engine->slots(baseConsulta(['passoMinutos' => 0])))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $this->engine->slots(baseConsulta(['duracaoMinutos' => 0])))
        ->toThrow(InvalidArgumentException::class);
});

it('valida formato de horário das janelas', function () {
    expect(fn () => $this->engine->slots(baseConsulta([
        'janelasBarbeiros' => [['barbeiro_id' => 1, 'inicio' => 'nove', 'fim' => '18:00']],
    ])))->toThrow(InvalidArgumentException::class);
});
