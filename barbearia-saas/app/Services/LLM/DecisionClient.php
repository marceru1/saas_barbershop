<?php

namespace App\Services\LLM;

use App\Exceptions\DecisionClientException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Cliente HTTP do modelo de decisões clef (Cloudflare) via System One API
 * da Ollama — POST {base_url}/v1/systemone em um único request por turno.
 *
 * DECISÃO DE TRANSPORTE: usei o HTTP client do Laravel (Guzzle) em vez do
 * Saloon, já que o fluxo faz EXATAMENTE UM POST por pergunta — o Saloon
 * (connector + request + plugin) não compensa para um endpoint único, e o
 * cliente nativo dá o mesmo isolamento nos testes via Http::fake()["fixtures"
 * em tests/Unit/DecisionClientTest.php], sem rede nem API key.
 *
 * Parse ESTRITO do response: campo ausente, answer com `type` divergente da
 * pergunta ou rótulo não-declarado nas opções -> DecisionClientException.
 * Assim o AgendamentoFlow pode contar falhas e degradar para o menu.
 */
final class DecisionClient
{
    public function __construct(
        private ?string $baseUrl = null,
        private ?string $apiKey = null,
        private ?string $model = null,
        private ?int $timeout = null,
    ) {
        // Parâmetros nulos -> config do framework (resolução pelo container
        // sem precisar de provider/binding).
        $this->baseUrl ??= (string) config('ollama.base_url', 'https://ollama.com');
        $this->apiKey ??= config('ollama.api_key');
        $this->model ??= (string) config('ollama.model', 'clef:cloud');
        $this->timeout ??= (int) config('ollama.timeout', 20);
    }

    /**
     * Envia o estado (texto da conversa) + perguntas tipadas e devolve
     * UMA decisão por pergunta, na mesma ordem enviada.
     *
     * @param  list<Question>  $questions  1..64 perguntas (limite da API)
     * @return list<Decision>
     *
     * @throws DecisionClientException em falha de HTTP, erro retornado pela
     *                                  API ou resposta em shape inesperado.
     */
    public function decidir(string $state, array $questions): array
    {
        if ($questions === []) {
            throw new DecisionClientException('Nenhuma pergunta enviada ao clef (a API exige 1..64).');
        }

        $payload = [
            'model' => $this->model,
            'state' => $state,
            'questions' => $this->montarQuestions($questions),
            // 'keep_alive' => '5m',  // apenas servidor local; o Ollama Cloud ignora.
        ];

        try {
            $request = Http::baseUrl($this->baseUrl)
                ->asJson()
                ->timeout($this->timeout);

            // Ollama Cloud exige Bearer; servidor local ignora header sem chave.
            if (is_string($this->apiKey) && $this->apiKey !== '') {
                $request = $request->withToken($this->apiKey);
            }

            $response = $request->post('/v1/systemone', $payload);
        } catch (ConnectionException $e) {
            throw new DecisionClientException('Falha de conexão com o clef System One: '.$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            // Erro documentado: { "error": string } (400/401/402/404/413/500).
            $error = (string) ($response->json('error') ?? $response->body() ?: 'sem corpo');
            throw new DecisionClientException("clef respondeu HTTP {$response->status()}: {$error}");
        }

        return $this->interpretar($questions, $response->json());
    }

    /**
     * Question -> shape da API. Validação antecipada (ids e cardinalidades)
     * falha rápido antes de gastar tokens/rede.
     *
     * @param  list<Question>  $questions
     * @return array<string, array<string, mixed>>
     */
    private function montarQuestions(array $questions): array
    {
        $montadas = [];

        foreach ($questions as $question) {
            $this->validarId($question->id);

            $montada = [
                'type' => $question->tipo->value,
                'instructions' => $question->label,
            ];

            match ($question->tipo) {
                TipoPergunta::Choice => $montada['criteria'] = $this->criteriaChoice($question),
                TipoPergunta::Score => $montada['criteria'] = $this->criteriaScore($question),
                // criteria é opcional em noul; envia só se o bot descrever os lados.
                TipoPergunta::Noul => $montada['criteria'] = $question->opcoes === []
                    ? null
                    : ['true' => (string) ($question->opcoes['true'] ?? 'resposta positiva'),
                        'false' => (string) ($question->opcoes['false'] ?? 'resposta negativa')],
            };

            if ($montada['criteria'] === null) {
                unset($montada['criteria']);
            }

            $montadas[$question->id] = $montada;
        }

        if (count($montadas) > 64) {
            throw new DecisionClientException('Clef aceita no máximo 64 perguntas por request.');
        }

        return $montadas;
    }

    /** @return array<string, string|null> */
    private function criteriaChoice(Question $question): array
    {
        $total = count($question->opcoes);
        if ($total < 2) {
            throw new DecisionClientException("Pergunta choice '{$question->id}' precisa de 2+ opções.");
        }

        return $question->opcoes;
    }

    /** @return list<string> */
    private function criteriaScore(Question $question): array
    {
        $niveis = array_values($question->range);
        $total = count($niveis);
        if ($total < 2 || $total > 10) {
            throw new DecisionClientException("Pergunta score '{$question->id}' precisa de 2..10 níveis.");
        }

        return $niveis;
    }

    private function validarId(string $id): void
    {
        if ($id === '' || ! preg_match('/^[A-Za-z0-9_.\-]{1,100}$/', $id)) {
            throw new DecisionClientException("Id de pergunta inválido para o clef: '{$id}'.");
        }
    }

    /**
     * Parse estrito do `answers`: cada pergunta enviada DEVE ter resposta com
     * shape compatível com o seu tipo; pergunta extra no responses também é
     * rejeitada (contrato: "answers come back in the same order").
     *
     * @param  list<Question>  $questions
     * @param  mixed  $corpo  JSON decodificado do response
     * @return list<Decision>
     */
    private function interpretar(array $questions, mixed $corpo): array
    {
        if (! is_array($corpo) || ! is_array($corpo['answers'] ?? null)) {
            throw new DecisionClientException('Resposta do clef sem "answers" em objeto JSON.');
        }

        /** @var array<string, mixed> $answers */
        $answers = $corpo['answers'];
        $esperados = array_map(static fn (Question $q) => $q->id, $questions);
        $inexperados = array_diff(array_keys($answers), $esperados);
        if ($inexperados !== []) {
            throw new DecisionClientException('clef respondeu perguntas não solicitadas: '.implode(', ', $inexperados));
        }

        $decisoes = [];

        foreach ($questions as $question) {
            $resposta = $answers[$question->id] ?? null;
            if (! is_array($resposta)) {
                throw new DecisionClientException("clef não respondeu a pergunta '{$question->id}'.");
            }

            $tipoResposta = is_string($resposta['type'] ?? null) ? $resposta['type'] : null;
            if (($tipoResposta !== $question->tipo->value)) {
                throw new DecisionClientException(
                    "Resposta de '{$question->id}' com type '{$tipoResposta}' divergente da pergunta {$question->tipo->value}."
                );
            }

            $decisoes[] = match ($question->tipo) {
                TipoPergunta::Choice => $this->decisaoChoice($question, $resposta),
                TipoPergunta::Noul => $this->decisaoNoul($question, $resposta),
                TipoPergunta::Score => $this->decisaoScore($question, $resposta),
            };
        }

        return $decisoes;
    }

    /** @param array<string, mixed> $resposta */
    private function decisaoChoice(Question $question, array $resposta): Decision
    {
        $rotulo = $resposta['choice'] ?? null;
        if (! is_string($rotulo) || $rotulo === '' || ! array_key_exists($rotulo, $question->opcoes)) {
            throw new DecisionClientException(
                "clef escolheu rótulo inesperado para '{$question->id}': '".var_export($rotulo, true)."'."
            );
        }

        return new Decision($question->id, $rotulo);
    }

    /** @param array<string, mixed> $resposta */
    private function decisaoNoul(Question $question, array $resposta): Decision
    {
        $probabilidade = $resposta['noul'] ?? null;
        if (! is_numeric($probabilidade)) {
            throw new DecisionClientException("Resposta noul de '{$question->id}' sem número em 'noul'.");
        }

        return new Decision($question->id, (float) $probabilidade >= 0.5);
    }

    /** @param array<string, mixed> $resposta */
    private function decisaoScore(Question $question, array $resposta): Decision
    {
        // Score é média ponderada dos índices (0..N-1), não o nível "vencedor";
        // arredonda para o nível inteiro mais próximo e limita ao range.
        $valor = $resposta['score'] ?? null;
        if (! is_numeric($valor)) {
            throw new DecisionClientException("Resposta score de '{$question->id}' sem número em 'score'.");
        }

        $indice = (int) round((float) $valor);
        $indice = max(0, min(count($question->range) - 1, $indice));

        return new Decision($question->id, $indice);
    }
}
