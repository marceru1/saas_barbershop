# Barbearia SaaS — Ideia Refinada

## Problema

> **"Como podemos permitir que donos de barbearias pequenas (2-5 barbeiros) automatizem agendamentos e gestão operacional, usando o WhatsApp como interface principal, sem que o cliente precise instalar nada ou aprender algo novo?"**

A dor central: **donos respondem manualmente dezenas de zaps por dia pra agendar clientes**. É tempo perdido, gera erros, e não escala.

---

## Direção Recomendada — Bot Híbrido (LLM + Fallback de Menu)

### O que é

Um SaaS B2B voltado para **barbearias pequenas (2-5 barbeiros)** que automatiza o atendimento via WhatsApp com um bot inteligente.

**Fluxo principal:**

1. Cliente manda zap em linguagem natural: *"quero cortar sábado de manhã com o João"*
2. LLM interpreta intenção, serviço, data e barbeiro
3. Sistema verifica disponibilidade e confirma (ou oferece alternativas)
4. Se o LLM não conseguir interpretar em 2 tentativas → cai para **menu estruturado** (nunca trava)
5. Agendamento salvo → lembrete automático 24h e 1h antes
6. Dono gerencia tudo no **painel web (Filament)** ou via **comandos # no WhatsApp**

### Por que híbrido (e não LLM puro)

LLM puro tem risco real: latência, falhas de interpretação, edge cases de linguagem. O fallback para menu garante que **100% dos agendamentos terminam**, mesmo em casos degradados. É o que bots maduros fazem (Nubank, iFood).

### Por que WhatsApp (e não app)

Zero friction para o cliente — ele já usa WhatsApp. Concorrentes como Trinks e Booksy exigem instalação de app. **Esse é o diferencial real.**

---

## Stack Confirmada


| Camada           | Tecnologia                           | Justificativa                                         |
| ---------------- | ------------------------------------ | ----------------------------------------------------- |
| Backend          | Laravel 12 / PHP 8.5                 | Conhecimento de time, ecossistema maduro              |
| WhatsApp Gateway | Evolution API v2.3.7 (Docker)        | Solução consolidada para WhatsApp Business unofficial |
| LLM              | Ollama Cloud (API compatível OpenAI) | Custo controlado, sem vendor lock-in de OpenAI        |
| Admin Panel      | Filament 5                           | TALL stack, CRUD rápido, rico de recursos             |
| DB               | PostgreSQL 17                        |                                                       |
| Cache/Queue      | Redis + Horizon                      |                                                       |
| HTTP Client      | Saloon                               | Integração tipada com Evolution API                   |


---

## Premissas a Validar (antes de escalar)

- [ ] **Clientes usam WhatsApp bot** — testar com 1 barbearia real antes de lançar para mais
- [ ] **R$ 99/mês é viável** — conversar com 3-5 donos antes de definir preço final
- [ ] **LLM entende linguagem brasileira de barbearia** — rodar 50 frases reais antes de ir pra produção
- [ ] **Dono adota o painel Filament** — demo antes de construir todos os recursos
- [ ] **Evolution API aguenta produção** — testar com volume real em staging

---

## MVP Scope

### ✅ Dentro do MVP

- Bot WhatsApp: linguagem natural com fallback para menu
- Agendamento simples: serviço, data, horário, barbeiro (quando especificado)
- Lembretes automáticos: 24h e 1h antes (com confirmação)
- Painel Filament: barbeiros, serviços, agendamentos, clientes
- Comandos # básicos para o admin (`#agenda`, `#relatorio`, `#cancelar`)
- RBAC básico: admin, barbeiro e cliente
- Multi-barbearia no modelo de dados (preparado, mas não exposto no MVP)

### ❌ Não fazendo no MVP (e por quê)


| Feature                            | Motivo                                                 |
| ---------------------------------- | ------------------------------------------------------ |
| Venda de produtos no bot           | Complexidade adicional, não resolve a dor principal    |
| Pagamento online integrado         | Integração com gateway = escopo gigante, valida depois |
| App mobile nativo                  | Filament responsivo resolve por agora                  |
| Relatórios avançados               | Dashboard básico é suficiente para validação           |
| Multi-tenant UI completa           | Modelo de dados preparado, UI pode esperar             |
| Persona customizável do bot        | Nice-to-have, não painkiller                           |
| Comandos # avançados para barbeiro | Admin resolve o essencial por ora                      |


---

## Ordem de Implementação (4 Semanas)

### Fase 1 — Fundação (Semana 1-2)

- [ ] Models + Migrations
- [ ] Bouncer (roles: admin, barbeiro)
- [ ] Filament Resources: barbeiros, serviços, clientes, agendamentos
- [ ] Seeder com dados iniciais

### Fase 2 — Bot + LLM (Semana 2-3)

- [ ] Webhook Controller (POST /api/webhook/evolution)
- [ ] Saloon Connector → Evolution API
- [ ] LLM Service (tentativa de linguagem natural)
- [ ] Menu fallback (se LLM falhar em 2 tentativas)
- [ ] Job ProcessarMensagemLLM
- [ ] Fluxo completo: receber → interpretar → verificar disponibilidade → confirmar → salvar

### Fase 3 — Automação (Semana 3-4)

- [ ] Job LembreteAgendamento (24h / 1h)
- [ ] Confirmação/cancelamento via WhatsApp

### Fase 4 — Admin Mobile (Semana 4)

- [ ] Comandos # para admin: `#agenda`, `#relatorio`, `#cancelar`
- [ ] Verificação de role no webhook

### Fase 5 — Qualidade (Depois de validar com usuário real)

- [ ] Testes (Pest)
- [ ] Deploy
- [ ] Relatórios no Filament

---

## Perguntas em Aberto

- Qual modelo LLM usar no Ollama Cloud? (llama3, qwen, mistral?) → testar com frases de barbearia
- Qual o timeout aceitável para resposta do bot? (&lt; 5s é o ideal para WhatsApp)
- Como tratar conversas simultâneas do mesmo número? (ex: cliente manda 3 zaps rápidos)
- O dono quer ver o histórico de conversa no Filament?
- Como lidar com clientes que querem cancelar/remarcar por zap?

