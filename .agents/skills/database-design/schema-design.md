# Schema Design Principles

> Multi-tenant, PostgreSQL-specific patterns for Laravel migrations.

## Multi-Tenant First

Every business table MUST have `barbearia_id`:

```php
// migration
$table->foreignId('barbearia_id')
      ->constrained('barbearias')
      ->cascadeOnDelete()
      ->after('id');
```

```
Rule: if the table stores barbearia-specific data, it has barbearia_id.
Exception: system tables (users, cache, jobs, telescope, pulse) — but users
has barbearia_id for tenant binding.
```

## Normalization Decision

```
When to normalize (separate tables):
├── Data is repeated across rows (cliente telefone in every agendamento)
├── Updates would need multiple changes
├── Relationships are clear (barbeiro → horarios)
└── Query patterns benefit (lembretes separate from agendamentos)

When to denormalize (JSONB / embedded):
├── Data rarely changes (dias_funcionamento — changes maybe yearly)
├── Always fetched together (contexto LLM in conversas)
├── No need to query individual fields (especialidades do barbeiro)
└── Snapshot for historical integrity (preco_cobrado in pivot)
```

## Primary Key Selection

```
Current project uses: bigIncrements (BIGINT auto-increment)

| Type           | Use When                          |
|----------------|-----------------------------------|
| BIGINT auto    | Simple apps, single database ✅   |
| UUID           | Distributed, public IDs (APIs)    |
| ULID           | UUID + sortable by time           |
| Natural key    | Rarely (business meaning)         |

Decision: keep BIGINT auto-increment for MVP.
Switch to UUID only if exposing IDs publicly via API.
```

## Timestamp Strategy

```php
// Laravel default — always include
$table->timestamps();  // created_at, updated_at

// Soft deletes — only when audit trail matters
$table->softDeletes();  // deleted_at

// PostgreSQL: Laravel uses TIMESTAMP (without timezone) by default.
// For TZ-aware columns, use raw:
$table->timestampTz('cancelled_at')->nullable();
```

```
For every table:
├── created_at → when created
├── updated_at → last modified
└── deleted_at → soft delete (only if audit needed — not in MVP)
```

## Relationship Types

| Type | When | Implementation (Laravel) |
|------|------|--------------------------|
| **One-to-One** | Extension data | `hasOne()` / `belongsTo()` |
| **One-to-Many** | Parent-children | `hasMany()` / `belongsTo()` |
| **Many-to-Many** | Both sides have many | `belongsToMany()` + pivot |

## Foreign Key ON DELETE

```php
// Laravel migration syntax
$table->foreignId('barbearia_id')->constrained()->cascadeOnDelete();    // CASCADE
$table->foreignId('barbeiro_id')->nullable()->constrained()->nullOnDelete(); // SET NULL
$table->foreignId('user_id')->constrained()->restrictOnDelete();        // RESTRICT

// Choose based on domain:
// barbearias → CASCADE dependent data (users, barbeiros, servicos)
// barbeiros  → SET NULL in agendamentos (keep history, orphan appointment)
// servicos   → RESTRICT if referenced in agendamento_servicos (preserve history)
```

## JSONB Columns (PostgreSQL)

```php
// Migration
$table->json('dias_funcionamento')->default('[]');
$table->json('contexto')->nullable();
$table->json('especialidades')->nullable();

// Model cast
protected $casts = ['dias_funcionamento' => 'array'];

// Query with JSONB
Barbearia::whereJsonContains('dias_funcionamento', 'mon')->get();
Conversa::where('contexto->intencao', 'agendar')->get();

// Index JSONB (GIN)
// migration:
// DB::statement('CREATE INDEX idx_conversas_contexto ON conversas USING GIN (contexto)');
```

## Unique Constraints (Multi-Tenant)

```php
// Unique per barbearia, not globally
$table->unique(['barbearia_id', 'telefone']);  // clientes
$table->unique(['barbeiro_id', 'dia_semana']); // barbeiro_horarios
$table->unique(['agendamento_id', 'tipo']);    // lembretes
```

## Snapshot Pattern (Historical Integrity)

```php
// agendamento_servicos: preco_cobrado is a SNAPSHOT
$table->decimal('preco_cobrado', 8, 2);

// Why? Servico.preco can change over time.
// Agendamento records the price AT TIME OF BOOKING.
// Same pattern for: comissao_percentual snapshot, if needed.
```