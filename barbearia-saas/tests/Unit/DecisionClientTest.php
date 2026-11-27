<?php

namespace Tests\Unit;

use App\Exceptions\DecisionClientException;
use App\Services\LLM\Decision;
use App\Services\LLM\DecisionClient;
use App\Services\LLM\DecisionClientFactory;
use App\Services\LLM\FakeDecisionClient;
use App\Services\LLM\Question;
use App\Services\LLM\TipoPergunta;
use Illuminate\Support\Facades\Http;

/**
 * Fixture = FONTE DO CONTRATO da API System One (clef):
 * os JSON abaixo são cópias dos exemplos da documentação oficial
 * (https://docs.ollama.com/api/systemone + ollama.com/library/clef),
 * fixados para travar a integração. Nenhum teste aqui alcança a rede.
 */
final class FixturesSystemOne
{
    /** Exemplo multi-tipo da doc (choice + noul + score). */
    public static function respostaMulti(): array
    {
        return [
            'model' => 'clef',
            'answers' => [
                'servico' => [
                    'type' => 'choice',
                    'choice' => '2',
                    'probabilities' => ['1' => 0.31, '2' => 0.6712, '3' => 0.0188],
                    'confidence' => 0.9667,
                ],
                'confirmar' => ['type' => 'noul', 'noul' => 0.9816],
                'urgencia' => [
                    'type' => 'score',
                    'score' => 1.5481,
                    'legend' => ['0' => 'baixo', '1' => 'medio', '2' => 'alto'],
                    'probabilities' => ['0' => 0.2171, '1' => 0.2778, '2' => 0.6351],
                    'confidence' => 0.2322,
                ],
            ],
            'usage' => ['input_tokens' => 332, 'output_tokens' => 0],
        ];
    }

    /** Mensagem de erro documentada: { "error": string }. */
    public static function respostaErro(string $mensagem): array
    {
        return ['error' => $mensagem];
    }
}

it('envia o payload System One exato e interpreta as decisões (choice/noul/score)', function () {
    Http::fake([
        'ollama.com/v1/systemone' => Http::response(FixturesSystemOne::respostaMulti(), 200),
    ]);

    $client = new DecisionClient('https://ollama.com', 'OLLAMA_CHAVE_TESTE', 'clef:cloud', 20);

    $decisoes = $client->decidir('MENSAGEM DO CLIENTE: quero a barba, e com urgência', [
        new Question('servico', TipoPergunta::Choice, 'Qual serviço o cliente quer?', [
            '1' => 'Corte de Cabelo, R$ 35, duração 30 minutos',
            '2' => 'Barba, R$ 25, duração 20 minutos',
            '3' => 'Corte + Barba, R$ 55, duração 50 minutos',
        ]),
        new Question('confirmar', TipoPergunta::Noul, 'O cliente confirma o agendamento proposto?'),
        new Question('urgencia', TipoPergunta::Score, 'Quão urgente é o pedido do cliente?', [], ['baixo', 'medio', 'alto']),
    ]);

    // Contrato do request: endpoint, bearer, model, state e shape de questions.
    Http::assertSent(function ($request) {
        return $request->url() === 'https://ollama.com/v1/systemone'
            && $request->hasHeader('Authorization', 'Bearer OLLAMA_CHAVE_TESTE')
            && $request['model'] === 'clef:cloud'
            && $request['state'] === 'MENSAGEM DO CLIENTE: quero a barba, e com urgência'
            && is_array($request['questions']['servico'])
            && $request['questions']['servico']['type'] === 'choice'
            && $request['questions']['servico']['instructions'] === 'Qual serviço o cliente quer?'
            && $request['questions']['servico']['criteria']['2'] === 'Barba, R$ 25, duração 20 minutos'
            // noul sem opções descritas: criteria omitida (campo opcional da API)
            && ! isset($request['questions']['confirmar']['criteria'])
            // score: criteria é LISTA ordenada de níveis
            && $request['questions']['urgencia']['type'] === 'score'
            && $request['questions']['urgencia']['criteria'] === ['baixo', 'medio', 'alto'];
    });

    expect($decisoes)->toHaveCount(3)
        ->and($decisoes[0])->toBeInstanceOf(Decision::class)
        ->and($decisoes[0]->questionId)->toBe('servico')
        ->and($decisoes[0]->valor)->toBe('2') // choice => rótulo (string)
        ->and($decisoes[1]->questionId)->toBe('confirmar')
        ->and($decisoes[1]->valor)->toBeTrue // noul 0.9816 >= 0.5
        ->and($decisoes[2]->questionId)->toBe('urgencia')
        ->and($decisoes[2]->valor)->toBe(2); // score 1.5481 -> arredonda p/ nível 2
});

it('não envia keep_alive no request (campo válido só em servidor local)', function () {
    Http::fake(['ollama.com/v1/systemone' => Http::response([
        'model' => 'clef:cloud',
        'answers' => ['p' => ['type' => 'noul', 'noul' => 0.9]],
        'usage' => ['input_tokens' => 5, 'output_tokens' => 0],
    ], 200)]);

    (new DecisionClient('https://ollama.com', 'k', 'clef:cloud', 20))
        ->decidir('x', [new Question('p', TipoPergunta::Noul, 'ok?')]);

    Http::assertSent(function ($request) {
        return ! array_key_exists('keep_alive', $request->data());
    });
});

it('interpreta noul abaixo de 0.5 como falso', function () {
    Http::fake(['ollama.com/v1/systemone' => Http::response([
        'model' => 'clef',
        'answers' => ['p' => ['type' => 'noul', 'noul' => 0.4200]],
        'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
    ], 200)]);

    $decisoes = (new DecisionClient('https://ollama.com', null, 'clef:cloud', 20))
        ->decidir('não', [new Question('p', TipoPergunta::Noul, 'confirma?')]);

    expect($decisoes[0]->valor)->toBeFalse();
});

it('lança DecisionClientException em erro HTTP da API (shape { error })', function () {
    Http::fake(['ollama.com/v1/systemone' => Http::response(FixturesSystemOne::respostaErro('model not found'), 404)]);

    (new DecisionClient('https://ollama.com', null, 'clef:cloud', 20))
        ->decidir('x', [new Question('p', TipoPergunta::Noul, 'ok?')]);
})->throws(DecisionClientException::class, '404');

it('lança DecisionClientException quando clef responde rótulo fora das opções', function () {
    Http::fake(['ollama.com/v1/systemone' => Http::response([
        'model' => 'clef',
        'answers' => ['p' => ['type' => 'choice', 'choice' => '99', 'probabilities' => [], 'confidence' => 0.1]],
        'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
    ], 200)]);

    (new DecisionClient('https://ollama.com', null, 'clef:cloud', 20))
        ->decidir('x', [new Question('p', TipoPergunta::Choice, 'menu?', ['1' => 'A', '2' => 'B'])]);
})->throws(DecisionClientException::class);

it('lança DecisionClientException quando falta resposta de pergunta pedida', function () {
    Http::fake(['ollama.com/v1/systemone' => Http::response([
        'model' => 'clef',
        'answers' => [], // nenhuma resposta
        'usage' => ['input_tokens' => 10, 'output_tokens' => 0],
    ], 200)]);

    (new DecisionClient('https://ollama.com', null, 'clef:cloud', 20))
        ->decidir('x', [new Question('p', TipoPergunta::Noul, 'ok?')]);
})->throws(DecisionClientException::class);

it('rejeita pergunta com id fora do charset da API antes de chamar rede', function () {
    Http::fake();

    $excecao = null;
    try {
        (new DecisionClient('https://ollama.com', null, 'clef:cloud', 20))
            ->decidir('x', [new Question('id com espaco!', TipoPergunta::Noul, 'ok?')]);
    } catch (DecisionClientException $e) {
        $excecao = $e;
    }

    expect($excecao)->not->toBeNull();
    Http::assertNothingSent();
});

it('driver fake devolve decisões determinísticas por padrão (choice=primeira, noul=true)', function () {
    config()->set('ollama.driver', 'fake');

    $client = app(DecisionClientFactory::class)->criar();

    expect($client)->toBeInstanceOf(FakeDecisionClient::class);

    $decisoes = $client->decidir('qualquer state', [
        new Question('intencao', TipoPergunta::Choice, 'intencao?', ['agendar' => 'a', 'consultar' => 'b']),
        new Question('confirmar', TipoPergunta::Noul, 'confirma?'),
        new Question('nivel', TipoPergunta::Score, 'quanto?', [], ['um', 'dois', 'tres', 'quatro']),
    ]);

    expect($decisoes[0]->valor)->toBe('agendar')
        ->and($decisoes[1]->valor)->toBeTrue()
        ->and($decisoes[2]->valor)->toBe(1); // meio do range 0..3
});

it('driver fake aceita decisões registradas por pergunta (id => valor)', function () {
    $fake = (new FakeDecisionClient())->registrar([
        'intencao' => 'cancelar',
        'servico' => '2',
        'confirmar' => false,
    ]);

    $decisoes = $fake->decidir('state', [
        new Question('intencao', TipoPergunta::Choice, 'i?', ['agendar' => 'a', 'cancelar' => 'c']),
        new Question('servico', TipoPergunta::Choice, 's?', ['1' => 'A', '2' => 'B']),
        new Question('confirmar', TipoPergunta::Noul, 'c?'),
        new Question('outro', TipoPergunta::Noul, 'o?'),
    ]);

    expect($decisoes[0]->valor)->toBe('cancelar')
        ->and($decisoes[1]->valor)->toBe('2')
        ->and($decisoes[2]->valor)->toBeFalse()
        // não registrada -> default determinístico
        ->and($decisoes[3]->valor)->toBeTrue();
});
