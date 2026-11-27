<?php

namespace App\Services\LLM;

/**
 * Driver "fake" do cliente de decisões (config ollama.driver = fake):
 * devolve decisões determinísticas SEM rede/chave, para dev e simulador.
 *
 * Dois níveis de determinismo:
 *  1. `registrar([])`: mapa pergunta_id => valor fixado pelo chamador
 *     (usado pelos testes para forçar decisões por pergunta, em ordem).
 *  2. Sem script para um id => default pelo TIPO da pergunta:
 *     choice => primeiro rótulo declarado; noul => true; score => nível do meio.
 *
 * Nos testes, o DecisionClientFactory é substituído para entregar uma
 * FakeDecisionClient com script próprio (fake client registrável no container).
 */
final class FakeDecisionClient
{
    /** @var array<string, string|bool|int> */
    private array $scriptados = [];

    /**
     * @param  array<string, string|bool|int>  $decisoesPorPergunta
     * @return $this
     */
    public function registrar(array $decisoesPorPergunta): static
    {
        foreach ($decisoesPorPergunta as $id => $valor) {
            $this->scriptados[(string) $id] = $valor;
        }

        return $this;
    }

    /**
     * Assinatura idêntica à do DecisionClient real.
     *
     * @param  list<Question>  $questions
     * @return list<Decision>
     */
    public function decidir(string $state, array $questions): array
    {
        $decisoes = [];

        foreach ($questions as $question) {
            if (array_key_exists($question->id, $this->scriptados)) {
                $valor = $this->scriptados[$question->id];
            } else {
                $valor = match ($question->tipo) {
                    TipoPergunta::Choice => (string) (array_key_first($question->opcoes) ?? '1'),
                    TipoPergunta::Noul => true, // flui o fluxo feliz
                    TipoPergunta::Score => (int) intdiv(max(count($question->range) - 1, 0), 2),
                };
            }

            $decisoes[] = new Decision($question->id, $valor);
        }

        return $decisoes;
    }
}
