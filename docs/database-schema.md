# Database Schema — Barbearia SaaS

> Gerado após sessão de refinamento de ideia (2026-08-04).
> Decisões que moldaram este schema:
> - Múltiplos serviços por agendamento (pivot table)
> - Barbeiro opcional no agendamento (distribuição automática possível)
> - Histórico de conversa WhatsApp armazenado (debug LLM + UX no Filament)
> - Agenda por barbeiro (horários individuais por dia da semana)

---

## Atualização — 2026-08-06 (enums + código gerado)

Este schema foi implementado em código (`barbearia-saas/`: migrations, models,
factories, seeders). Mudanças em relação ao que está abaixo:

- **Status/tipos viram enums PHP 8.1** em `app/Enums/` (AgendamentoStatus,
  AgendamentoOrigem, ConversaStatus, ConversaModo, MensagemDirecao, MensagemTipo,
  MensagemProcessadoPor, LembreteTipo, LembreteStatus, DiaSemana, Role). As colunas
  continuam **VARCHAR/string** no banco — o cast do model converte. Sem `ENUM` nativo
  do Postgres (anti-pattern do skill: difícil adicionar valores).
- **`barbeiro_horarios.dia_semana`**: TINYINT 0-6 → `string(3)` com valores do enum
  `DiaSemana` (`'mon'`...`'sun'`), unificando com `barbearias.dias_funcionamento`
  (que antes usava as mesmas strings e agora também valida via enum).
- **`servicos.categoria` e `barbeiros.especialidades`** mantidos livres
  (VARCHAR / JSON) por decisão: cada barbearia controla suas próprias categorias e
  especialidades.
- **`Role` enum** criado para tipar o Bouncer: `Bouncer::assign(Role::Admin)->to($user)`.
- **Ordem das migrations corrigida**: `agendamentos` e `agendamento_servicos` são
  criadas **antes** de `conversas` (a FK `conversas.agendamento_id` quebraria na
  ordem original da tabela abaixo).
- **`agendamento_servicos`** ganhou `updated_at` além de `created_at` (o model usa
  `->withTimestamps()`, que exige as duas colunas).
- **`users.barbearia_id`** ficou **nullable** (permite super-admin global e migração
  segura em tabela existente).

Relatório completo (arquivos, desvios, impacto): `.agents/code-reports/2026-08-06-schema-enums-migrations.md`.

---

## Diagrama de Entidades

```
barbearias
    │
    ├── users (admins e gerentes da barbearia)
    │
    ├── barbeiros
    │       └── barbeiro_horarios (disponibilidade por dia)
    │
    ├── servicos
    │
    ├── clientes
    │       └── conversas
    │               └── mensagens (histórico WhatsApp)
    │
    └── agendamentos
            ├── agendamento_servicos (pivot: N serviços por agendamento)
            └── lembretes
```

---

## Tabelas

### `barbearias`
Tenant raiz do sistema. Tudo está vinculado a uma barbearia.

```sql
barbearias
  id                      BIGINT PK
  nome                    VARCHAR(150)      NOT NULL
  slug                    VARCHAR(150)      UNIQUE NOT NULL   -- URL do painel
  telefone                VARCHAR(20)
  endereco                TEXT
  evolution_instance_id   VARCHAR(100)      NOT NULL          -- identificador na Evolution API
  evolution_instance_key  VARCHAR(255)                        -- chave de autenticação (criptografada)
  horario_abertura        TIME              NOT NULL DEFAULT '08:00'
  horario_fechamento      TIME              NOT NULL DEFAULT '19:00'
  dias_funcionamento      JSON              NOT NULL           -- ["mon","tue","wed","thu","fri","sat"]
  intervalo_agendamento   SMALLINT          NOT NULL DEFAULT 30  -- em minutos (granularidade da agenda)
  ativa                   BOOLEAN           NOT NULL DEFAULT TRUE
  created_at              TIMESTAMP
  updated_at              TIMESTAMP
```

---

### `users`
Usuários do sistema (admin do painel Filament). Vinculados à barbearia via Bouncer.

```sql
users
  id                BIGINT PK
  barbearia_id      BIGINT FK → barbearias.id  NOT NULL
  name              VARCHAR(150)               NOT NULL
  email             VARCHAR(255)               UNIQUE NOT NULL
  password          VARCHAR(255)               NOT NULL
  telefone          VARCHAR(20)                                -- número WhatsApp para comandos #
  ativo             BOOLEAN                    NOT NULL DEFAULT TRUE
  remember_token    VARCHAR(100)
  created_at        TIMESTAMP
  updated_at        TIMESTAMP

-- Bouncer roles: 'admin', 'barbeiro' (barbeiros também têm acesso limitado ao painel)
```

---

### `barbeiros`
Profissionais da barbearia. Podem ter user vinculado (para acesso ao Filament) ou não.

```sql
barbeiros
  id                    BIGINT PK
  barbearia_id          BIGINT FK → barbearias.id  NOT NULL
  user_id               BIGINT FK → users.id        NULL      -- se tem acesso ao painel
  nome                  VARCHAR(150)                NOT NULL
  telefone              VARCHAR(20)
  email                 VARCHAR(255)
  foto_path             VARCHAR(500)                          -- path no storage
  especialidades        JSON                                  -- ["corte", "barba", "coloração"]
  comissao_percentual   DECIMAL(5,2)               NOT NULL DEFAULT 0.00
  ativo                 BOOLEAN                    NOT NULL DEFAULT TRUE
  created_at            TIMESTAMP
  updated_at            TIMESTAMP
```

---

### `barbeiro_horarios`
Define os horários de trabalho de cada barbeiro por dia da semana.
Permite que João trabalhe seg/qua/sex e Pedro ter/qui/sáb.

```sql
barbeiro_horarios
  id              BIGINT PK
  barbeiro_id     BIGINT FK → barbeiros.id  NOT NULL
  dia_semana      TINYINT NOT NULL              -- 0=Dom, 1=Seg, 2=Ter, 3=Qua, 4=Qui, 5=Sex, 6=Sáb
  hora_inicio     TIME    NOT NULL
  hora_fim        TIME    NOT NULL
  ativo           BOOLEAN NOT NULL DEFAULT TRUE
  created_at      TIMESTAMP
  updated_at      TIMESTAMP

  UNIQUE (barbeiro_id, dia_semana)             -- um registro por dia por barbeiro
```

> **Bloqueios e folgas** podem ser modelados futuramente com uma tabela `barbeiro_bloqueios`
> (feriados, férias, horários específicos bloqueados).

---

### `servicos`
Catálogo de serviços oferecidos pela barbearia.

```sql
servicos
  id                BIGINT PK
  barbearia_id      BIGINT FK → barbearias.id  NOT NULL
  nome              VARCHAR(150)               NOT NULL
  descricao         TEXT
  preco             DECIMAL(8,2)               NOT NULL
  duracao_minutos   SMALLINT                   NOT NULL  -- usado para calcular horario_fim
  categoria         VARCHAR(100)                         -- "corte", "barba", "estética"
  ativo             BOOLEAN                    NOT NULL DEFAULT TRUE
  created_at        TIMESTAMP
  updated_at        TIMESTAMP
```

---

### `clientes`
Clientes identificados pelo número de telefone (WhatsApp).
O telefone é único por barbearia (suporta multi-tenant).

```sql
clientes
  id              BIGINT PK
  barbearia_id    BIGINT FK → barbearias.id  NOT NULL
  nome            VARCHAR(150)               NOT NULL DEFAULT 'Cliente'  -- preenchido na 1ª conversa
  telefone        VARCHAR(20)                NOT NULL
  email           VARCHAR(255)
  data_nascimento DATE
  observacoes     TEXT                                   -- notas internas do admin
  total_visitas   INT                        NOT NULL DEFAULT 0
  ultima_visita   DATE
  created_at      TIMESTAMP
  updated_at      TIMESTAMP

  UNIQUE (barbearia_id, telefone)
```

---

### `conversas`
Uma conversa por cliente por sessão de atendimento via WhatsApp.
Uma nova conversa é criada quando o cliente inicia uma nova intenção
(ex: novo agendamento, cancelamento, dúvida).

```sql
conversas
  id              BIGINT PK
  barbearia_id    BIGINT FK → barbearias.id  NOT NULL
  cliente_id      BIGINT FK → clientes.id    NOT NULL
  agendamento_id  BIGINT FK → agendamentos.id NULL      -- preenchido quando conversa gera agendamento
  status          VARCHAR(30) NOT NULL DEFAULT 'ativa'   -- 'ativa', 'concluida', 'abandonada'
  canal           VARCHAR(20) NOT NULL DEFAULT 'whatsapp'
  contexto        JSON                                   -- estado atual da conversa para o LLM
                                                         -- ex: { intenção, serviço coletado, data coletada }
  tentativas_llm  TINYINT NOT NULL DEFAULT 0             -- contador para fallback para menu
  modo            VARCHAR(20) NOT NULL DEFAULT 'llm'     -- 'llm' ou 'menu' (fallback)
  created_at      TIMESTAMP
  updated_at      TIMESTAMP
```

---

### `mensagens`
Cada mensagem individual trocada na conversa (entrada e saída).
Essencial para debug do LLM e visualização no Filament.

```sql
mensagens
  id              BIGINT PK
  conversa_id     BIGINT FK → conversas.id   NOT NULL
  direcao         VARCHAR(10) NOT NULL        -- 'entrada' (cliente→bot) | 'saida' (bot→cliente)
  conteudo        TEXT        NOT NULL
  tipo            VARCHAR(20) NOT NULL DEFAULT 'texto'  -- 'texto', 'menu', 'imagem'
  processado_por  VARCHAR(20)                 -- 'llm', 'menu', 'admin', 'sistema'
  llm_response    JSON                        -- resposta bruta do LLM (para debug)
  whatsapp_msg_id VARCHAR(100)                -- ID da mensagem na Evolution API
  created_at      TIMESTAMP
```

---

### `agendamentos`
O coração do sistema.

```sql
agendamentos
  id              BIGINT PK
  barbearia_id    BIGINT FK → barbearias.id  NOT NULL
  cliente_id      BIGINT FK → clientes.id    NOT NULL
  barbeiro_id     BIGINT FK → barbeiros.id   NULL        -- NULL = qualquer barbeiro disponível
  data            DATE    NOT NULL
  horario_inicio  TIME    NOT NULL
  horario_fim     TIME    NOT NULL                        -- calculado com base na soma das durações dos serviços
  status          VARCHAR(20) NOT NULL DEFAULT 'pendente'
                  -- 'pendente' | 'confirmado' | 'em_andamento' | 'concluido' | 'cancelado' | 'no_show'
  origem          VARCHAR(20) NOT NULL DEFAULT 'whatsapp'
                  -- 'whatsapp' | 'admin' | 'sistema'
  observacoes     TEXT
  cancelamento_motivo TEXT
  created_at      TIMESTAMP
  updated_at      TIMESTAMP

  INDEX (barbearia_id, data, status)          -- query principal de disponibilidade
  INDEX (barbearia_id, barbeiro_id, data)     -- agenda por barbeiro
```

---

### `agendamento_servicos` (pivot)
Permite múltiplos serviços por agendamento (ex: corte + barba).

```sql
agendamento_servicos
  id              BIGINT PK
  agendamento_id  BIGINT FK → agendamentos.id  NOT NULL
  servico_id      BIGINT FK → servicos.id       NOT NULL
  preco_cobrado   DECIMAL(8,2) NOT NULL          -- preço no momento do agendamento (snapshot)
  created_at      TIMESTAMP

  UNIQUE (agendamento_id, servico_id)
```

> **Por que `preco_cobrado`?** O preço do serviço pode mudar. Guardamos o valor cobrado
> no momento do agendamento para integridade histórica e relatórios.

---

### `lembretes`
Controla os lembretes enviados para cada agendamento.
Evita reenvio e permite rastrear o que foi enviado.

```sql
lembretes
  id              BIGINT PK
  agendamento_id  BIGINT FK → agendamentos.id  NOT NULL
  tipo            VARCHAR(30) NOT NULL           -- '24h', '1h', 'confirmacao', 'cancelamento'
  enviado_em      TIMESTAMP
  status          VARCHAR(20) NOT NULL DEFAULT 'pendente'
                  -- 'pendente' | 'enviado' | 'erro'
  erro_msg        TEXT                           -- log de erro se falhar
  created_at      TIMESTAMP
  updated_at      TIMESTAMP

  UNIQUE (agendamento_id, tipo)                  -- evita duplicata de lembrete do mesmo tipo
```

> Substitui o campo `lembretes_enviados JSON` que estava em `agendamentos`.
> Normalizado: mais fácil de consultar, auditar e reagendar em caso de falha.

---

## Resumo das Decisões de Design

| Decisão | Como foi modelado |
|---|---|
| Multi-tenant | `barbearia_id` em todas as tabelas |
| Múltiplos serviços por agendamento | Tabela pivot `agendamento_servicos` com snapshot de preço |
| Barbeiro opcional | `barbeiro_id NULL` em `agendamentos` |
| Agenda individual por barbeiro | `barbeiro_horarios` com dia_semana + hora_inicio/fim |
| Histórico de conversa | Tabelas `conversas` + `mensagens` com `direcao` e `processado_por` |
| Fallback de menu | Campo `modo` e `tentativas_llm` em `conversas` |
| Lembretes auditáveis | Tabela `lembretes` normalizada (não JSON em agendamentos) |
| Histórico de preços | `preco_cobrado` snapshot em `agendamento_servicos` |

---

## Fora do Escopo do MVP (mas modelo preparado)

- **`produtos`** e **`vendas`** — tabelas omitidas do MVP (sem venda de produtos no bot)
- **`barbeiro_bloqueios`** — folgas, férias, feriados (v2)
- **`configuracoes`** — settings por barbearia (v2)
- **`planos`** e **`assinaturas`** — billing do SaaS (v2)

---

## Models Eloquent

Convenções adotadas:
- Todos os models ficam em `app/Models/`
- Soft deletes **não** usados no MVP (simplicidade)
- Enums PHP 8.1+ para status/tipos
- `$casts` para JSON, boolean e tipos de data
- Scopes nomeados para queries frequentes

---

### `Barbearia`

```php
// app/Models/Barbearia.php
class Barbearia extends Model
{
    protected $fillable = [
        'nome', 'slug', 'telefone', 'endereco',
        'evolution_instance_id', 'evolution_instance_key',
        'horario_abertura', 'horario_fechamento',
        'dias_funcionamento', 'intervalo_agendamento', 'ativa',
    ];

    protected $casts = [
        'dias_funcionamento'   => 'array',
        'horario_abertura'     => 'datetime:H:i',
        'horario_fechamento'   => 'datetime:H:i',
        'intervalo_agendamento'=> 'integer',
        'ativa'                => 'boolean',
        'evolution_instance_key' => 'encrypted',  // criptografado em repouso
    ];

    // Relacionamentos
    public function users(): HasMany { ... }
    public function barbeiros(): HasMany { ... }
    public function servicos(): HasMany { ... }
    public function clientes(): HasMany { ... }
    public function agendamentos(): HasMany { ... }

    // Scopes
    public function scopeAtiva(Builder $q): Builder
    {
        return $q->where('ativa', true);
    }
}
```

---

### `User`

```php
// app/Models/User.php  (extends Authenticatable)
class User extends Authenticatable
{
    use IsUserResource;  // Bouncer

    protected $fillable = [
        'barbearia_id', 'name', 'email', 'password', 'telefone', 'ativo',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password'          => 'hashed',
        'ativo'             => 'boolean',
    ];

    // Relacionamentos
    public function barbearia(): BelongsTo { ... }
    public function barbeiro(): HasOne { ... }   // se for barbeiro também

    // Scopes
    public function scopeAtivo(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }
}
```

---

### `Barbeiro`

```php
// app/Models/Barbeiro.php
class Barbeiro extends Model
{
    protected $fillable = [
        'barbearia_id', 'user_id', 'nome', 'telefone', 'email',
        'foto_path', 'especialidades', 'comissao_percentual', 'ativo',
    ];

    protected $casts = [
        'especialidades'      => 'array',
        'comissao_percentual' => 'decimal:2',
        'ativo'               => 'boolean',
    ];

    // Relacionamentos
    public function barbearia(): BelongsTo { ... }
    public function user(): BelongsTo { ... }
    public function horarios(): HasMany { ... }        // BarbeiroHorario
    public function agendamentos(): HasMany { ... }

    // Scopes
    public function scopeAtivo(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }

    // Helper: retorna horários do dia da semana (0-6)
    public function horarioDia(int $diaSemana): ?BarbeiroHorario
    {
        return $this->horarios->firstWhere('dia_semana', $diaSemana);
    }
}
```

---

### `BarbeiroHorario`

```php
// app/Models/BarbeiroHorario.php
class BarbeiroHorario extends Model
{
    protected $table = 'barbeiro_horarios';

    protected $fillable = [
        'barbeiro_id', 'dia_semana', 'hora_inicio', 'hora_fim', 'ativo',
    ];

    protected $casts = [
        'dia_semana'  => 'integer',
        'hora_inicio' => 'datetime:H:i',
        'hora_fim'    => 'datetime:H:i',
        'ativo'       => 'boolean',
    ];

    // Constante para legibilidade
    const DIAS = [
        0 => 'Domingo', 1 => 'Segunda', 2 => 'Terça',
        3 => 'Quarta',  4 => 'Quinta',  5 => 'Sexta', 6 => 'Sábado',
    ];

    public function barbeiro(): BelongsTo { ... }
}
```

---

### `Servico`

```php
// app/Models/Servico.php
class Servico extends Model
{
    protected $fillable = [
        'barbearia_id', 'nome', 'descricao', 'preco',
        'duracao_minutos', 'categoria', 'ativo',
    ];

    protected $casts = [
        'preco'            => 'decimal:2',
        'duracao_minutos'  => 'integer',
        'ativo'            => 'boolean',
    ];

    public function barbearia(): BelongsTo { ... }
    public function agendamentos(): BelongsToMany  // via agendamento_servicos
    {
        return $this->belongsToMany(Agendamento::class, 'agendamento_servicos')
                    ->withPivot('preco_cobrado')
                    ->withTimestamps();
    }

    public function scopeAtivo(Builder $q): Builder
    {
        return $q->where('ativo', true);
    }
}
```

---

### `Cliente`

```php
// app/Models/Cliente.php
class Cliente extends Model
{
    protected $fillable = [
        'barbearia_id', 'nome', 'telefone', 'email',
        'data_nascimento', 'observacoes', 'total_visitas', 'ultima_visita',
    ];

    protected $casts = [
        'data_nascimento' => 'date',
        'ultima_visita'   => 'date',
        'total_visitas'   => 'integer',
    ];

    public function barbearia(): BelongsTo { ... }
    public function agendamentos(): HasMany { ... }
    public function conversas(): HasMany { ... }

    // Helper: retorna a conversa WhatsApp ativa atual (se existir)
    public function conversaAtiva(): ?Conversa
    {
        return $this->conversas()->where('status', 'ativa')->latest()->first();
    }

    // Helper: incrementa visitas ao concluir agendamento
    public function registrarVisita(): void
    {
        $this->increment('total_visitas');
        $this->update(['ultima_visita' => now()->toDateString()]);
    }
}
```

---

### `Conversa`

```php
// app/Models/Conversa.php
class Conversa extends Model
{
    protected $fillable = [
        'barbearia_id', 'cliente_id', 'agendamento_id',
        'status', 'canal', 'contexto', 'tentativas_llm', 'modo',
    ];

    protected $casts = [
        'contexto'      => 'array',
        'tentativas_llm'=> 'integer',
    ];

    // Enum-like status
    const STATUS_ATIVA      = 'ativa';
    const STATUS_CONCLUIDA  = 'concluida';
    const STATUS_ABANDONADA = 'abandonada';

    const MODO_LLM  = 'llm';
    const MODO_MENU = 'menu';

    const MAX_TENTATIVAS_LLM = 2;  // após isso, cai para menu

    public function barbearia(): BelongsTo { ... }
    public function cliente(): BelongsTo { ... }
    public function agendamento(): BelongsTo { ... }
    public function mensagens(): HasMany { ... }

    // Helper: verifica se deve fazer fallback para menu
    public function deveUsarMenu(): bool
    {
        return $this->tentativas_llm >= self::MAX_TENTATIVAS_LLM
            || $this->modo === self::MODO_MENU;
    }

    // Scopes
    public function scopeAtiva(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_ATIVA);
    }
}
```

---

### `Mensagem`

```php
// app/Models/Mensagem.php
class Mensagem extends Model
{
    public $timestamps = false;  // só tem created_at
    const UPDATED_AT = null;

    protected $fillable = [
        'conversa_id', 'direcao', 'conteudo', 'tipo',
        'processado_por', 'llm_response', 'whatsapp_msg_id',
    ];

    protected $casts = [
        'llm_response' => 'array',
        'created_at'   => 'datetime',
    ];

    const DIRECAO_ENTRADA = 'entrada';
    const DIRECAO_SAIDA   = 'saida';

    const TIPO_TEXTO  = 'texto';
    const TIPO_MENU   = 'menu';
    const TIPO_IMAGEM = 'imagem';

    public function conversa(): BelongsTo { ... }
}
```

---

### `Agendamento`

```php
// app/Models/Agendamento.php
class Agendamento extends Model
{
    protected $fillable = [
        'barbearia_id', 'cliente_id', 'barbeiro_id',
        'data', 'horario_inicio', 'horario_fim',
        'status', 'origem', 'observacoes', 'cancelamento_motivo',
    ];

    protected $casts = [
        'data'           => 'date',
        'horario_inicio' => 'datetime:H:i',
        'horario_fim'    => 'datetime:H:i',
    ];

    // Status como constantes
    const STATUS_PENDENTE     = 'pendente';
    const STATUS_CONFIRMADO   = 'confirmado';
    const STATUS_EM_ANDAMENTO = 'em_andamento';
    const STATUS_CONCLUIDO    = 'concluido';
    const STATUS_CANCELADO    = 'cancelado';
    const STATUS_NO_SHOW      = 'no_show';

    const ORIGEM_WHATSAPP = 'whatsapp';
    const ORIGEM_ADMIN    = 'admin';

    // Relacionamentos
    public function barbearia(): BelongsTo { ... }
    public function cliente(): BelongsTo { ... }
    public function barbeiro(): BelongsTo { ... }
    public function lembretes(): HasMany { ... }
    public function servicos(): BelongsToMany
    {
        return $this->belongsToMany(Servico::class, 'agendamento_servicos')
                    ->withPivot('preco_cobrado')
                    ->withTimestamps();
    }

    // Helper: total do agendamento somando serviços
    public function totalServicos(): float
    {
        return $this->servicos->sum('pivot.preco_cobrado');
    }

    // Scopes
    public function scopeHoje(Builder $q): Builder
    {
        return $q->whereDate('data', today());
    }

    public function scopePorData(Builder $q, string $data): Builder
    {
        return $q->whereDate('data', $data);
    }

    public function scopeAtivos(Builder $q): Builder
    {
        return $q->whereIn('status', [
            self::STATUS_PENDENTE,
            self::STATUS_CONFIRMADO,
            self::STATUS_EM_ANDAMENTO,
        ]);
    }
}
```

---

### `Lembrete`

```php
// app/Models/Lembrete.php
class Lembrete extends Model
{
    protected $fillable = [
        'agendamento_id', 'tipo', 'enviado_em', 'status', 'erro_msg',
    ];

    protected $casts = [
        'enviado_em' => 'datetime',
    ];

    const TIPO_24H          = '24h';
    const TIPO_1H           = '1h';
    const TIPO_CONFIRMACAO  = 'confirmacao';
    const TIPO_CANCELAMENTO = 'cancelamento';

    const STATUS_PENDENTE = 'pendente';
    const STATUS_ENVIADO  = 'enviado';
    const STATUS_ERRO     = 'erro';

    public function agendamento(): BelongsTo { ... }

    public function scopePendentes(Builder $q): Builder
    {
        return $q->where('status', self::STATUS_PENDENTE);
    }
}
```

---

## Seeders

### Estrutura de Seeders

```
database/seeders/
  DatabaseSeeder.php           ← orquestra tudo
  BarbeariaSeed.php            ← 1 barbearia de dev
  UserSeeder.php               ← admin + barbeiros como users
  BarbeiroSeeder.php           ← 3 barbeiros com horários
  ServicoSeeder.php            ← 5 serviços padrão
  ClienteSeeder.php            ← 10 clientes fake
  AgendamentoSeeder.php        ← agendamentos variados (passados e futuros)
```

---

### `DatabaseSeeder` — orquestrador

```php
// database/seeders/DatabaseSeeder.php
public function run(): void
{
    // Ordem importa por causa das FKs
    $this->call([
        BarbeariaSeed::class,
        UserSeeder::class,
        BarbeiroSeeder::class,
        ServicoSeeder::class,
        ClienteSeeder::class,
        AgendamentoSeeder::class,
    ]);
}
```

---

### `BarbeariaSeed`

```php
Barbearia::create([
    'nome'                   => 'Barbearia do Zé',
    'slug'                   => 'barbearia-do-ze',
    'telefone'               => '5592999990001',
    'endereco'               => 'Rua das Tesouras, 42 - Manaus/AM',
    'evolution_instance_id'  => 'barbearia_dev',
    'evolution_instance_key' => 'dev-key-placeholder',
    'horario_abertura'       => '08:00',
    'horario_fechamento'     => '19:00',
    'dias_funcionamento'     => ['mon','tue','wed','thu','fri','sat'],
    'intervalo_agendamento'  => 30,
    'ativa'                  => true,
]);
```

---

### `UserSeeder`

```php
// Admin principal
$admin = User::create([
    'barbearia_id' => 1,
    'name'         => 'Zé Admin',
    'email'        => 'admin@barbearia.dev',
    'password'     => Hash::make('password'),
    'telefone'     => '5592999990000',
    'ativo'        => true,
]);
Bouncer::assign('admin')->to($admin);

// Barbeiro com acesso ao painel
$userBarbeiro = User::create([
    'barbearia_id' => 1,
    'name'         => 'João Silva',
    'email'        => 'joao@barbearia.dev',
    'password'     => Hash::make('password'),
    'ativo'        => true,
]);
Bouncer::assign('barbeiro')->to($userBarbeiro);
```

---

### `BarbeiroSeeder`

```php
// Barbeiro 1 — João (seg, qua, sex, sáb)
$joao = Barbeiro::create([
    'barbearia_id'        => 1,
    'user_id'             => 2,
    'nome'                => 'João Silva',
    'especialidades'      => ['corte', 'barba'],
    'comissao_percentual' => 50.00,
    'ativo'               => true,
]);
foreach ([1, 3, 5, 6] as $dia) {  // seg, qua, sex, sáb
    BarbeiroHorario::create([
        'barbeiro_id' => $joao->id,
        'dia_semana'  => $dia,
        'hora_inicio' => '08:00',
        'hora_fim'    => '18:00',
        'ativo'       => true,
    ]);
}

// Barbeiro 2 — Pedro (ter, qui, sáb)
$pedro = Barbeiro::create([
    'barbearia_id'        => 1,
    'nome'                => 'Pedro Alves',
    'especialidades'      => ['corte', 'barba', 'coloração'],
    'comissao_percentual' => 45.00,
    'ativo'               => true,
]);
foreach ([2, 4, 6] as $dia) {     // ter, qui, sáb
    BarbeiroHorario::create([
        'barbeiro_id' => $pedro->id,
        'dia_semana'  => $dia,
        'hora_inicio' => '09:00',
        'hora_fim'    => '19:00',
        'ativo'       => true,
    ]);
}
```

---

### `ServicoSeeder`

```php
$servicos = [
    ['nome' => 'Corte de Cabelo',    'preco' => 35.00, 'duracao_minutos' => 30, 'categoria' => 'corte'],
    ['nome' => 'Barba',              'preco' => 25.00, 'duracao_minutos' => 20, 'categoria' => 'barba'],
    ['nome' => 'Corte + Barba',      'preco' => 55.00, 'duracao_minutos' => 50, 'categoria' => 'combo'],
    ['nome' => 'Hidratação',         'preco' => 45.00, 'duracao_minutos' => 40, 'categoria' => 'estética'],
    ['nome' => 'Sobrancelha',        'preco' => 15.00, 'duracao_minutos' => 15, 'categoria' => 'estética'],
];

foreach ($servicos as $servico) {
    Servico::create(array_merge($servico, [
        'barbearia_id' => 1,
        'ativo'        => true,
    ]));
}
```

---

### `ClienteSeeder`

```php
// Usa Faker para gerar clientes realistas
Cliente::factory()->count(10)->create(['barbearia_id' => 1]);

// ClienteFactory — app/database/factories/ClienteFactory.php
public function definition(): array
{
    return [
        'barbearia_id'   => 1,
        'nome'           => fake('pt_BR')->name('male'),
        'telefone'       => '559299' . fake()->numerify('#######'),
        'email'          => fake()->optional()->safeEmail(),
        'total_visitas'  => fake()->numberBetween(0, 20),
        'ultima_visita'  => fake()->optional()->dateTimeBetween('-6 months', 'now'),
    ];
}
```

---

### `AgendamentoSeeder`

```php
// Agendamentos passados (histórico) — status variados
Agendamento::factory()->count(30)->create([
    'barbearia_id' => 1,
    'data'         => fn() => fake()->dateTimeBetween('-30 days', '-1 day'),
    'status'       => fn() => fake()->randomElement(['concluido', 'cancelado', 'no_show']),
]);

// Agendamentos de hoje — para testar a dashboard
Agendamento::factory()->count(5)->create([
    'barbearia_id' => 1,
    'data'         => today(),
    'status'       => fn() => fake()->randomElement(['pendente', 'confirmado']),
]);

// Agendamentos futuros — para testar lembretes
Agendamento::factory()->count(10)->create([
    'barbearia_id' => 1,
    'data'         => fn() => fake()->dateTimeBetween('+1 day', '+14 days'),
    'status'       => 'pendente',
]);
```

---

## Plano de Implementação (Migrations + Models + Seeders)

### Ordem de criação (respeita FKs)

| # | Artefato | Comando artisan |
|---|---|---|
| 1 | Migration `barbearias` | `php artisan make:migration create_barbearias_table` |
| 2 | Migration `users` (modificar a padrão) | `php artisan make:migration add_barbearia_to_users_table` |
| 3 | Migration `barbeiros` | `php artisan make:migration create_barbeiros_table` |
| 4 | Migration `barbeiro_horarios` | `php artisan make:migration create_barbeiro_horarios_table` |
| 5 | Migration `servicos` | `php artisan make:migration create_servicos_table` |
| 6 | Migration `clientes` | `php artisan make:migration create_clientes_table` |
| 7 | Migration `conversas` | `php artisan make:migration create_conversas_table` |
| 8 | Migration `mensagens` | `php artisan make:migration create_mensagens_table` |
| 9 | Migration `agendamentos` | `php artisan make:migration create_agendamentos_table` |
| 10 | Migration `agendamento_servicos` | `php artisan make:migration create_agendamento_servicos_table` |
| 11 | Migration `lembretes` | `php artisan make:migration create_lembretes_table` |
| 12 | Model `Barbearia` | `php artisan make:model Barbearia` |
| 13 | Model `Barbeiro` + Factory | `php artisan make:model Barbeiro -f` |
| 14 | Model `BarbeiroHorario` | `php artisan make:model BarbeiroHorario` |
| 15 | Model `Servico` | `php artisan make:model Servico` |
| 16 | Model `Cliente` + Factory | `php artisan make:model Cliente -f` |
| 17 | Model `Conversa` | `php artisan make:model Conversa` |
| 18 | Model `Mensagem` | `php artisan make:model Mensagem` |
| 19 | Model `Agendamento` + Factory | `php artisan make:model Agendamento -f` |
| 20 | Model `Lembrete` | `php artisan make:model Lembrete` |
| 21 | Seeders (todos) | `php artisan make:seeder BarbeariaSeed` etc. |
| 22 | Rodar tudo | `php artisan migrate:fresh --seed` |

### Verificação final

```bash
# Conferir que todas as tabelas foram criadas
php artisan db:show

# Confirmar seeders com tinker
php artisan tinker
>>> Barbearia::first()
>>> Agendamento::with(['cliente','barbeiro','servicos'])->first()
>>> Cliente::first()->conversaAtiva()
```
