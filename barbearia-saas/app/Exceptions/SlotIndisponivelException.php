<?php

namespace App\Exceptions;

use Throwable;

/**
 * Exceção de domínio (D4): o slot consultado sumiu na revalidação transacional
 * (ou a entrada fora da grade) e nada foi gravado. O código `SLOT_UNAVAILABLE`
 * é o mapeamento previsto no contrato de erros da API (D5).
 */
final class SlotIndisponivelException extends \RuntimeException
{
    public const CODIGO = 'SLOT_UNAVAILABLE';

    public function __construct(
        public readonly string $data,
        public readonly string $horarioInicio,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            sprintf(
                'O horário %s de %s não está mais disponível. Escolha outro horário.',
                $horarioInicio,
                $data,
            ),
            409, // conflito — outro cliente reservou primeiro
            $previous,
        );
    }

    public static function paraSlot(string $data, string $horarioInicio): self
    {
        return new self($data, $horarioInicio);
    }
}
