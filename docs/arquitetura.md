# Arquitetura — Barbearia SaaS

## 1. Visão Geral

SaaS de barbearia onde clientes agendam via WhatsApp conversando com um bot (secretária virtual). O bot usa LLM (Ollama Cloud via openai-php/laravel) para interpretar linguagem natural e executar ações de agendamento, consulta e suporte.

**Stack:**
- **Backend:** Laravel 12 (PHP 8.5)
- **WhatsApp Gateway:** Evolution API v2.3.7 (Docker)
- **LLM:** Ollama Cloud (API compatível OpenAI)
- **Admin Panel:** Filament 5 (TALL Stack)
- **Database:** PostgreSQL 17
- **Cache/Fila:** Redis
- **Queue Supervisor:** Laravel Horizon
- **Monitoramento:** Laravel Pulse + Telescope

---

## 2. Arquitetura Geral

```
┌─────────────────────────────────────────────────────────────┐
│                        WhatsApp                              │
│  (cliente) ──mensagem natural──┐                            │
│  (admin)   ──comando (#)──────┤                            │
└──────────────────────────────┬──────────────────────────────┘
                               │ Webhook (POST)
                               ▼
┌──────────────────────────────────────────────────────────────┐
│  Evolution API (Docker :8081)                                │
│  Instância: barbearia_saas                                   │
│  Gerencia conexão WhatsApp, envia/recebe mensagens            │
└──────────────────┬───────────────────────────────────────────┘
                   │ Webhook → Laravel
                   ▼
┌──────────────────────────────────────────────────────────────┐
│  Laravel 12 (:8001)                                          │
│                                                              │
│  ┌──────────────────┐  ┌──────────────────────────────┐      │
│  │ Webhook          │  │  LLM Service                  │      │
│  │ Controller       │──▶  (openai-php/laravel)         │      │
│  │ POST /api/       │  │  → Ollama Cloud              │      │
│  │ webhook/evolution│  │  Interpreta linguagem natural │      │
│  └────────┬─────────┘  │  Decide ação (agendar,       │      │
│           │            │  consultar, responder)       │      │
│           │            └──────────────┬────────────────┘      │
│           ▼                           ▼                       │
│  ┌────────────────────────────────────────────────────┐        │
│  │  Core Domain                                      │        │
│  │                                                    │        │
│  │  ┌──────────────┐  ┌──────────────┐               │        │
│  │  │ Agendamento  │  │ Cliente      │               │        │
│  │  │ - CRUD       │  │ - Cadastro   │               │        │
│  │  │ - Disponib.  │  │ - Histórico  │               │        │
│  │  │ - Lembretes  │  │ - WhatsApp   │               │        │
│  │  └──────────────┘  └──────────────┘               │        │
│  │  ┌──────────────┐  ┌──────────────┐               │        │
│  │  │ Barbeiro     │  │ Serviço/     │               │        │
│  │  │ - Perfil     │  │ Produto      │               │        │
│  │  │ - Agenda     │  │ - Catálogo   │               │        │
│  │  │ - Comissão   │  │ - Preço      │               │        │
│  │  └──────────────┘  └──────────────┘               │        │
│  └──────────────────────────┬─────────────────────────┘        │
│                             │                                  │
│  ┌──────────────────────────▼─────────────────────────┐        │
│  │  Filament Admin (/admin)                           │        │
│  │  - CRUD Barbeiros, Serviços, Produtos              │        │
│  │  - CRUD Agendamentos, Clientes                     │        │
│  │  - Dashboard com gráficos de faturamento           │        │
│  │  - Relatórios (diário, semanal, mensal)            │        │
│  │  - Gerenciamento de usuários (Bouncer RBAC)        │        │
│  └─────────────────────────────────────────────────────┘        │
│                                                              │
│  ┌─────────────────────────────────────────────────────┐      │
│  │  WhatsApp Outbound (Saloon → Evolution API)         │      │
│  │  - Envio de confirmação de agendamento              │      │
│  │  - Lembrete automático (job agendado)               │      │
│  │  - Resposta do LLM                                 │      │
│  │  - Comandos admin (#)                              │      │
│  └─────────────────────────────────────────────────────┘      │
│                                                              │
│  ┌─────────────────────────────────────────────────────┐      │
│  │  Jobs (Horizon / Redis)                             │      │
│  │  - EnviarMensagemWhatsApp (rate limited)            │      │
│  │  - ProcessarMensagemLLM                             │      │
│  │  - LembreteAgendamento (24h / 1h antes)            │      │
│  └─────────────────────────────────────────────────────┘      │
└──────────────────────────────────────────────────────────────┘
```

---

## 3. Fluxos Principais

### 3.1 Fluxo do Cliente (Agendamento via WhatsApp)

```
Cliente: "quero cortar o cabelo amanhã 14h"
  │
  ▼
Evolution API recebe → webhook POST → Laravel
  │
  ▼
WebhookController recebe payload
  │
  ▼
Job ProcessarMensagemLLM dispatchado
  │
  ▼
LLM Service (openai-php → Ollama Cloud):
  System prompt: "Você é a secretária virtual da Barbearia X.
  Seu trabalho é agendar horários, consultar disponibilidade
  e responder dúvidas dos clientes."
  ─────────────────────────────────────────────
  Cliente: quero cortar o cabelo amanhã 14h
  ─────────────────────────────────────────────
  LLM identifica:
    - intenção: agendar
    - serviço: corte de cabelo
    - data: amanhã (calcula)
    - horário: 14h
    - barbeiro: não especificado
  ─────────────────────────────────────────────
  LLM responde: "Ótimo! Temos horário às 14h com João ou
  Pedro. Qual você prefere?"
  │
  ▼
WhatsApp Outbound (Saloon → Evolution API):
  Envia resposta para o cliente
  │
  ▼
Cliente: "João"
  │
  ▼
(repete ciclo)
  │
  ▼
LLM confirma → salva Agendamento no banco
  → envia confirmação: "Agendado! Corte com João,
    amanhã 14h. Enviamos lembrete. ✂️"
```

### 3.2 Fluxo do Admin (Suporte via WhatsApp)

```
Admin: "#agenda"
  │
  ▼
Webhook → LLM identifica comando (#)
  → verifica se número é de admin (Bouncer)
  → busca agendamentos do dia
  → responde: "Agenda de hoje (30/07):
    10h - Pedro (corte)
    14h - Lucas (barba)
    16h - Marcos (corte + barba)"
  │
  ▼
Admin: "#relatorio"
  → faturamento do dia/semana/mês
  │
Admin: "#add-barbeiro João Silva"
  → cria barbeiro no banco
  → confirma via zap
  │
Admin: "#cancelar 14h"
  → cancela agendamento das 14h
  → avisa cliente via zap
```

### 3.3 Fluxo de Lembretes Automáticos

```
Job LembreteAgendamento (Horizon)
  │
  ├── 24h antes: "Olá! Lembramos do seu corte amanhã às 14h
  │   com João. Confirma? Responda 'sim' ou 'cancelar'."
  │
  └── 1h antes: "Seu horário é daqui a 1h! Estamos te
      esperando. ✂️"
```

---

## 4. Modelo de Dados

### 4.1 Entidades Principais

```sql
-- Barbearia (para futuro multi-tenant)
barbearias
  id, nome, endereco, telefone, evolution_instance_id,
  horario_abertura, horario_fechamento, dias_funcionamento,
  created_at, updated_at

-- Barbeiro
barbeiros
  id, barbearia_id (FK), nome, telefone, email,
  foto, especialidades (JSON), comissao_percentual,
  ativo, created_at, updated_at

-- Serviço
servicos
  id, barbearia_id (FK), nome, descricao, preco,
  duracao_minutos, categoria, ativo, created_at, updated_at

-- Produto (venda na barbearia)
produtos
  id, barbearia_id (FK), nome, descricao, preco,
  estoque, categoria, ativo, created_at, updated_at

-- Cliente
clientes
  id, barbearia_id (FK), nome, telefone (único por barbearia),
  email, data_nascimento, observacoes, total_visitas,
  ultima_visita, created_at, updated_at

-- Agendamento
agendamentos
  id, barbearia_id (FK), cliente_id (FK), barbeiro_id (FK),
  servico_id (FK), data, horario_inicio, horario_fim,
  status (pendente, confirmado, cancelado, concluido),
  origem (whatsapp, admin), observacoes,
  lembretes_enviados (JSON), created_at, updated_at

-- Venda (produtos)
vendas
  id, barbearia_id (FK), cliente_id (FK), agendamento_id (FK),
  total, forma_pagamento, created_at

-- Itens da Venda
venda_itens
  id, venda_id (FK), produto_id (FK), quantidade, preco_unitario
```

### 4.2 User (Laravel + Bouncer)

```sql
users
  id, name, email, password, barbearia_id (FK),
  telefone, tipo (admin, barbeiro), ativo,
  -- Bouncer roles: admin, barbeiro
  created_at, updated_at
```

---

## 5. Serviços (Camada de Aplicação)

### 5.1 LLM Service

```php
// app/Services/LLMService.php
class LLMService
{
    public function interpretar(string $mensagem, array $contexto): array
    {
        // Chama OpenAI::chat()->create()
        // Retorna: intenção, entidades extraídas, resposta
    }

    public function gerarResposta(array $intencao, mixed $dados): string
    {
        // Gera resposta natural baseada na ação executada
    }
}
```

### 5.2 WhatsApp Service (Saloon)

```php
// app/Services/WhatsAppService.php
class WhatsAppService
{
    public function enviarTexto(string $numero, string $texto): void
    {
        // Saloon → Evolution API POST /message/sendText/{instance}
    }

    public function enviarMidia(string $numero, string $url, string $tipo): void
    {
        // Envio de imagem, áudio, documento
    }
}
```

### 5.3 Agendamento Service

```php
// app/Services/AgendamentoService.php
class AgendamentoService
{
    public function verificarDisponibilidade(
        int $barbeariaId, string $data, ?int $barbeiroId
    ): Collection;

    public function agendar(
        array $dados
    ): Agendamento;

    public function cancelar(
        int $agendamentoId, string $motivo
    ): void;

    public function confirmar(
        int $agendamentoId
    ): void;
}
```

---

## 6. Webhook Controller

```php
// app/Http/Controllers/Api/WebhookController.php
Route::post('/api/webhook/evolution', [WebhookController::class, 'handle']);

class WebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        // 1. Validar payload da Evolution API
        // 2. Identificar instância → barbearia
        // 3. Verificar se é mensagem de texto
        // 4. Identificar remetente (cliente ou admin)
        // 5. Dispatch job ProcessarMensagem
        // 6. Return 200 (Evolution API espera resposta rápida)
    }
}
```

---

## 7. Admin via WhatsApp (Comandos #)

O admin pode gerenciar a barbearia diretamente pelo WhatsApp usando comandos prefixados com `#`.

### Comandos Planejados

| Comando | Descrição | Exemplo |
|---------|-----------|---------|
| `#agenda` | Agendamentos do dia | `#agenda` |
| `#agenda [data]` | Agendamentos de uma data | `#agenda 05/08` |
| `#relatorio` | Resumo do dia | `#relatorio` |
| `#relatorio [periodo]` | Resumo do período | `#relatorio semana` |
| `#add-barbeiro [nome]` | Cadastrar barbeiro | `#add-barbeiro João Silva` |
| `#add-servico [nome] R$ [preco]` | Cadastrar serviço | `#add-servico Corte R$ 35` |
| `#cancelar [horario]` | Cancelar agendamento | `#cancelar 14h` |
| `#cliente [telefone]` | Buscar histórico do cliente | `#cliente 5592992924733` |
| `#ajuda` | Listar comandos | `#ajuda` |

### Segurança

- Apenas números cadastrados como `admin` no Bouncer podem usar comandos `#`
- Clientes comuns que mandam `#` recebem "Comando não reconhecido"
- O LLM detecta o prefixo `#` e roteia para o handler de comandos (não para o fluxo de agendamento)

---

## 8. Filament Admin (Painel Web)

### Resources

| Resource | Funcionalidades |
|----------|----------------|
| BarbeiroResource | CRUD, foto, especialidades, comissão, ativo/inativo |
| ServicoResource | CRUD, preço, duração, categoria, ativo/inativo |
| ProdutoResource | CRUD, estoque, preço, categoria |
| ClienteResource | CRUD, histórico de agendamentos, total de visitas |
| AgendamentoResource | CRUD, filtros por data/status/barbeiro, bulk actions |
| VendaResource | CRUD, itens da venda, forma de pagamento |
| UserResource | Gerenciamento de usuários do sistema |

### Dashboard

- Widgets: agendamentos hoje, faturamento do dia, clientes novos
- Charts: faturamento semanal/mensal, serviços mais procurados
- Filtros por período e barbeiro

---

## 9. Jobs e Filas (Horizon)

| Job | Gatilho | Descrição |
|-----|---------|-----------|
| `ProcessarMensagemLLM` | Webhook | Chama LLM, executa ação, envia resposta |
| `EnviarMensagemWhatsApp` | Diversos | Envia mensagem via Evolution API (rate limited) |
| `LembreteAgendamento` | Agendado (cron) | Envia lembrete 24h e 1h antes |
| `ConfirmarPresenca` | Resposta do cliente | Processa confirmação/cancelamento via zap |

### Rate Limiting

```php
// Máximo de 10 mensagens por minuto por número
Redis::throttle("whatsapp:{$numero}")
    ->allow(10)
    ->every(60)
    ->then(fn() => dispatch(new EnviarMensagem($numero, $texto)));
```

---

## 10. Segurança e RBAC (Bouncer)

### Roles

| Role | Acesso |
|------|--------|
| `admin` | Filament completo + comandos # no WhatsApp |
| `barbeiro` | Filament restrito (ver própria agenda) + comandos # limitados |

### Abilities

```php
// Admin
$admin->allow('view-dashboard');
$admin->allow('manage', Barbeiro::class);
$admin->allow('manage', Servico::class);
$admin->allow('manage', Agendamento::class);
$admin->allow('manage', Cliente::class);
$admin->allow('manage', Produto::class);
$admin->allow('manage', Venda::class);
$admin->allow('whatsapp-commands');

// Barbeiro
$barbeiro->allow('view-own-agenda');
$barbeiro->allow('update-own-agenda');
$barbeiro->allow('whatsapp-commands-basic');
```

---

## 11. Próximos Passos (Ordem de Implementação)

### Fase 1 — Fundação
- [ ] Models + Migrations (Barbearia, Barbeiro, Servico, Produto, Cliente, Agendamento)
- [ ] Bouncer configurado (roles admin/barbeiro)
- [ ] Filament Resources básicos (CRUD)
- [ ] Seeder com dados iniciais

### Fase 2 — WhatsApp + LLM
- [ ] Webhook Controller (POST /api/webhook/evolution)
- [ ] Saloon Connector para Evolution API
- [ ] LLM Service (openai-php/laravel → Ollama Cloud)
- [ ] Job ProcessarMensagemLLM
- [ ] Fluxo de agendamento via WhatsApp (cliente)

### Fase 3 — Admin Mobile (WhatsApp)
- [ ] Sistema de comandos # (admin via zap)
- [ ] Handlers para cada comando
- [ ] Verificação de role no webhook

### Fase 4 — Automação
- [ ] Job LembreteAgendamento (24h / 1h)
- [ ] Confirmação via WhatsApp
- [ ] Cancelamento automático

### Fase 5 — Maturidade
- [ ] Testes (Pest)
- [ ] Relatórios no Filament
- [ ] Multi-barbearia (se necessário)
- [ ] Deploy
