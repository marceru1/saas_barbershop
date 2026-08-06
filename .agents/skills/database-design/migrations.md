# Migration Principles (Laravel)

> Safe migration strategy for zero-downtime changes in PostgreSQL.

## Laravel Migration Commands

```bash
php artisan make:migration create_barbeiros_table
php artisan migrate                 # run pending
php artisan migrate:rollback        # rollback last batch
php artisan migrate:rollback --step=3  # rollback 3 steps
php artisan migrate:status          # see what's run
php artisan migrate:fresh --seed    # drop all + reseed (DEV ONLY)
```

## Safe Migration Strategy

```
For zero-downtime changes:

├── Adding column
│   └── Add as nullable → backfill → add NOT NULL
│   $table->string('telefone')->nullable();
│   // backfill: Model::whereNull('telefone')->update([...])
│   // then: $table->string('telefone')->nullable(false)->change();
│
├── Removing column
│   └── Stop using → deploy → remove column (next migration)
│   Step 1: remove from fillable/casts, deploy
│   Step 2 (later migration): $table->dropColumn('old_field')
│
├── Adding index (large table)
│   └── Use raw SQL for concurrent index creation
│   DB::statement('CREATE INDEX CONCURRENTLY idx_name ON table (col)');
│   // Note: CONCURRENTLY cannot run inside a transaction
│   // Laravel wraps migrations in transactions — use:
│   // php artisan migrate --pretend to verify, then run without transaction
│
├── Renaming column
│   └── Add new → migrate data → deploy → drop old
│   $table->string('nome_novo')->nullable();
│   // backfill: Model::query()->update(['nome_novo' => DB::raw('nome_velho')])
│   // deploy, update code, then: $table->dropColumn('nome_velho')
│
└── Changing column type
    └── Add new column → backfill → swap → drop old (multi-migration)
```

## Migration Philosophy

- Never make breaking changes in one step
- Test migrations on a data copy first (`php artisan migrate:fresh --seed`)
- Have a rollback plan (`down()` method must reverse `up()`)
- Laravel runs migrations inside a transaction (PostgreSQL) — use it
- For `CREATE INDEX CONCURRENTLY`, split into a separate migration without transaction

## Multi-Tenant Migration Pattern

```php
// Every business table migration:
public function up(): void
{
    Schema::create('servicos', function (Blueprint $table) {
        $table->id();
        $table->foreignId('barbearia_id')->constrained()->cascadeOnDelete();
        $table->string('nome', 150);
        $table->text('descricao')->nullable();
        $table->decimal('preco', 8, 2);
        $table->smallInteger('duracao_minutos');
        $table->string('categoria', 100)->nullable();
        $table->boolean('ativo')->default(true);
        $table->timestamps();

        // Indexes
        $table->index('barbearia_id');
        $table->index(['barbearia_id', 'ativo']);
    });
}
```

## PostgreSQL-Specific Migration Features

```php
// JSONB column
$table->json('dias_funcionamento')->default('[]');

// TIMESTAMP WITH TIMEZONE
$table->timestampTz('processado_em')->nullable();

// UUID (if needed)
$table->uuid('external_id')->nullable();

// Enum via PHP (store as string, cast to enum)
$table->string('status', 20)->default('pendente');

// Check constraint
DB::statement('ALTER TABLE agendamentos
    ADD CONSTRAINT chk_horario CHECK (horario_fim > horario_inicio)');

// Partial index (raw)
DB::statement('CREATE INDEX idx_ativos ON agendamentos (barbearia_id, data)
    WHERE status IN (\'pendente\', \'confirmado\')');
```

## Order Matters

```
Migration order for this project:
1.  users (Laravel default)
2.  cache, jobs (Laravel default)
3.  barbearias (tenant root — must come first)
4.  barbeiros (depends on barbearias, users)
5.  barbeiro_horarios (depends on barbeiros)
6.  servicos (depends on barbearias)
7.  clientes (depends on barbearias)
8.  agendamentos (depends on barbearias, clientes, barbeiros)
9.  agendamento_servicos (depends on agendamentos, servicos)
10. conversas (depends on barbearias, clientes, agendamentos)
11. mensagens (depends on conversas)
12. lembretes (depends on agendamentos)
```

## Common Pitfalls

```php
// ❌ Don't: drop column in same migration as code change
// ✅ Do: two-phase — code first (ignore column), then drop column

// ❌ Don't: add NOT NULL column without default on populated table
// ✅ Do: add nullable, backfill, then change to NOT NULL

// ❌ Don't: use $table->enum() — it creates a PG enum type (hard to modify)
// ✅ Do: use string(20) + PHP enum class cast

// ❌ Don't: rename column in one migration (breaks running app during deploy)
// ✅ Do: add new, backfill, deploy, drop old in next migration
```