# Relatório — Modelagem do banco: enums, migrations, models, factories e seeders

- **Data:** 2026-08-06
- **Escopo:** `barbearia-saas/` (Laravel 12 / PHP 8.2)
- **Base:** `docs/database-schema.md` (design de 2026-08-04) + skill `.agents/skills/database-design`
- **Status:** arquivos gerados e lint de sintaxe OK. **Não** rodou `migrate` (faltam `composer install` e `.env`).

---

## 1. O que foi feito

Implementação completa do schema em código Laravel, com **status/tipos modelados como enums PHP 8.1** (conforme o skill: *"enums modelados como PHP 8.1 enum classes (não VARCHAR)"* e *"use PHP enum + string cast"*). As colunas no banco continuam **string** — o enum vive no PHP e o cast do model converte na leitura/escrita. **Não** usamos `ENUM` nativo do Postgres (anti-pattern do skill: adicionar valor exige `ALTER TYPE` e quebra migrations).

### Enums criados — `app/Enums/` (11)

| Enum | Colunas que modela | Valores |
|---|---|---|
| `AgendamentoStatus` | `agendamentos.status` | pendente, confirmado, em_andamento, concluido, cancelado, no_show |
| `AgendamentoOrigem` | `agendamentos.origem` | whatsapp, admin, sistema |
| `ConversaStatus` | `conversas.status` | ativa, concluida, abandonada |
| `ConversaModo` | `conversas.modo` | llm, menu |
| `MensagemDirecao` | `mensagens.direcao` | entrada, saida |
| `MensagemTipo` | `mensagens.tipo` | texto, menu, imagem |
| `MensagemProcessadoPor` | `mensagens.processado_por` | llm, menu, admin, sistema |
| `LembreteTipo` | `lembretes.tipo` | 24h, 1h, confirmacao, cancelamento |
| `LembreteStatus` | `lembretes.status` | pendente, enviado, erro |
| `DiaSemana` | `barbeiro_horarios.dia_semana` + `barbearias.dias_funcionamento` | mon, tue, wed, thu, fri, sat, sun |
| `Role` | roles do Bouncer | admin, barbeiro |

Todos com `label()` em pt-BR (pronto para usar em `Select`/`Badge` do Filament). `DiaSemana` também tem `indice()` (formato PHP `date('w')`, 0=domingo) para compatibilidade.

### Migrations — `database/migrations/` (11 novas, ordem respeita FKs)

| # | Arquivo | Observações |
|---|---|---|
| 1 | `2026_08_06_000001_create_barbearias_table` | tenant raiz |
| 2 | `2026_08_06_000002_add_tenant_fields_to_users_table` | +`barbearia_id` (nullable), `telefone`, `ativo` |
| 3 | `2026_08_06_000003_create_barbeiros_table` | `user_id` opcional, `especialidades` JSON |
| 4 | `2026_08_06_000004_create_barbeiro_horarios_table` | `dia_semana` string; unique (barbeiro, dia) |
| 5 | `2026_08_06_000005_create_servicos_table` | `categoria` VARCHAR livre |
| 6 | `2026_08_06_000006_create_clientes_table` | unique (barbearia, telefone) |
| 7 | `2026_08_06_000007_create_agendamentos_table` | status/origem, 2 índices compostos |
| 8 | `2026_08_06_000008_create_agendamento_servicos_table` | pivot com `preco_cobrado` (snapshot) |
| 9 | `2026_08_06_000009_create_conversas_table` | FK p/ agendamentos |
| 10 | `2026_08_06_000010_create_mensagens_table` | `barbearia_id`; só `created_at`; índice `(conversa_id, created_at)` |
| 11 | `2026_08_06_000011_create_lembretes_table` | `barbearia_id`; unique (agendamento, tipo); índice `(barbearia_id, status, enviado_em)` |

FKs com `onDelete` explícito seguindo o skill: `cascadeOnDelete` para tenant/filhos, `nullOnDelete` para `barbeiro_id`/`user_id`/`agendamento_id` (preservar histórico).

### Models — `app/Models/` (9 novos + `User` atualizado)

- **Novos:** `Barbearia`, `Barbeiro`, `BarbeiroHorario`, `Servico`, `Cliente`, `Conversa`, `Mensagem`, `Agendamento`, `Lembrete`
- **Trait `app/Models/Traits/BelongsToBarbearia.php`** (do skill): global scope de tenant + auto-assign de `barbearia_id` via `session('barbearia_id')`. Aplicada nos models com coluna `barbearia_id` (Barbeiro, Servico, Cliente, Conversa, Agendamento). **Não** aplicada em Barbearia (é a raiz), User (auth) nem nas tabelas filhas sem coluna.
- **`User` atualizado:** `+barbearia_id, telefone, ativo` (fillable + cast boolean), relationships `barbearia()`, `barbeiro()`, scope `Ativo`, e trait **`Silber\Bouncer\Database\HasRolesAndAbilities`** (o doc citava `IsUserResource`, que não existe no Bouncer).
- Casts de enum em todos os models: `'status' => AgendamentoStatus::class` etc.
- `Mensagem`: `public const UPDATED_AT = null;` para **só** auto-preencher `created_at` (o doc usava `$timestamps = false` + `UPDATED_AT = null` juntos, o que desativaria também o `created_at`).

### Factories — `database/factories/` (4 novas)

`BarbeariaFactory`, `BarbeiroFactory`, `ClienteFactory` (pt_BR), `AgendamentoFactory` (cria cliente/barbeiro no mesmo tenant via `$attributes['barbearia_id']`).

### Seeders — `database/seeders/` (7)

`DatabaseSeeder` (orquestrador), `BarbeariaSeed`, `UserSeeder` (usa `Bouncer::assign(Role::Admin/Barbeiro->value)`), `BarbeiroSeeder` (2 barbeiros com horários via `DiaSemana`), `ServicoSeeder` (5 serviços), `ClienteSeeder` (10), `AgendamentoSeeder` (30 passados / 5 hoje / 10 futuros, reusando clientes e barbeiros já criados).

---

## 2. Por que foi feito assim (decisões de design)

1. **Enum no PHP, string no banco** — skill manda explicitamente. Ganhos: type-safety (`AgendamentoStatus::Confirmado` em vez de magic string), autocomplete, refactor seguro, casts automáticos e integração direta com Filament (`->options()`/`label()`). Custo: o banco não valida os valores (validação fica no app).
2. **`DiaSemana` unifica duas representações** — o design original tinha `dias_funcionamento` como strings `['mon',...]` e `barbeiro_horarios.dia_semana` como inteiro 0-6. Inconsistente. Um enum com `label()` + `indice()` resolve os dois lados; `barbeiro_horarios.dia_semana` virou `string(3)`.
3. **`categoria` e `especialidades` mantidos livres** — **decisão sua**: cada barbearia controla suas categorias de serviço e especialidades de barbeiro. Sem enum → sem lock-in e sem migration para adicionar valores.
4. **`Role` enum** — tipa o `Bouncer::assign()`, evita strings soltas nas roles admin/barbeiro.
5. **`users.barbearia_id` nullable** — desvio proposital do doc (que dizia NOT NULL): permite um super-admin global e é uma migração segura em tabela existente.
6. **`agendamento_servicos` com `updated_at`** — correção de inconsistência do doc: o model usa `->withTimestamps()` (exige `created_at` **e** `updated_at` no pivot), mas o schema listava só `created_at`.
7. **Ordem das migrations corrigida** — o doc listava `conversas` (7) antes de `agendamentos` (9), mas `conversas.agendamento_id` referencia agendamentos. Na ordem original a FK quebraria. Agora: agendamentos e pivot antes de conversas.

---

## 3. Impacto

**Positivo:**
- Migra o projeto de "constantes mágicas" para enums tipados desde o primeiro commit de domínio — muda o custo de refactor agora (barato) em vez de depois.
- Base de código pronta para: Filament (labels), testes (factories com estados), e o fluxo WhatsApp (conversa/mensagens/lembretes).

**Riscos / pontos de atenção (ver §5):**
- `BelongsToBarbearia` escopa via `session()` — frágil em queue/webhook (sem sessão não filtra). OK para dev/MVP, mas produção deve escopar por middleware/request.
- Bouncer ainda **não tem tabelas** no banco — precisa do `bouncer:install`.
- Colunas enum não são validadas no banco (só no PHP).

---

## 4. Arquivos criados/modificados

**Criados (38):**
- `app/Enums/` — 11 enums
- `database/migrations/2026_08_06_*` — 11 migrations
- `app/Models/` — Barbearia, Barbeiro, BarbeiroHorario, Servico, Cliente, Conversa, Mensagem, Agendamento, Lembrete (9)
- `app/Models/Traits/BelongsToBarbearia.php`
- `database/factories/` — Barbearia, Barbeiro, Cliente, Agendamento (4)
- `database/seeders/` — BarbeariaSeeder, UserSeeder, BarbeiroSeeder, ServicoSeeder, ClienteSeeder, AgendamentoSeeder (6)
- `.agents/code-reports/2026-08-06-schema-enums-migrations.md` (este relatório)

**Modificados (3):**
- `app/Models/User.php` (tenant + Bouncer)
- `database/seeders/DatabaseSeeder.php` (orquestrador)
- `docs/database-schema.md` (seção "Atualização — 2026-08-06")

**Validado:** `php -l` (sintaxe) OK nos 38 arquivos. **Não validado:** execução das migrations (sem `vendor/`/`.env`).

---

## 5. Setup necessário e pontos de review

### Para rodar (na ordem)

```bash
cd barbearia-saas
cp .env.example .env
composer install
php artisan key:generate
php artisan bouncer:install   # publica e roda as migrations do Bouncer (roles/abilities)
php artisan migrate --seed    # cria as 11 tabelas + popula dev
```

### Pontos de review (decisões em aberto / o que conferir)

1. **Tenant scope via sessão** — suficiente para o MVP? Para o webhook do WhatsApp e jobs em fila, `session('barbearia_id')` não existe. Vale escopar por request/middleware ou exigir `barbearia_id` explícito.
2. **`users.barbearia_id` nullable** — ok manter? Ou exigir NOT NULL assim que não houver super-admin global.
3. **Validação de enum no banco** — se quiser trava no banco (Postgres), dá para migrar depois para `CREATE TYPE ... AS ENUM`; hoje a validação é só no PHP.
4. **`horario_inicio`/`horario_fim` em TIME** — o cast `datetime:H:i` no model devolve um Carbon sem data; se o cálculo de `horario_fim` (soma das durações) for usado em queries SQL, melhor tratar como string `H:i` no app.
5. **Casts `dias_funcionamento`/`especialidades` como `array`** — sem validação de que os valores pertencem ao enum. Podemos adicionar um cast custom ou validação no Form do Filament.
6. **Lembrete/mensagem com `barbearia_id`** — corrigido: ambos agora têm `barbearia_id` e aplicam o trait `BelongsToBarbearia`, alinhado com a regra do skill de multi-tenant.
7. **`ServicoFactory` não foi criada** — só existe via `AgendamentoSeeder` fixo. Se precisar de muitos serviços em teste, criar.
