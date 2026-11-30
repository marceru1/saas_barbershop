<?php

namespace App\Machines;

/**
 * DTO do JSON persistido em conversas.contexto:
 * { estado, servico_id?, barbeiro_id?, slot?, agendamento_id?, tentativas_llm, menu? }
 *
 * - slot: slot já ESCOLHIDO pelo cliente, ainda a confirmar:
 *         { data: 'Y-m-d', inicio: 'H:i', fim: 'H:i', barbeiro_id: ?int }
 * - agendamento_id: agendamento preso ao modo Menu quando o cliente escolhe
 *   qual horário cancelar (evita depender da ordem da lista no próximo turno).
 * - tentativas_llm: espelho contador de falhas (fonte de verdade é a coluna
 *   conversas.tentativas_llm; mantém os dois sincronizados de propósito).
 * - menu: sub-estado do modo Menu ('cancelar_escolher', 'cancelar_confirmar').
 *
 * Chaves desconhecidas do JSON são preservadas? Não por opção: o contexto é
 * propriedade da máquina; extras são descartados no toArray (contrato enxuto).
 */
final class ContextoConversa
{
    public function __construct(
        public EstadoFluxo $estado = EstadoFluxo::Intencao,
        public ?int $servicoId = null,
        public ?int $barbeiroId = null,
        public ?array $slot = null,
        public ?int $agendamentoId = null,
        public int $tentativasLlm = 0,
        public ?string $menu = null,
        public int $tentativasNome = 0,
    ) {
    }

    /**
     * @param  mixed  $data  decodificado de conversas.contexto (null/JSON inválido -> padrão)
     */
    public static function fromArray(mixed $data): self
    {
        $data = is_array($data) ? $data : [];

        return new self(
            estado: EstadoFluxo::tryFrom((string) ($data['estado'] ?? '')) ?? EstadoFluxo::Intencao,
            servicoId: isset($data['servico_id']) ? (int) $data['servico_id'] : null,
            barbeiroId: isset($data['barbeiro_id']) ? (int) $data['barbeiro_id'] : null,
            slot: is_array($data['slot'] ?? null) ? $data['slot'] : null,
            agendamentoId: isset($data['agendamento_id']) ? (int) $data['agendamento_id'] : null,
            tentativasLlm: (int) ($data['tentativas_llm'] ?? 0),
            menu: isset($data['menu']) && is_string($data['menu']) ? $data['menu'] : null,
            tentativasNome: (int) ($data['tentativas_nome'] ?? 0),
        );
    }

    /**
     * @return array<string, mixed> apenas as chaves não-nulas/úteis (JSON enxuto)
     */
    public function toArray(): array
    {
        return array_filter([
            'estado' => $this->estado->value,
            'servico_id' => $this->servicoId,
            'barbeiro_id' => $this->barbeiroId,
            'slot' => $this->slot,
            'agendamento_id' => $this->agendamentoId,
            'tentativas_llm' => $this->tentativasLlm,
            'menu' => $this->menu,
            'tentativas_nome' => $this->tentativasNome,
        ], static fn ($v) => $v !== null);
    }
}
