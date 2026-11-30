# Plano de Arquitetura — MVP Barbearia SaaS

> Gerado em 2026-11-17. Convenção de planejamento (`tasks/plan.md` + `tasks/todo.md`) definida em `.agents/skills/planning-and-task-breakdown`.
> Caminhos de código abaixo são relativos a `barbearia-saas/`.

## Overview

SaaS multi-tenant de agendamento para barbearias: o dono cadastra serviços, barbeiros e horários; o cliente final agenda pela web sem login, identificando-se pelo telefone (que é a chave natural para o WhatsApp). O **entregável do MVP** é composto por: motor de agendamento, **API REST v1** (consumida por um frontend dedicado), painel Filament para o dono, pipeline de lembretes rodando em fila com envio "log" (pronta para plugar Evolution API assim que existir número), CI e deploy documentado.

O WhatsApp conversacional (bot LLM sobre `conversas`/`mensagens`) fica **fora do MVP** — o schema já existe e permanece intacto; é a fatia pós-MVP.

## Estado atual do repo

**Pronto:**
- Schema completo com índices de agenda: `barbearias` (tenant raiz: slug, horário, `dias_funcionamento`, `intervalo_agendamento`, `evolution_*`), `users` (tenant + ativo), `barbeiros` + `barbeiro_horarios` (único barbeiro+dia), `servicos`, `clientes` (telefone único por barbearia), `agendamentos` (barbeiro_id null = qualquer barbeiro; status/origem) + agendamento_servicos (pivot com `preco_cobrado`), `conversas`, `mensagens`, `lembretes` (24h/1h/confirmação/cancelamento + `erro_msg`).
- Enums semânticos em `app/Enums/*` (valores string do banco: `pendente`, `whatsapp`, `mon`…`sun`).
- Factories e seeders de todas as entidades.
- Filament montado em `/admin` (login ativo) — sem Resources ainda.
- `laravel/horizon`, `laravel/telescope`, `laravel/pulse`, `saloonphp/saloon`, `silber/bouncer` (admin/barbeiro), `spatie/laravel-activitylog`, `openai-php/laravel`.
- Pest + Larastan + Pint; SQLite no dev; Sail disponível.

**Faltando:** toda a camada de API (rotas, controllers, Sanctum, CORS, OpenAPI), o motor de disponibilidade, as telas do Filament, jobs/comandos de lembrete, CI e deploy.

## Arquitetura alvo

```
┌──────────────────────┐        ┌───────────────────────────────────────────┐
│ Frontend web público │──HTTP──▶│ API REST v1 (Laravel 12)                  │
│ (agendamento)        │        │  /api/v1/{slug}/...  (público + ratelimit)│
└──────────────────────┘        │  /api/v1/auth, /api/v1/appointments       │
                                │  (dono/barbeiro, Bearer Sanctum — opcional)│
                                └───────────────┬───────────────────────────┘
                                                │ domínio
                          ┌─────────────────────┼──────────────────────────────┐
                          ▼                     ▼                              ▼
              ┌───────────────────────┐ ┌──────────────────┐        ┌───────────────────────┐
              │ Filament /admin       │ │ Scheduling engine│        │ Horizon (Redis)       │
              │ (dono/barbeiro, CRUD  │ │ (disponibilidade │        │ EnviarLembreteJob →   │
              │  + agenda + status)   │ │  pura, unit-test)│        │ Contracts\WhatsAppSender │
              └───────────────────────┘ └──────────────────┘        │   ├ LogDriver   (MVP)  │
                                                                    │   └ EvolutionDriver    │
                                                                    │      (Saloon, sem num.)│
                                                                    └───────────┬───────────┘
                                                                                │ (depois)
                                                                POST /api/v1/webhooks/evolution
                                                                (apikey por instância → job)
```

## Decisões de arquitetura

- **D1 — API versionada em `/api/v1`, sem estado.** Área pública de agendamento sem login; área do dono (se necessária) com Bearer token do Sanctum. Alternativas descartadas: cookie/SPA do Sanctum (exige mesma top-level domain) e JWT de terceiro (sem ganho para MVP).
- **D2 — Tenant resolvido pelo slug no path** das rotas públicas: `/api/v1/{slug}/...`. Subdomínio por barbearia é melhoria futura aditiva (muda resolução, não o contrato).
- **D3 — Disponibilidade como domínio puro.** `AvailabilityEngine` recebe entradas planas (dias de funcionamento, janela, intervalo de slot, horários do barbeiro, intervalos ocupados, duração dos serviços) e calcula slots; a Action busca os dados do banco e chama a engine. Regras: interseção barbearia (dias ∩ abertura/fechamento) ∩ barbeiro_horarios do dia, passo `intervalo_agendamento`, excluindo agendamentos ativos com sobreposição e slots já iniciados. `horario_fim` = início + Σ `duracao_minutos` dos serviços. `barbeiroId` null = qualquer barbeiro (primeiro livre).
- **D4 — Criação transacional anti-overbooking.** `CriarAgendamentoAction` valida disponibilidade **dentro de transação** com `lockForUpdate` sobre os agendamentos do dia/barbeiro e revalida colisão. Cliente é find-or-create por telefone (normalização E.164 na entrada).
- **D5 — Contrato uniforme (skill api-and-interface-design):** plural nouns, JSON **camelCase** na resposta (Resources fazem snake→camel), query params camelCase, valores de enum **idênticos aos gravados no banco** (sem camada de mapeamento), dinheiro como string decimal (`"preco": "35.00"`), erros sempre `{ "error": { "code", "message", "details? } }` com o mapa de status 400/401/403/404/409/422/429/500. OpenAPI gerado por **dedoc/scramble** a partir de FormRequests + Resources → documentação sempre sincronizada em `/docs/api`.
- **D6 — Envio de WhatsApp atrás de contrato.** `App\Contracts\WhatsAppSender::send(...)`; drivers `LogSender` (MVP: grava tentativa em `lembretes`/log com status/erro) e `EvolutionSender` (connector Saloon testado com MockClient + fixtures dos payloads da doc). Seleção por env (`WHATSAPP_SENDER=log|evolution`). Webhook da Evolution valida `apikey` contra a `evolution_instance_key` (encrypted) da barbearia e enfileira o job.
- **D7 — Organização de código (Laravel idiomático, sem over-engineering):**

  ```
  app/
    Scheduling/           # engine pura + DTOs (Slot, AvailabilityQuery)
    Actions/Agendamento/  # ConsultarDisponibilidadeAction, CriarAgendamentoAction
    Contracts/            # WhatsAppSender
    Services/WhatsApp/    # LogSender, EvolutionSender (+ app/Evolution/ Saloon)
    Jobs/                 # EnviarLembreteJob, ProcessarWebhookEvolutionJob
    Http/Controllers/Api/V1/{Public,Dashboard}/
    Http/Requests/Api/V1/
    Http/Resources/Api/V1/
  ```

  Naming: entidades de código em PT (Agendamento, Conversa — como já está), recursos REST em EN (`appointments`, `services`, `barbers`).
- **D8 — Filament opera o banco direto** (ferramenta interna, livre para mudar); a API pública é o único contrato estável para terceiros/frontend.
- **D9 — Dados e tempo.** Horários em hora local da barbearia (default `America/Sao_Paulo`; BR sem DST), colunas date/time puras. Dev SQLite; CI e produção em MySQL/Postgres — a suíte Pest roda no banco de produção no CI (SQLite não implementa `forUpdate`, então o teste de concorrência precisa do MySQL).
- **D10 — Idempotência no POST de agendamento** via header `Idempotency-Key` (cache 24h: chave → resposta já produzida). Protege contra duplo clique/retry do frontend na hora de reservar.

## Contrato da API v1

### Convenções
- Endpoint: plural nouns, sem verbos; sub-recursos por composição.
- Datas `YYYY-MM-DD`; horários `HH:mm`; enums = valores do banco (`pendente`, `confirmado`, `em_andamento`, `concluido`, `cancelado`, `no_show`; origem: `whatsapp|admin|sistema`).
- Paginação nas listas (lembrete do skill: "você vai precisar no momento em que tiver 100+ itens"): `?page&pageSize` → envelope `data` + `pagination`.
- Rate limit: leitura pública 60/min por IP; `POST appointments` 10/min por IP.
- CORS: `paths: ['api/*']`, origens por env (`CORS_ALLOWED_ORIGINS`).

### Rotas públicas (sem auth)
| Método | Rota | Retorno |
|---|---|---|
| GET | `/api/v1/{slug}/site` | Perfil público: nome, endereço, dias/horário de funcionamento, intervalo |
| GET | `/api/v1/{slug}/services` | Serviços ativos: `id, nome, descricao?, preco, duracaoMinutos, categoria?` |
| GET | `/api/v1/{slug}/barbers` | Barbeiros ativos: `id, nome, fotoUrl?, especialidades[]` |
| GET | `/api/v1/{slug}/availability?date=2026-11-20&serviceIds[]=1&barberId?=2` | Slots livres: `[{ date, startTime, endTime, barberId }]` (respeita data/hora atual — sem slots no passado) |
| POST | `/api/v1/{slug}/appointments` | Cria agendamento → 201. Body: `{ nome, telefone, serviceIds[], barberId?, date, startTime, observacoes? }` + `Idempotency-Key` opcional |
| GET | `/api/v1/{slug}/appointments?phone=…` | Agendamentos ativos do cliente (por telefone), limite 50 |
| POST | `/api/v1/{slug}/appointments/{id}/cancel` | Cancela. Body: `{ phone }` (deve bater com o do cliente) |

### Rotas autenticadas (dono/barbeiro) — **opcional no MVP**
Só entram se o frontend incluir painel próprio do dono (o Filament já cobre gestão). Contrato mínimo, se acoplado:
| Método | Rota | Descrição |
|---|---|---|
| POST | `/api/v1/auth/token` | `{ email, password }` → token Sanctum (com `barbeariaId` implícito) |
| GET | `/api/v1/appointments?date=…` | Agenda do dia da barbearia do usuário autenticado |
| PATCH | `/api/v1/appointments/{id}` | Transição de status permitida (`em_andamento`/`concluido`/`no_show`/`cancelado` + motivo) |

### Webhook (server-to-server)
- `POST /api/v1/webhooks/evolution/{instanceId}` — header `apikey` deve bater com a `evolution_instance_key` descriptografada da barbearia correspondente; aceita o payload e **enfileira** `ProcessarWebhookEvolutionJob` (idempotência por `remoteJid`/`waMessageId`), responde 200 rápido.

### Formato de erro (único em toda a API)
```json
{ "error": { "code": "SLOT_UNAVAILABLE", "message": "Horário não está mais disponível", "details": { ... } } }
```
Códigos planejados: `VALIDATION_ERROR`, `NOT_FOUND`, `TENANT_NOT_FOUND`, `TENANT_INACTIVE`, `SLOT_UNAVAILABLE`, `PHONE_MISMATCH`, `RATE_LIMITED`, `UNAUTHENTICATED`, `FORBIDDEN`, `IDEMPOTENT_REPLAY` (replay devolve a resposta original com 201 + hint no corpo).

## Critérios de aceite do MVP (o "entregável")

1. Barbearia demo cria barbeiros/serviços/horários e vê a agenda do dia no `/admin`.
2. Cliente final, sem login, agendando pela web: escolhe serviço → barbeiro → slot (da engine) → confirma com nome/telefone → recebe confirmação na tela.
3. Consulta e cancelamento do agendamento pelo telefone, via API.
4. Lembretes 24h/1h gerados automaticamente e "enviados" pelo driver log (status/`erro_msg` corretos na tabela), rodando em Horizon.
5. `POST /api/v1/webhooks/evolution/...` aceita fixture documentada (não precisa de número).
6. CI verde (Pint, Larastan, Pest no MySQL) + frontend build; deploy backend documentado (Horizon + scheduler).

## Fora do escopo do MVP
Bot LLM conversacional, pagamentos/caixa, subdomínios, multi-filial, e-mail/SMS, relatórios avançados, PWA/mobile próprio.

## Grafo de dependências (ordem de implementação)

```
Schema (pronto)
   ├── Scheduling engine ── API pública ── Frontend consumindo /api/v1
   ├── Contrato WhatsAppSender ── Jobs de lembrete ── Evolution connector/webhook
   └── Filament (independente da API)
```

## Task List

### Fase 0 — Fundações da API

**Task 0.1 — Infra de API (Sanctum, Scramble, rotas, exceções, CORS)**
Descrição: `php artisan install:api` (Sanctum + `routes/api.php`), prefixo `/api/v1`, `dedoc/scramble` no require-dev, `config/cors.php` publicado, handler de exceções JSON com o shape único de D5, `RateLimiter::for('public-api')`.
- Aceite: `/api/*` responde JSON em qualquer falha (404/405/422/500) no formato de D5; `/docs/api` acessível em local; CORS presente nos headers.
- Verificação: `php artisan test` + `curl` nos erros; `vendor/bin/pint`.
- Dependências: nenhuma. Tamanho: M.

**Task 0.2 — Base de testes de API**
Descrição: helpers do Pest (`actingAsApi`, `withTenant`), datasets de erro, teste de contrato do shape de erro.
- Aceite: suíte verde com helper pronto; erro contratual testado.
- Dependências: 0.1. Tamanho: S.

**Checkpoint 0:** endpoints de erro/respondem JSON; `/docs/api` no ar; Pint/Larastan limpos.

### Fase 1 — Motor de agendamento

**Task 1.1 — `AvailabilityEngine` (domínio puro)**
Descrição: `barbearia-saas/app/Scheduling/AvailabilityEngine.php` + DTOs (`Slot`, `AvailabilityQuery`, `BusyInterval`). Entradas planas, saída de slots; ignora Eloquent.
- Aceite: casos cobertos — dia não funcionante, fora da janela, horário do barbeiro, colisão existente (overlap parcial), barbeiro null (qualquer livre), serviço longo atravessando intervalo de almoço, slots no passado cortados, passo do `intervalo_agendamento`.
- Verificação: `php artisan test --filter=AvailabilityEngine` (unit, sem DB).
- Dependências: nenhuma. Tamanho: L.

**Task 1.2 — `ConsultarDisponibilidadeAction` + `CriarAgendamentoAction`**
Descrição: buscas no banco (barbeiro_horarios, agendamentos) para alimentar a engine; criação transacional com `lockForUpdate` + revalidação de colisão, find-or-create de cliente por telefone (E.164), pivot com `preco_cobrado`, `horario_fim`, `origem`, evento `AgendamentoCriado`.
- Aceite: criação feliz; colisão → exceção de domínio (sem gravar); cliente reaproveitado por telefone; `totalServicos()` consistente.
- Verificação: testes de feature com DB (SQLite local, MySQL no CI).
- Dependências: 1.1. Tamanho: M.

**Task 1.3 — Idempotência do POST**
Descrição: middleware/serviço de `Idempotency-Key` (cache 24h, resposta original em replay).
- Aceite: dupla submissão com mesma chave → mesma resposta, um único registro.
- Dependências: 1.2. Tamanho: S.

**Checkpoint 1:** engine e criação cobertos por testes; sobreposição/rollback verificados.

### Fase 2 — API pública

**Task 2.1 — Tenant resolver + registro de rotas**
Descrição: `app/Http/Middleware/ResolveTenant.php` (slug → `Barbearia::ativa()`; `ativa=false` → `TENANT_INACTIVE`), rotas públicas agrupadas com rate limit.
- Aceite: slug inexistente → 404 `TENANT_NOT_FOUND`; inativa → 409/422 `TENANT_INACTIVE` (definir 422 por consistência com "regra válida, estado inválido").
- Dependências: 0.1. Tamanho: S.

**Task 2.2 — Recursos de leitura (`site`, `services`, `barbers`)**
Descrição: Controllers + Resources com campos públicos apenas (sem comissão, sem instance key).
- Aceite: shapes de D5/contrato; `barbers` lista apenas ativos.
- Dependências: 2.1. Tamanho: S.

**Task 2.3 — `GET availability`**
Descrição: valida `date` (não pode ser passado), `serviceIds` (pertencem à barbearia e ativos) e alimenta 1.2.
- Aceite: slots batem com seed demo; `barberId` inválido → 422.
- Dependências: 2.2, 1.2. Tamanho: S.

**Task 2.4 — `POST /{slug}/appointments`**
Descrição: FormRequest (nome/telefone/serviços/horário), chama 1.2+1.3, rate limit 10/min, 201 com payload completo do agendamento.
- Aceite: agendamento criado; slot vencido pela corrida → `SLOT_UNAVAILABLE` sem gravar; idempotência ativa.
- Dependências: 2.3, 1.3. Tamanho: M.

**Task 2.5 — Consulta e cancelamento por telefone**
Descrição: `GET appointments?phone` (ativos, limite 50) e `POST .../cancel` validando `phone` (dono do agendamento), respeitando status (cancelável se `pendente|confirmado`).
- Aceite: telefone de outro cliente → `PHONE_MISMATCH`/404; cancelamento dispara evento (base futura do lembrete de cancelamento).
- Dependências: 2.4. Tamanho: M.

**Checkpoint 2:** fluxo e2e via HTTP (disponibilidade → criar → consultar → cancelar) verde na suíte.

### Fase 3 — Painel Filament (dono)

**Task 3.1 — CRUD Serviço / Barbeiro (+ horários) / Cliente**
Descrição: Resources em `app/Filament/Resources`; escopo automático por `barbearia_id` do usuário logado (tenancy via `BelongsToBarbearia`).
- Aceite: dono não vê dados de outra barbearia; repeater de horários do barbeiro persiste `barbeiro_horarios`.
- Dependências: nenhuma (paralela à Fase 2). Tamanho: L.

**Task 3.2 — Agenda do dia + transições de status**
Descrição: Resource de agendamentos com filtro por data, actions `Em andamento/Concluído/No show/Cancelar` (motivo), `registrarVisita()` ao concluir.
- Aceite: transições inválidas bloqueadas; visita incrementa `total_visitas`.
- Dependências: 3.1. Tamanho: M.

**Task 3.3 — Login com tenancy + roles + seed demo**
Descrição: Bouncer (roles `admin`/`barbeiro`) no seeder, `users.barbearia_id` no fluxo de login, DatabaseSeeder de barbearia demo completa.
- Aceite: login do seed já cai no painel da barbearia correta.
- Dependências: 3.1. Tamanho: S.

**Checkpoint 3:** dono opera tudo pelo `/admin` sem tocar no banco.

### Fase 4 — Lembretes (WhatsApp-ready, sem número)

**Task 4.1 — Pipeline de geração de lembretes**
Descrição: comando agendado (`bootstrap/app.php` `withSchedule`): gera `Lembrete::{24h,1h}` para agendamentos ativos no horário-alvo (idempotente: único por agendamento+tipo) e enfileira `EnviarLembreteJob`.
- Aceite: rodar duas vezes não duplica; agendamento cancelado não gera novo lembrete.
- Dependências: nenhuma (para com Fase 2). Tamanho: M.

**Task 4.2 — Contrato `WhatsAppSender` + driver log**
Descrição: interface em `app/Contracts`, `LogSender` (grava `status=enviado` + conteúdo no log; e um modo forçado de erro para validar `erro_msg`/retry).
- Aceite: job processado no Horizon altera `Lembrete` corretamente nos dois caminhos.
- Dependências: 4.1. Tamanho: S.

**Task 4.3 — `EvolutionSender` (Saloon) + webhook com fixtures**
Descrição: connector Saloon (`sendText`, `connectionStatus`, `setWebhook`) com fixtures da doc da Evolution; tests via MockClient (sem necessidade de número); rota do webhook (D6) enfileirando `ProcessarWebhookEvolutionJob` — processamento mínimo ( registrar mensagem recebida; bot fica pós-MVP).
- Aceite: fixture `messages.upsert` simulada via HTTP é aceita, dedupe por ID e gravada em `mensagens`.
- Dependências: 4.2. Tamanho: M.

**Checkpoint 4:** lembretes gerados/"enviados" no log com Horizon; webhook aceita payload simulado; trocar `WHATSAPP_SENDER=evolution` + env não quebra nada (número ainda bloqueado para uso real).

### Fase 5 — Frontend (consome a API; pode ser repo/sessão separado)

**Task 5.1 — Setup + client tipado**
Recomendação: Next.js (SSR/SEO da página pública) ou React+Vite+TanStack Query; client gerado do OpenAPI do Scramble (`openapi-typescript`/`orval`). Env: `VITE_API_URL`/`NEXT_PUBLIC_API_URL`.
- Aceite: tipos gerados batem com `/docs/api`; chamada de exemplo (site) funcionando com CORS.
- Dependências: Fase 2. Tamanho: M.

**Task 5.2 — Fluxo de agendamento (4 passos)**
Serviço → barbeiro → data/slot (chama `availability` por dia) → dados (nome+telefone) → confirmação (201). Estados de carga, erro `SLOT_UNAVAILABLE` → refresh dos slots.
- Aceite: agendamento real criado na API do backend.
- Dependências: 5.1. Tamanho: L.

**Task 5.3 — "Meus agendamentos" + cancelamento**
Consulta por telefone (`GET appointments?phone`) e cancelar (POST cancel).
- Dependências: 5.1. Tamanho: M.

**Task 5.4 — Deploy do frontend (Vercel/Netlify) + domínio**
- Dependências: 5.2, 5.3. Tamanho: S.

### Fase 6 — Entrega

**Task 6.1 — CI (GitHub Actions)**
Pint (`--test`), Larastan (nível a definir — proposta: 6), Pest **no MySQL** (service), build do frontend no CI.
- Dependências: Fases 1–3. Tamanho: M.

**Task 6.2 — Deploy backend**
VPS/Forge: PHP 8.4 + MySQL + Redis, Horizon (supervisor), `schedule:run` (cron), worker de fila, `.env` de produção documentado, backup do banco.
- Dependências: 6.1. Tamanho: M.

**Task 6.3 — Demo + walkthrough**
Barbearia demo seedada, doc de execução (`README`) com os comandos de `composer dev`, `queue:listen`/Horizon e o passo a passo de aceitação do critério listado em "Critérios".
- Dependências: 6.2. Tamanho: S.

## Riscos e mitigações

| Risco | Impacto | Mitigação |
|---|---|---|
| Overbooking em corrida de clientes | Alto | Transação + `lockForUpdate` + revalidação (Task 1.2); teste de concorrência no MySQL no CI |
| Dev SQLite ≠ produção MySQL | Médio | CI roda a suíte no MySQL; evitar recursos exclusivos do SQLite |
| Erro de horário/fuso na disponibilidade | Médio | Engine pura testada isoladamente; hora local fixa da barbearia |
| Frontend depende de CORS/auth mal configurado | Médio | Task 0.1 testada (headers + rate limit) antes da Fase 5 |
| Evolution API sem número cadastrado | Médio | Driver log + connector com MockClient/fixtures (D6); plugar número não altera o contrato |
| Escopo crescer (bot LLM, pagamentos) | Alto | "Fora do escopo" explícito; schema preservado para pós-MVP |
| Contrato quebrando o frontend depois | Médio | D5 (aditivo, versionado, OpenAPI sincronizado) + teste de contrato dos shapes |

## Perguntas abertas (decidir antes da fase correspondente)

1. **Frontend:** mesmo repo (`barbearia-saas/frontend/`) ou repo separado? Quem implementa — outra sessão minha, ou equipe/pessoa externa? (Impacto: Fase 5)
2. **Painel do dono via API** precisa existir no MVP (SPA própria), ou o Filament cobre? (Impacto: rotas autenticadas — hoje marcadas como opcionais)
3. **Banco de produção:** MySQL ou Postgres? **Onde** (Forge, VPS próprio, Plesk)? (Impacto: Fase 6)
4. **Regra do `barberId` null** ("qualquer barbeiro"): primeiro barbeiro livre — ou o menos ocupado do dia? (Impacto: Task 1.1)
5. **Cancelamento pelo cliente:** limite de antecedência (ex.: 2h antes)? Nenhuma restrição por padrão no MVP. (Impacto: Task 2.5)
6. **Horizonte do lembrete 24h:** gerar na criação ou nas primeiras horas do dia? (Impacto: Task 4.1 — padrão: gerar na criação do agendamento, despachar no horário alvo)
