---
name: database-design
description: Database design principles for Laravel + PostgreSQL + Eloquent. Schema design, indexing strategy, migrations, query optimization, and multi-tenant patterns. Use when designing schemas, writing migrations, optimizing queries, or troubleshooting Eloquent performance.
when_to_use: "When designing database schemas, writing Laravel migrations, planning indexes, optimizing Eloquent queries, or troubleshooting N+1 problems. When working with PostgreSQL features like JSONB, partial indexes, or full-text search."
allowed-tools: Read, Write, Edit, Glob, Grep, Terminal
version: 2.0.0
---

# Database Design

> **Learn to THINK, not copy patterns.** Every schema decision must be justified by the project's context — multi-tenant SaaS, WhatsApp bot, LLM integration.

## Context

This skill is tailored for:
- **Laravel 12** (PHP 8.5) with Eloquent ORM
- **PostgreSQL 17** as primary database
- **Multi-tenant SaaS** (barbearia_id scoping on every table)
- **Filament 5** admin panel (TALL stack)
- **Horizon/Redis** for queues

---

## Selective Reading Rule

**Read ONLY files relevant to the request!** Check the content map, find what you need.

| File | Description | When to Read |
|------|-------------|--------------|
| `database-selection.md` | PostgreSQL vs alternatives, when to reconsider | Choosing database engine |
| `eloquent-patterns.md` | Eloquent best practices, relationships, casts | Working with models/ORM |
| `schema-design.md` | Multi-tenant, PKs, timestamps, JSONB, enums | Designing schema |
| `indexing.md` | PG index types, composite, partial, GIN | Performance tuning |
| `optimization.md` | N+1, eager loading, EXPLAIN ANALYZE | Query optimization |
| `migrations.md` | Laravel migration patterns, safe changes | Schema changes |

---

## Core Principle

- **Multi-tenant first**: every table has `barbearia_id`. Global scopes enforce isolation.
- **PostgreSQL features**: use JSONB, partial indexes, enums — don't treat PG like MySQL.
- **Eloquent idioms**: leverage casts, scopes, relationships, and lazy loading prevention.
- **Migration safety**: never make breaking changes in one step. Use the safe migration pattern.
- **Ask when unclear**: confirm database/ORM preferences when context is ambiguous.

---

## Decision Checklist

Before designing schema:

- [ ] Does every table have `barbearia_id` (multi-tenant)?
- [ ] Are timestamps (`created_at`, `updated_at`) included?
- [ ] Are foreign keys defined with explicit `onDelete` behavior?
- [ ] Is an index strategy planned (not just FKs — also query columns)?
- [ ] Are enums modeled as PHP 8.1 enum classes (not VARCHAR)?
- [ ] Are JSONB columns used for flexible data (not over-normalized)?
- [ ] Are global scopes planned for tenant isolation?

---

## Anti-Patterns

- Using MySQL-isms (`ENUM` column type, `AUTO_INCREMENT` quirks) in PostgreSQL
- Storing timestamps without timezone (`TIMESTAMPTZ` not `TIMESTAMP`)
- Missing `barbearia_id` on a table (tenant data leak)
- `SELECT *` or `->get()` without `->select()` in production queries
- N+1 queries in loops — always use eager loading (`::with()`)
- Ignoring `EXPLAIN ANALYZE` before optimizing
- Raw SQL when Eloquent scope would suffice (and vice versa — Eloquent for complex JSONB queries)
- VARCHAR for status — use PHP enum + string cast or PG enum type