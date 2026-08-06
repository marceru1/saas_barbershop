# Indexing Principles (PostgreSQL)

> When and how to create indexes in PostgreSQL for Laravel.

## When to Create Indexes

```
Index these:
├── Columns in WHERE clauses (status, data, barbeiro_id)
├── Columns in JOIN conditions (foreign keys)
├── Columns in ORDER BY (horario_inicio, created_at)
├── Foreign key columns (Laravel does NOT auto-index FKs)
└── Unique constraints (Laravel creates these automatically)

Don't over-index:
├── Write-heavy tables (slower inserts)
├── Low-cardinality columns (boolean alone — use partial instead)
├── Columns rarely queried
└── Small tables (< 1000 rows — sequential scan is faster)
```

## Laravel Migration Index Syntax

```php
// Single column
$table->index('barbeiro_id');

// Composite (order matters!)
$table->index(['barbearia_id', 'data', 'status']);  // query: WHERE barbearia_id AND data AND status

// Unique
$table->unique(['barbearia_id', 'telefone']);

// Foreign key (index it even if FK exists)
$table->foreignId('barbeiro_id')->constrained();
$table->index('barbeiro_id');  // explicit index for FK
```

## PostgreSQL Index Types

| Type | Use For | Migration |
|------|---------|-----------|
| **B-tree** | Default: equality & range | `$table->index('col')` |
| **Hash** | Equality only (faster) | `DB::statement('CREATE INDEX ... USING HASH')` |
| **GIN** | JSONB, arrays, full-text | `DB::statement('CREATE INDEX ... USING GIN (col)')` |
| **GiST** | Geometric, range types | `DB::statement('CREATE INDEX ... USING GiST')` |
| **HNSW/IVFFlat** | Vector similarity (pgvector) | `DB::statement('CREATE INDEX ... USING hnsw')` |
| **Partial** | Index subset of rows | `DB::statement('CREATE INDEX ... WHERE ativa = true')` |

## Composite Index Principles

```
Order matters for composite indexes:
├── Equality columns first (barbearia_id = ?)
├── Range columns last (data >= ?)
├── Most selective first (when no equality)
└── Match query pattern exactly
```

```php
// Query: Agendamento::where('barbearia_id', $id)
//                ->where('data', $date)
//                ->whereIn('status', ['pendente', 'confirmado'])
//                ->orderBy('horario_inicio')

// Index:
$table->index(['barbearia_id', 'data', 'status']);
// Note: horario_inicio is covered by the same index for ORDER BY
```

## Partial Indexes (PostgreSQL superpower)

```php
// Only index active records — saves space and is faster
DB::statement('CREATE INDEX idx_agendamentos_ativos
    ON agendamentos (barbearia_id, data, horario_inicio)
    WHERE status IN (\'pendente\', \'confirmado\', \'em_andamento\')');

// Only index active barbeiros
DB::statement('CREATE INDEX idx_barbeiros_ativos
    ON barbeiros (barbearia_id)
    WHERE ativo = true');
```

## JSONB Indexes (GIN)

```php
// Index JSONB for `whereJsonContains` queries
DB::statement('CREATE INDEX idx_barbearias_dias
    ON barbearias USING GIN (dias_funcionamento)');

DB::statement('CREATE INDEX idx_conversas_contexto
    ON conversas USING GIN (contexto jsonb_path_ops)');
```

## Index Naming Convention

```
Laravel default: {table}_{columns}_index
Example: agendamentos_barbearia_id_data_status_index

For custom (raw):
idx_{table}_{purpose}
Example: idx_agendamentos_ativos
```

## Checklist for New Tables

```php
// Every migration that creates a table:
$table->id();                                    // PK
$table->foreignId('barbearia_id')->constrained();// tenant FK
// ... columns ...
$table->index('barbearia_id');                   // tenant index
$table->index(['barbearia_id', /* query cols */]); // composite for main query
$table->timestamps();
```