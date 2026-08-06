# Query Optimization (Eloquent + PostgreSQL)

> N+1 problem, eager loading, EXPLAIN ANALYZE, optimization priorities.

## N+1 Problem

```
What is N+1?
├── 1 query to get parent records (agendamentos)
├── N queries to get related records (barbeiro per agendamento)
└── Very slow! 100 agendamentos = 101 queries

Solutions:
├── Eager loading → Agendamento::with('barbeiro')->get()
├── Lazy eager loading → $agendamentos->load('barbeiro') (after the fact)
├── Join → DB::table() with join() for flat results
└── Subquery → whereIn with subquery
```

## Eager Loading Patterns

```php
// ✅ Eager load at query time
$agendamentos = Agendamento::with([
    'barbeiro:id,nome',
    'cliente:id,nome,telefone',
    'servicos:id,nome,duracao_minutos',
])->get();

// ✅ Select only needed columns (don't SELECT *)
$agendamentos = Agendamento::select('id', 'data', 'horario_inicio', 'status')
    ->with('barbeiro:id,nome')
    ->get();

// ✅ Eager load with constraint
$agendamentos = Agendamento::with([
    'mensagens' => fn($q) => $q->latest()->limit(5),
])->find($id);

// ✅ Prevent lazy loading globally (development)
// AppServiceProvider::boot()
Model::preventLazyLoading(!app()->isProduction());
```

## Query Analysis (PostgreSQL)

```sql
-- Run EXPLAIN ANALYZE to see real execution plan
EXPLAIN ANALYZE
SELECT * FROM agendamentos
WHERE barbearia_id = 1
  AND data = '2026-08-06'
  AND status IN ('pendente', 'confirmado')
ORDER BY horario_inicio;

-- Look for:
-- Seq Scan → full table scan (missing index)
-- Index Scan → good (using index)
-- Bitmap Heap Scan → index + heap fetch (acceptable)
-- Sort → sorting in memory (may need index for ORDER BY)
-- Hash Join → hash table join (fine for small sets)
-- Nested Loop → potentially N+1 pattern in SQL
```

```php
// In Laravel, log slow queries
// config/database.php → 'pgsql' → 'options' → PDO::ATTR_ERRMODE
// Or use Telescope/Pulse to monitor
DB::listen(function ($query) {
    if ($query->time > 100) {  // > 100ms
        Log::warning("Slow query: {$query->sql} ({$query->time}ms)");
    }
});
```

## Optimization Priorities

1. **Add missing indexes** (most common issue)
   - FKs are NOT auto-indexed in PostgreSQL
   - Index columns in WHERE + JOIN + ORDER BY

2. **Select only needed columns** (not `SELECT *`)
   ```php
   // ❌ Agendamento::all();
   // ✅ Agendamento::select('id', 'data', 'horario_inicio')->get();
   ```

3. **Use proper eager loading** (avoid N+1)
   ```php
   // ❌ foreach ($agendamentos as $a) { $a->barbeiro->nome; }
   // ✅ Agendamento::with('barbeiro')->get();
   ```

4. **Limit early** (pagination at database level)
   ```php
   Agendamento::where('barbearia_id', $id)
       ->orderBy('data', 'desc')
       ->paginate(20);  // LIMIT 20 OFFSET 0
   ```

5. **Chunk large processing** (don't load all)
   ```php
   Agendamento::where('status', 'concluido')
       ->orderBy('id')
       ->chunk(200, function ($agendamentos) {
           foreach ($agendamentos as $a) { /* process */ }
       });
   ```

6. **Use cursor for huge datasets** (memory efficient)
   ```php
   Agendamento::where('barbearia_id', $id)->cursor()->each(function ($a) {
       // one model at a time, no array in memory
   });
   ```

7. **Cache when appropriate** (Redis)
   ```php
   $horarios = Cache::remember("barbeiro_horarios_{$barbeiroId}", 3600, function () {
       return BarbeiroHorario::where('barbeiro_id', $barbeiroId)->get();
   });
   ```

## Common Eloquent Pitfalls

```php
// ❌ Using ->get() then filtering in PHP
$ativos = Agendamento::all()->filter(fn($a) => $a->status === 'ativo');
// ✅ Filter at database level
$ativos = Agendamento::where('status', 'ativo')->get();

// ❌ Counting via collection
$count = Agendamento::all()->count();
// ✅ Count at database level
$count = Agendamento::where('barbearia_id', $id)->count();

// ❌ Loading relation to check existence
if ($barbeiro->agendamentos->isNotEmpty()) { ... }
// ✅ Use exists query
if ($barbeiro->agendamentos()->exists()) { ... }

// ❌ N+1 in Blade
@foreach ($agendamentos as $a)
    {{ $a->barbeiro->nome }}  <!-- query per iteration -->
@endforeach
// ✅ Eager load in controller, then Blade is fine
```