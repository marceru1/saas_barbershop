# Eloquent Patterns

> Eloquent is the ORM. Use it idiomatically — don't fight it, don't over-rely on it.

## Relationship Types (Laravel)

```
hasOne        → Barbeiro hasOne User (panel access)
hasMany        → Barbearia hasMany Agendamentos
belongsTo      → Agendamento belongsTo Cliente
belongsToMany  → Servico belongsToMany Agendamento (via pivot)
hasManyThrough → Barbearia hasManyThrough Mensagens (via Conversas)
morphMany      → (future) polymorphic notifications
```

## Multi-Tenant Scopes

Every model that belongs to a `barbearia` MUST have a global scope:

```php
// app/Models/Traits/BelongsToBarbearia.php
trait BelongsToBarbearia
{
    protected static function bootBelongsToBarbearia(): void
    {
        static::addGlobalScope('barbearia', function (Builder $query) {
            if (session('barbearia_id')) {
                $query->where('barbearia_id', session('barbearia_id'));
            }
        });

        static::creating(function (Model $model) {
            if (!$model->barbearia_id && session('barbearia_id')) {
                $model->barbearia_id = session('barbearia_id');
            }
        });
    }
}
```

## Casts (use them aggressively)

```php
// Good: let Eloquent handle type conversion
protected $casts = [
    'dias_funcionamento'     => 'array',        // JSONB → PHP array
    'horario_abertura'       => 'datetime:H:i', // TIME → Carbon
    'intervalo_agendamento'  => 'integer',
    'ativa'                  => 'boolean',
    'evolution_instance_key' => 'encrypted',    // encrypt at rest
    'preco'                  => 'decimal:2',
    'status'                 => AgendamentoStatus::class, // PHP enum
];
```

## Prevent N+1

```php
// ❌ N+1 — loads barbeiro per agendamento
$agendamentos = Agendamento::all();
foreach ($agendamentos as $a) {
    echo $a->barbeiro->nome;  // extra query per item
}

// ✅ Eager load
$agendamentos = Agendamento::with(['barbeiro', 'cliente', 'servicos'])->get();

// ✅ Lazy eager load (when conditional)
$agendamentos->load('barbeiro');

// ✅ Prevent lazy loading in development
// bootstrap/app.php
Model::preventLazyLoading(!app()->isProduction());
```

## Scopes (named, reusable)

```php
// Name scopes for frequent query patterns
public function scopeAtivo(Builder $q): Builder
{
    return $q->where('ativo', true);
}

public function scopeDoDia(Builder $q, string $data): Builder
{
    return $q->where('data', $data)->orderBy('horario_inicio');
}

public function scopeBarbeiro(Builder $q, ?int $barbeiroId): Builder
{
    return $barbeiroId
        ? $q->where('barbeiro_id', $barbeiroId)
        : $q->whereNull('barbeiro_id');
}
```

## Pivot with Extra Data

```php
// agendamento_servicos has preco_cobrado (snapshot)
public function servicos(): BelongsToMany
{
    return $this->belongsToMany(Servico::class, 'agendamento_servicos')
                ->withPivot('preco_cobrado')
                ->withTimestamps();
}
```

## When to Use Raw SQL

```php
// ✅ Raw for complex JSONB queries
$conversas = Conversa::whereJsonContains('contexto->intencao', 'agendar')
    ->whereDate('created_at', today())
    ->get();

// ✅ Raw for CTEs or window functions
$resultados = DB::table('agendamentos')
    ->select('barbeiro_id', DB::raw('COUNT(*) as total'))
    ->whereMonth('data', now()->month)
    ->groupBy('barbeiro_id')
    ->get();

// ❌ Don't use raw for simple CRUD — use Eloquent
```

## PHP 8.1 Enums for Status

```php
// app/Enums/AgendamentoStatus.php
enum AgendamentoStatus: string
{
    case Pendente    = 'pendente';
    case Confirmado  = 'confirmado';
    case EmAndamento = 'em_andamento';
    case Concluido   = 'concluido';
    case Cancelado   = 'cancelado';
    case NoShow      = 'no_show';
}

// In model casts: 'status' => AgendamentoStatus::class
// In queries: Agendamento::where('status', AgendamentoStatus::Confirmado)->get();
```