# MVP Barbearia SaaS — Task List

Detalhes, critérios de aceite e dependências: `tasks/plan.md`.

## Fase 0 — Fundações da API
- [ ] 0.1 `install:api` (Sanctum), Scramble, `/api/v1`, exceções JSON, CORS, rate limiter
- [ ] 0.2 Base de testes de API (helpers Pest + contrato do shape de erro)

**Checkpoint 0:** erros respondem JSON no shape único; `/docs/api` no ar; Pint/Larastan limpos.

## Fase 1 — Motor de agendamento
- [ ] 1.1 `AvailabilityEngine` pura + DTOs (colisões, janelas, qualquer-barbeiro, slots passados)
- [ ] 1.2 `ConsultarDisponibilidadeAction` + `CriarAgendamentoAction` (transação + lock, cliente por telefone, preco_cobrado, evento)
- [ ] 1.3 Idempotência do POST (`Idempotency-Key`)

**Checkpoint 1:** engine coberta por unit tests; criar/colidir/rollback verificado em feature tests.

## Fase 2 — API pública
- [ ] 2.1 `ResolveTenant` middleware + rotas públicas + rate limit
- [ ] 2.2 `GET site` / `services` / `barbers` (Resources camelCase, só campos públicos)
- [ ] 2.3 `GET availability`
- [ ] 2.4 `POST appointments` (201, idempotência, 10/min)
- [ ] 2.5 `GET appointments?phone=` + `POST .../cancel`

**Checkpoint 2:** fluxo e2e via HTTP (disponibilidade → criar → consultar → cancelar) na suíte.

## Fase 3 — Painel Filament (dono)
- [ ] 3.1 CRUD Serviços / Barbeiros (+ horários) / Clientes, escopados por barbearia
- [ ] 3.2 Agenda do dia + transições de status (+ registrarVisita ao concluir)
- [ ] 3.3 Tenancy no login + roles Bouncer + seed demo

**Checkpoint 3:** dono opera tudo pelo `/admin` sem tocar no banco.

## Fase 4 — Lembretes (WhatsApp-ready, sem número)
- [ ] 4.1 Pipeline de geração de lembretes (24h/1h, idempotente) via scheduler
- [ ] 4.2 `Contracts\WhatsAppSender` + `LogSender` (com caminho de erro p/ testar retry)
- [ ] 4.3 `EvolutionSender` (Saloon + MockClient) + rota webhook Evolution com fixtures

**Checkpoint 4:** lembretes criados e "enviados" no log via Horizon; webhook aceita payload simulado.

## Fase 5 — Frontend (pode ser repo/sessão separado)
- [ ] 5.1 Setup app + client tipado do OpenAPI (Scramble) + CORS ok
- [ ] 5.2 Fluxo de agendamento (serviço → barbeiro → slot → dados → confirmação)
- [ ] 5.3 "Meus agendamentos" + cancelamento por telefone
- [ ] 5.4 Deploy frontend (Vercel/Netlify)

## Fase 6 — Entrega
- [ ] 6.1 CI (Pint, Larastan, Pest no MySQL, build frontend)
- [ ] 6.2 Deploy backend (PHP + MySQL + Redis, Horizon supervisor, scheduler, doc .env)
- [ ] 6.3 Demo seedada + README/walkthrough dos critérios de aceite

---

**MVP pronto quando:** todos os checkpoints verdes + critérios de aceite do `plan.md` (§ Critérios) demonstráveis no walkthrough.
