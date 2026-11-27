<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Erro de domínio da agenda no fallback interno do gateway da máquina
 * (slot ocupado, fora do horário, sem barbeiro). A máquina trata como
 * "slot vencido/erro de domínio": mensagem simpática + volta estado anterior.
 *
 * Não é a App\Exceptions\SlotIndisponivelException prometida pelo agent do
 * AvailabilityEngine (nome reservado dele) — a máquina captura as duas.
 */
class AgendaIndisponivelException extends RuntimeException
{
}
