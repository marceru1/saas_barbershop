<?php

use App\Enums\AgendamentoStatus;
use App\Enums\ConversaModo;
use App\Enums\ConversaStatus;
use App\Enums\LembreteStatus;
use App\Enums\LembreteTipo;
use App\Enums\MensagemDirecao;
use App\Enums\MensagemTipo;
use App\Enums\MensagemProcessadoPor;
use App\Models\Agendamento;
use App\Models\Barbearia;
use App\Models\Barbeiro;
use App\Models\Cliente;
use App\Models\Conversa;
use App\Models\Lembrete;
use App\Models\Servico;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Silber\Bouncer\BouncerFacade as Bouncer;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->barbearia = Barbearia::factory()->create();

    $this->admin = User::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'email'        => 'admin@barbearia.dev',
    ]);
    Bouncer::assign('admin')->to($this->admin);

    $this->servico = Servico::create([
        'barbearia_id'    => $this->barbearia->id,
        'nome'            => 'Corte Masculino',
        'preco'           => 45.00,
        'duracao_minutos' => 40,
        'categoria'       => 'Corte',
        'ativo'           => true,
    ]);

    $this->cliente = Cliente::factory()->create(['barbearia_id' => $this->barbearia->id]);
    $this->barbeiro = Barbeiro::factory()->create(['barbearia_id' => $this->barbearia->id]);

    // Factory resolve cliente/barbeiro via closure, mas passa ids fixos p/ relações
    $this->agendamento = Agendamento::factory()
        ->afterCreating(function (Agendamento $agendamento) {
            $agendamento->servicos()->attach($this->servico->id, [
                'preco_cobrado' => $this->servico->preco,
            ]);
        })
        ->create([
            'barbearia_id' => $this->barbearia->id,
            'cliente_id'   => $this->cliente->id,
            'barbeiro_id'  => $this->barbeiro->id,
            'data'         => now()->format('Y-m-d'),
            'status'       => AgendamentoStatus::Concluido,
        ]);

    $futuro = Agendamento::factory()->create([
        'barbearia_id' => $this->barbearia->id,
        'cliente_id'   => $this->cliente->id,
        'barbeiro_id'  => $this->barbeiro->id,
        'data'         => now()->addDays(3)->format('Y-m-d'),
        'status'       => AgendamentoStatus::Pendente,
    ]);

    $this->lembrete = Lembrete::create([
        'barbearia_id'   => $this->barbearia->id,
        'agendamento_id' => $futuro->id,
        'tipo'           => LembreteTipo::VinteQuatroHoras,
        'status'         => LembreteStatus::Pendente,
    ]);

    $conversa = Conversa::create([
        'barbearia_id' => $this->barbearia->id,
        'cliente_id'   => $this->cliente->id,
        'status'       => ConversaStatus::Ativa,
        'modo'         => ConversaModo::Llm,
        'canal'        => 'whatsapp',
    ]);
    $conversa->mensagens()->create([
        'barbearia_id'   => $this->barbearia->id,
        'direcao'        => MensagemDirecao::Entrada,
        'conteudo'       => 'Tem horário hoje?',
        'tipo'           => MensagemTipo::Texto,
        'processado_por' => MensagemProcessadoPor::Llm,
    ]);
    $this->conversa = $conversa;
});

it('login do painel responde 200 e páginas protegidas redirecionam', function () {
    get('/admin/login')->assertOk();
    get('/admin')->assertRedirect('/admin/login');
});

it('carrega listagens e páginas de criação autenticado como admin', function () {
    actingAs($this->admin);

    foreach ([
        '/admin',
        '/admin/agenda-hoje',
        '/admin/servicos',
        '/admin/servicos/create',
        '/admin/barbeiros',
        '/admin/barbeiros/create',
        '/admin/clientes',
        '/admin/clientes/create',
        '/admin/barbearias',
        '/admin/barbearias/create',
        '/admin/users',
        '/admin/users/create',
        '/admin/agendamentos',
        '/admin/agendamentos/create',
        '/admin/lembretes',
        '/admin/conversas',
    ] as $url) {
        get($url)->assertOk();
    }
});

it('carrega páginas de view e edição autenticado como admin', function () {
    actingAs($this->admin);

    foreach ([
        '/admin/servicos/'.$this->servico->id,
        '/admin/servicos/'.$this->servico->id.'/edit',
        '/admin/barbeiros/'.$this->barbeiro->id.'/edit',
        '/admin/clientes/'.$this->cliente->id,
        '/admin/clientes/'.$this->cliente->id.'/edit',
        '/admin/barbearias/'.$this->barbearia->id.'/edit',
        '/admin/users/'.$this->admin->id.'/edit',
        '/admin/agendamentos/'.$this->agendamento->id.'/edit',
        '/admin/lembretes/'.$this->lembrete->id,
        '/admin/conversas/'.$this->conversa->id,
    ] as $url) {
        get($url)->assertOk();
    }
});
