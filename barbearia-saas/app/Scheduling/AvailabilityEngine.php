<?php

namespace App\Scheduling;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Motor de disponibilidade — DOMÍNIO PURO (D3, tasks/plan.md Task 1.1).
 *
 * Não usa Eloquent nem facades: recebe entradas planas (arrays + DTOs) e
 * devolve Slot[]. As Actions (App\Actions\Agendamento\*) buscam os dados do
 * banco, montam uma AvailabilityQuery e chamam esta engine.
 *
 * Regras de D3:
 *  - Janela do dia = dias de funcionamento da barbearia ∩ abertura/fechamento
 *    da barbearia ∩ horários de trabalho do barbeiro naquele dia.
 *  - Passo da grade = `intervalo_agendamento` (minutos), ancorado no início da
 *    janela efetiva (interseção das duas janelas).
 *  - Um slot é descartado se: colide com algum BusyInterval do barbeiro
 *    (touching não conta — reservas em sequência são permitidas), terminaria
 *    após o fechamento/fim do expediente do barbeiro, ou já começou
 *    (agora + buffer, buffer 0 por padrão).
 *  - Fim do slot = início + Σ duração dos serviços (duracaoMinutos).
 *  - barbeiroId null = "qualquer barbeiro": para cada início da grade, retorna
 *    o PRIMEIRO barbeiro livre na ordem em que as janelas foram recebidas
 *    (decisão do plan.md: primeiro livre, não o menos ocupado).
 *
 * D9: as horas são o horário local da barbearia. A engine é agnóstica de
 * fuso — usa o fuso dos objetos recebidos; strings são ancoradas no fuso do
 * dia informado.
 */
final class AvailabilityEngine
{
    /**
     * @return list<Slot> slots do dia, ordenados por início.
     *
     * @throws \InvalidArgumentException em entradas inválidas (passo/duração, formato de horário).
     */
    public function slots(AvailabilityQuery $query): array
    {
        if ($query->passoMinutos < 1) {
            throw new \InvalidArgumentException('O passo (intervalo_agendamento) deve ser de pelo menos 1 minuto.');
        }

        if ($query->duracaoMinutos < 1) {
            throw new \InvalidArgumentException('A duração total dos serviços deve ser de pelo menos 1 minuto.');
        }

        $dia = $this->normalizarDia($query->data);

        // Dia não funcionante: nenhum barbeiro/agenda naquele dia.
        if (! in_array(strtolower($dia->format('D')), $query->diasFuncionamento, true)) {
            return [];
        }

        $janelaBarbearia = $this->janelaDoDia($dia, $query->abertura, $query->fechamento);

        if ($janelaBarbearia === null) {
            return [];
        }

        $corte = $query->agora === null
            ? null
            : $this->paraImmutable($query->agora)->modify(sprintf('+%d minutes', max(0, $query->bufferMinutos)));

        // Barbeiro específico: grade dele; sem horário no dia = sem slots.
        if ($query->barbeiroId !== null) {
            $janelaBarbeiro = $this->janelaDeUmBarbeiro($query->barbeiroId, $query->janelasBarbeiros);

            if ($janelaBarbeiro === null) {
                return []; // barbeiro sem horário cadastrado no dia
            }

            $this->validarJanela($janelaBarbeiro);

            return $this->paraSlots($this->slotsDeUmaJanela(
                $dia,
                $janelaBarbearia,
                $janelaBarbeiro,
                $this->intervalosDoBarbeiro($query->barbeiroId, $query->ocupados),
                $query->duracaoMinutos,
                $query->passoMinutos,
                $corte,
            ), $query->barbeiroId);
        }

        // "Qualquer barbeiro": união das grades de todos os barbeiros; no
        // primeiro início repetido fica o primeiro barbeiro da lista (livre).
        $porInicio = [];

        foreach ($query->janelasBarbeiros as $janela) {
            $barbeiroId = (int) ($janela['barbeiro_id'] ?? 0);

            if ($barbeiroId < 1) {
                throw new \InvalidArgumentException('Cada janela do barbeiro deve conter barbeiro_id.');
            }

            $this->validarJanela($janela);

            foreach ($this->slotsDeUmaJanela(
                $dia,
                $janelaBarbearia,
                $janela,
                $this->intervalosDoBarbeiro($barbeiroId, $query->ocupados),
                $query->duracaoMinutos,
                $query->passoMinutos,
                $corte,
            ) as [$inicio, $fim]) {
                // ??= mantém a PRIMEIRA opção (ordem de entrada) por início.
                $porInicio[$inicio->format('YmdHis')] ??= ['inicio' => $inicio, 'fim' => $fim, 'barbeiro_id' => $barbeiroId];
            }
        }

        if ($porInicio === []) {
            return [];
        }

        ksort($porInicio); // chave 'YmdHis' ordena cronologicamente

        return array_map(
            fn (array $opcao): Slot => new Slot($opcao['inicio'], $opcao['fim'], $opcao['barbeiro_id']),
            array_values($porInicio),
        );
    }

    /**
     * Grade de um barbeiro na janela efetiva (interseção barbearia ∩ barbeiro).
     *
     * @param  array{0: DateTimeImmutable, 1: DateTimeImmutable}  $janelaBarbearia
     * @param  array{barbeiro_id: int|string, inicio: string|DateTimeInterface, fim: string|DateTimeInterface}  $janelaBarbeiro
     * @param  list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>  $ocupados
     * @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}> pares [início, fim] livres.
     */
    private function slotsDeUmaJanela(
        DateTimeImmutable $dia,
        array $janelaBarbearia,
        array $janelaBarbeiro,
        array $ocupados,
        int $duracaoMinutos,
        int $passoMinutos,
        ?DateTimeImmutable $corte,
    ): array {
        $janelaBarbeiroNoDia = $this->janelaDoDia($dia, $janelaBarbeiro['inicio'], $janelaBarbeiro['fim']);

        if ($janelaBarbeiroNoDia === null) {
            return [];
        }

        $inicio = max($janelaBarbearia[0], $janelaBarbeiroNoDia[0]);
        $fim = min($janelaBarbearia[1], $janelaBarbeiroNoDia[1]);

        if ($fim <= $inicio) {
            return []; // barbeiro fora do expediente da barbearia
        }

        $passo = sprintf('+%d minutes', $passoMinutos);
        $duracao = sprintf('+%d minutes', $duracaoMinutos);

        $slots = [];
        $cursor = $inicio;

        while (true) {
            $fimSlot = $cursor->modify($duracao);

            if ($fimSlot > $fim) {
                break; // o serviço terminaria após o fim do expediente
            }

            $passado = $corte !== null && $cursor < $corte;

            if (! $passado && $this->livre($cursor, $fimSlot, $ocupados)) {
                $slots[] = [$cursor, $fimSlot];
            }

            $cursor = $cursor->modify($passo);
        }

        return $slots;
    }

    /**
     * Colisão clássica de intervalos semiabertos [início, fim):
     * inicia < fimOcupado && inícioOcupado < fim. Touching (encostado) é livre.
     *
     * @param  list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>  $ocupados
     */
    private function livre(DateTimeImmutable $inicio, DateTimeImmutable $fim, array $ocupados): bool
    {
        foreach ($ocupados as [$inicioOcupado, $fimOcupado]) {
            if ($inicio < $fimOcupado && $inicioOcupado < $fim) {
                return false;
            }
        }

        return true;
    }

    private function validarJanela(array $janela): void
    {
        if (! isset($janela['inicio'], $janela['fim'])) {
            throw new \InvalidArgumentException('Cada janela do barbeiro deve conter inicio e fim.');
        }
    }

    /**
     * @param  array<int, array{barbeiro_id: int|string, inicio: string|DateTimeInterface, fim: string|DateTimeInterface}>  $janelas
     * @return array{barbeiro_id: int|string, inicio: string|DateTimeInterface, fim: string|DateTimeInterface}|null
     */
    private function janelaDeUmBarbeiro(int $barbeiroId, array $janelas): ?array
    {
        foreach ($janelas as $janela) {
            if ((int) ($janela['barbeiro_id'] ?? 0) === $barbeiroId) {
                return $janela;
            }
        }

        return null;
    }

    /**
     * Intervalos ocupados relevantes ao barbeiro. barbeiroId null no intervalo
     * = reserva "qualquer barbeiro" que ainda não foi resolvida → bloqueia todos.
     *
     * @param  list<BusyInterval>  $ocupados
     * @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>
     */
    private function intervalosDoBarbeiro(?int $barbeiroId, array $ocupados): array
    {
        $relevantes = [];

        foreach ($ocupados as $ocupado) {
            if ($ocupado->barbeiroId !== null && $ocupado->barbeiroId !== $barbeiroId) {
                continue; // ocupação de outro barbeiro
            }

            $relevantes[] = [$this->paraImmutable($ocupado->inicio), $this->paraImmutable($ocupado->fim)];
        }

        return $relevantes;
    }

    /**
     * @param  list<array{0: DateTimeImmutable, 1: DateTimeImmutable}>  $pares
     * @return list<Slot>
     */
    private function paraSlots(array $pares, ?int $barbeiroId): array
    {
        return array_map(fn (array $par): Slot => new Slot($par[0], $par[1], $barbeiroId), $pares);
    }

    /**
     * Janela [início, fim] do dia: aceita 'H:i', 'H:i:s' ou objeto (cast
     * `datetime:H:i` vem como Carbon com data de base) e ancora no dia.
     * fim < início = janela que atravessa a meia-noite (fim no dia seguinte).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable}|null null = janela vazia.
     */
    private function janelaDoDia(DateTimeImmutable $dia, string|DateTimeInterface $inicio, string|DateTimeInterface $fim): ?array
    {
        $inicio = $this->horaNoDia($dia, $inicio);
        $fim = $this->horaNoDia($dia, $fim);

        if ($fim == $inicio) {
            return null;
        }

        if ($fim < $inicio) {
            $fim = $fim->modify('+1 day');
        }

        return [$inicio, $fim];
    }

    private function horaNoDia(DateTimeImmutable $dia, string|DateTimeInterface $hora): DateTimeImmutable
    {
        if ($hora instanceof DateTimeInterface) {
            $valor = $hora->format('H:i:s');
        } else {
            $valor = trim((string) $hora);

            if (preg_match('/^\d{1,2}:\d{2}$/', $valor) === 1) {
                $valor .= ':00';
            }

            if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $valor) !== 1) {
                throw new \InvalidArgumentException(sprintf("Horário inválido: '%s'. Formatos aceitos: 'H:i' ou 'H:i:s'.", $valor));
            }
        }

        $ancorado = DateTimeImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $dia->format('Y-m-d').' '.$valor,
            $dia->getTimezone(),
        );

        if ($ancorado === false) {
            throw new \InvalidArgumentException(sprintf("Horário inválido: '%s'.", $valor));
        }

        return $ancorado;
    }

    /**
     * Dia informado em DateTimeImmutable à meia-noite (fuso do próprio valor).
     */
    private function normalizarDia(DateTimeImmutable|string $data): DateTimeImmutable
    {
        $dia = is_string($data) ? DateTimeImmutable::createFromFormat('!Y-m-d', $data) : $data;

        if (! $dia instanceof DateTimeImmutable) {
            try {
                $dia = new DateTimeImmutable((string) $data);
            } catch (\Exception $excecao) {
                throw new \InvalidArgumentException("Dia inválido para consulta: '{$data}'.", 0, $excecao);
            }
        }

        return $dia->setTime(0, 0);
    }

    private function paraImmutable(DateTimeInterface|string $valor): DateTimeImmutable
    {
        if (is_string($valor)) {
            return new DateTimeImmutable($valor);
        }

        return $valor instanceof DateTimeImmutable ? $valor : DateTimeImmutable::createFromInterface($valor);
    }
}
