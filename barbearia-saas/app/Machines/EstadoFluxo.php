<?php

namespace App\Machines;

/**
 * Estados da máquina de agendamento guiada (persistidos em conversas.contexto
 * -> campo "estado" como string; consultados por AgendamentoFlow).
 *
 * Fluxo principal: identificar (1º contato p/ cliente novo) -> intensão ->
 * escolher_servico -> escolher_barbeiro (opcional) -> escolher_horario ->
 * confirmar -> reservado.
 * Estados de consulta/cancelamento (mínimos): consultar, cancelar_escolher,
 * cancelar_confirmar. Menu é o estado do modo de dígitos (fallback pós-LLM).
 */
enum EstadoFluxo: string
{
    case Identificar        = 'identificar';
    case Intencao           = 'intencao';
    case EscolherServico    = 'escolher_servico';
    case EscolherBarbeiro   = 'escolher_barbeiro';
    case EscolherHorario    = 'escolher_horario';
    case Confirmar          = 'confirmar';
    case Reservado          = 'reservado';
    case Consultar          = 'consultar';
    case CancelarEscolher   = 'cancelar_escolher';
    case CancelarConfirmar  = 'cancelar_confirmar';
    case Humano             = 'humano';
    case Menu               = 'menu';

    /**
     * Estados terminais: ao chegar neles a conversa vira Concluida
     * (o webhook abre uma conversa nova na próxima mensagem).
     */
    public function terminal(): bool
    {
        return in_array($this, [self::Reservado, self::Consultar, self::Humano], true);
    }
}
