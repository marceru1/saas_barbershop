# Database Selection

> PostgreSQL 17 is the chosen database for this project. This guide helps confirm that choice and recognize when to reconsider.

## Current Stack

```
PostgreSQL 17 (chosen)
├── Why PG?
│   ├── JSONB for flexible data (dias_funcionamento, especialidades, contexto LLM)
│   ├── Partial indexes (WHERE ativa = true)
│   ├── Full-text search (pgvector optional for LLM embeddings)
│   ├── Row-level security possible (multi-tenant)
│   └── Mature ecosystem with Laravel
│
├── Cache/Queue → Redis
└── Search (future) → PostgreSQL FTS or Meilisearch
```

## When PostgreSQL is the Right Choice

```
✅ Use PostgreSQL when:
├── Need JSONB with indexing (GIN)
├── Multi-tenant with row-level isolation
├── Complex queries (CTEs, window functions, lateral joins)
├── Full-text search without external service
├── Time-series or geographic data (PostGIS optional)
└── ACID compliance with complex transactions
```

## When to Reconsider

```
Reconsider only if:
├── Need edge deployment / ultra-low latency
│   └── Consider Turso (edge SQLite) for read replicas
├── Need horizontal write scaling
│   └── Consider CockroachDB or Vitess
├── Vector search becomes core
│   └── Keep PG + pgvector extension (no change needed)
├── Cost is critical and traffic is low
│   └── SQLite works for single-tenant MVP
└── Need serverless branching for previews
    └── Consider Neon (serverless PG, same SQL)
```

## Multi-Tenant Strategy

```
Current: Shared database, shared schema
├── barbearia_id column on every table
├── Global scope on models (BarbeariaScope)
├── Indexes include barbearia_id as first column
└── Application-level isolation (no PG RLS yet)

Alternative (if needed):
├── Schema-per-tenant (pg_schema) — more isolation, more overhead
└── Database-per-tenant — max isolation, max cost
```

## Questions to Ask Before Changing

1. Is JSONB usage heavy enough to justify PG over MySQL?
2. Do we need full-text search for the WhatsApp message history?
3. Will pgvector be needed for LLM semantic search?
4. Is the multi-tenant scale (number of barbearias) high enough to need RLS?