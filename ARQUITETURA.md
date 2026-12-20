# ARQUITETURA.md — Sistema de Solicitação e Processamento de Reembolsos

> Documento atualizado até a issue `[03] Modelo de dados` (enums, UUID/`HasUuids`, `MoneyCast`, migrations, models, factories e seeders). A base original foi entregue na issue `[01] Infra base`.
> A aplicação contém a base do starter kit oficial Laravel 12 + React/Inertia (autenticação, dashboard e settings), a infraestrutura PostgreSQL/Redis/Horizon, o ambiente local lerd, o build com code-splitting, a suíte Pest 4, a CI e a camada de dados do domínio de reembolsos.
> O fluxo de domínio (Actions, Policy, wizard, listagem, detalhes, job/worker e regras RF01–RF07) está **planejado** e será implementado nas próximas issues; os diagramas abaixo distinguem o que já existe do que é o alvo arquitetural.

## 1. Stack e decisões travadas

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.4 no ambiente (`"php": "^8.3"` no `composer.json`), Laravel 12 (`laravel/framework ^12.0`) |
| Frontend | React 19 + Inertia 2 + TypeScript + Tailwind CSS 4 + shadcn/ui + Wayfinder, Vite 7 |
| Autenticação | Laravel Fortify (`laravel/fortify ^1.30`), starter kit oficial `laravel/react-starter-kit` no commit `8f79a71dd98d81eb5c2f409f3426331cc0d30ded` |
| Banco | PostgreSQL 18 no Sail/CI (`postgres:18-alpine`); PostgreSQL do lerd no modo local |
| Fila / cache | Redis (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`) + Laravel Horizon 5; sessões em arquivo (`SESSION_DRIVER=file`) |
| Testes | Pest 4 (`pestphp/pest` + `pestphp/pest-plugin-laravel`), banco PostgreSQL `testing` |
| Qualidade | Laravel Pint, `tsc --noEmit` (`npm run types:check`), Vite build, GitHub Actions |
| Ambientes | lerd local (`.lerd.yaml` versionado, domínio `*.test`, PHP 8.4/Node 22) e Sail/Docker Compose (reprodutível/CI) |

### Decisões da issue 01 — infra base

1. **Starter kit fixado no último commit Laravel 12** (`8f79a71d…`) em vez de `laravel new`, que hoje instalaria Laravel 13. O `composer.json` mantém `laravel/framework ^12.0` e exige `php ^8.3`; o runtime Docker/Sail é PHP 8.4.
2. **Pest 4** substituiu PHPUnit 11 direto no `require-dev`. O PHPUnit 12 entra como dependência transitiva do Pest 4. Os 12 arquivos de teste do kit foram convertidos para o estilo Pest mantendo os 40 cenários (146 asserções) verdes. `tests/Pest.php` aplica `Tests\TestCase` em `Feature` e `Unit`.
3. **Testes independentes de manifest**: `tests/TestCase.php` chama `$this->withoutVite()` no `setUp()`. Validado com `public/build` removido antes de `php artisan test`; o build foi refeito depois para uso manual.
4. **PostgreSQL 18 no Compose**: o volume persistente `sail-pgsql` é montado em `/var/lib/postgresql` (mudança do PostgreSQL 18+, cujo `PGDATA` fica em `/var/lib/postgresql/18/docker`). O script `vendor/laravel/sail/database/pgsql/create-testing-database.sql` cria automaticamente o banco `testing` na inicialização do volume.
5. **Horizon em serviço próprio**: `compose.yaml` tem `laravel.test` (app), `horizon` (mesma imagem/build, comando `php artisan horizon`), `pgsql` (`postgres:18-alpine`), `redis` (`redis:alpine`), com healthchecks e `depends_on` por `condition: service_healthy`. Portas configuráveis por `APP_PORT`, `FORWARD_DB_PORT` e `FORWARD_REDIS_PORT`.
6. **Sessão em arquivo, cache e fila em Redis**: `.env.example` aprovado preservado com `SESSION_DRIVER=file`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_CLIENT=phpredis`, `DB_CONNECTION=pgsql`, `APP_TIMEZONE=America/Sao_Paulo` e `REIMBURSEMENT_SIMULATE_FAILURE=false`. A fila `redis` é obrigatória no fluxo de processamento futuro; `sync` fica restrito aos testes (`phpunit.xml`).
7. **`config/app.php` lê `APP_TIMEZONE`** (padrão `America/Sao_Paulo`), com `APP_LOCALE=pt_BR` e `APP_FAKER_LOCALE=pt_BR` vindos do `.env`.
8. **Code-splitting real no frontend**: páginas carregadas por `import.meta.glob('./pages/**/*.tsx')` (sem `eager`) e `manualChunks` no `vite.config.ts` separando `react-vendor` e `inertia-vendor`. Nenhum chunk individual passou de 500 kB no build validado (detalhes em `INSTALL.md`), sem aumentar `chunkSizeWarningLimit`.
9. **Ambiente local lerd versionado** via `.lerd.yaml` (`reembolsos.test`, PHP 8.4, Node 22, Laravel 12, serviços `postgres` + `redis`), mantendo `.lerd.local.yaml` pessoal fora do Git. O `.env.example` continua orientado ao Sail; o `.env` local do lerd não é versionado.
10. **CI em GitHub Actions** (`.github/workflows/tests.yml`) em push/PR com PostgreSQL 18 como service container, PHP 8.4 (extensões `pdo_pgsql`, `pgsql`, `redis`, `intl`, `bcmath`), Node 22, caches de Composer/npm e os passos de instalação, `.env`/`APP_KEY`, build, `types:check`, Pint e Pest.

## 2. Fluxo de uma requisição web

Contorno definido para as próximas issues (Controllers + Form Requests + Policy + Actions). Nesta issue existem apenas as rotas do starter kit (autenticação Fortify, dashboard e settings), que seguem o mesmo padrão Inertia (`Controller`/closure → `Inertia::render` → página React).

```mermaid
flowchart LR
    B["React 19 + Inertia 2<br/>(páginas em resources/js/pages)"] -->|"HTTP / Inertia request"| R["Router Laravel<br/>routes/web.php"]
    R --> M["Middleware web<br/>HandleInertiaRequests, auth, verified"]
    M --> C["Controller"]
    C --> FR["FormRequest<br/>validação server-side"]
    FR --> P["Policy<br/>autorização por usuário"]
    P --> A["Action<br/>SaveDraft / SubmitRequest / RetryRequest"]
    A --> E["Eloquent ORM<br/>models com HasUuids (UUIDv7)"]
    E --> DB[("PostgreSQL 18<br/>transações e constraints")]
    DB --> E
    E --> A
    A --> C
    C -->|"Inertia props + componente da página"| B
    B -.->|"chunk lazy por página"| CH["public/build/assets/*.js<br/>code-splitting + manualChunks"]
```

- As páginas React são resolvidas por `resolvePageComponent` com `import.meta.glob('./pages/**/*.tsx')`; cada página vira um chunk separado carregado sob demanda.
- Validação sempre no servidor (`FormRequest`), autorização por `Policy` e consultas restritas ao usuário autenticado (sem endpoints administrativos de usuários).
- Actions concentram os casos de uso; controllers ficam finos. Sem Repository/DTO/Services cerimoniais.

## 3. Processamento assíncrono (RF03/RF07)

Fluxo **planejado** para as próximas issues (Jobs, `ProcessRequest`, `ExpenseAnalyzer` e histórico de tentativas ainda não existem nesta base). A infraestrutura de fila Redis + Horizon já está pronta.

```mermaid
flowchart LR
    U["Usuário confirma<br/>solicitação no wizard"] --> SR["SubmitRequest<br/>(transação + UPDATE condicional)"]
    SR -->|"persiste status aguardando<br/>e dispatch()->afterCommit()"| Q[("Redis queue<br/>QUEUE_CONNECTION=redis")]
    SR -->|"resposta imediata"| U
    Q --> H["Horizon worker<br/>php artisan horizon"]
    H --> J["Job de processamento<br/>WithoutOverlapping + lockForUpdate"]
    J --> PR["Action ProcessRequest"]
    PR --> EA["ExpenseAnalyzer<br/>regras RF04 (app/Domain)"]
    EA -->|"aprova/reprova cada despesa<br/>com motivos"| PR
    PR -->|"persiste resultado, totais e<br/>ProcessingAttempt em transação"| DB[("PostgreSQL")]
    PR -->|"status processada"| ST["Solicitação consultável<br/>listagem/detalhes com polling"]
    J -.->|"falha técnica após N tentativas"| FL["failed(): status falha<br/>+ Log::error + histórico"]
    FL -.->|"RetryRequest manual<br/>(Policy retry)"| SR
```

Invariantes planejadas (registradas em `AGENTS.md` para as próximas issues):

- Dinheiro em centavos inteiros (`bigint` + `MoneyCast`), nunca `float`.
- Reprovação de despesa (RF04) é resultado de negócio e nunca altera o status para falha técnica; `failed` é exclusivo para erro técnico.
- Envio e reprocessamento atômicos, job idempotente, `WithoutOverlapping`, `lockForUpdate` em transação, `UNIQUE (reimbursement_request_id, attempt)` e histórico de tentativas.
- IDs públicos em UUIDv7 (`HasUuids` no Eloquent + `uuid` único no banco; `id` bigint interno não exposto).
- Testes de fila via worker/fila real, não apenas `Queue::fake()`/`handle()` manual.

## 4. Infraestrutura

```mermaid
flowchart TB
    subgraph DEV["Modo lerd (local preferido)"]
        BR1["Browser<br/>http://reembolsos.test"] --> NGINX["lerd nginx<br/>(domínio *.test)"]
        NGINX --> FPM["lerd-php84-fpm<br/>PHP 8.4 + Node 22<br/>shims php/composer/npm"]
        FPM --> PG1[("lerd-postgres<br/>127.0.0.1:5432<br/>bancos laravel + testing")]
        FPM --> R1[("lerd-redis<br/>127.0.0.1:6380 -> 6379")]
        FPM --> HZ1["php artisan horizon<br/>(terminal local ou worker)"]
        HZ1 --> R1
        HZ1 --> PG1
    end

    subgraph SAIL["Modo Sail / Docker Compose (reprodutível / CI)"]
        BR2["Browser<br/>APP_PORT (padrão 80)"] --> APP["laravel.test<br/>sail-8.4/app"]
        BR2 --> HZUI["/horizon (APP_ENV=local)"]
        APP --> HZS["horizon<br/>php artisan horizon"]
        APP --> PG2[("pgsql<br/>postgres:18-alpine<br/>volume sail-pgsql<br/>bancos laravel + testing")]
        APP --> R2[("redis<br/>redis:alpine<br/>volume sail-redis")]
        HZS --> PG2
        HZS --> R2
        HZUI --> HZS
    end

    subgraph CI["GitHub Actions (.github/workflows/tests.yml)"]
        GH["ubuntu-latest<br/>PHP 8.4 + Node 22"] --> PGSVC[("service postgres:18-alpine<br/>banco testing")]
        GH --> STEPS["composer install → .env/key → npm ci →<br/>npm run build → types:check → pint --test → pest"]
    end
```

### 4.1. Serviços do `compose.yaml`

| Serviço | Imagem / build | Porta publicada | Dependências / saúde |
| --- | --- | --- | --- |
| `laravel.test` | build `vendor/laravel/sail/runtimes/8.4`, `sail-8.4/app` | `${APP_PORT:-80}:80`, `${VITE_PORT:-5173}:5173` | aguarda `pgsql` e `redis` saudáveis |
| `horizon` | mesma build/imagem `sail-8.4/app`, comando `php artisan horizon` | — | aguarda `pgsql` e `redis` saudáveis; `restart: unless-stopped` |
| `pgsql` | `postgres:18-alpine` | `${FORWARD_DB_PORT:-5432}:5432` | healthcheck `pg_isready`; volume `sail-pgsql` em `/var/lib/postgresql`; init script cria `testing` |
| `redis` | `redis:alpine` | `${FORWARD_REDIS_PORT:-6379}:6379` | healthcheck `redis-cli ping`; volume `sail-redis` em `/data` |

### 4.2. Banco de dados e cache/sessão

- PostgreSQL 18 no Sail/CI; PostgreSQL do lerd no modo local. `phpunit.xml` fixa `DB_CONNECTION=pgsql`, `DB_DATABASE=testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array` e `QUEUE_CONNECTION=sync` nos testes, herdando host/credenciais do ambiente.
- Sessões em arquivo (`SESSION_DRIVER=file`) não usam a tabela `sessions` no fluxo; a migration base foi ajustada na issue 03 para `users.uuid` único e `sessions.user_id` `varchar(36)` nullable indexado (sem FK/`bigint`), conforme `.ai/rules/model.md`.
- Cache e fila em Redis (`phpredis`), monitorados pelo Horizon no ambiente local/Sail.

## 5. Modelo de dados (issue 03)

### 5.1. Diagrama ER

```mermaid
erDiagram
    users {
        bigint id PK "interno, não exposto"
        uuid uuid UK "chave Eloquent (UUIDv7)"
        string name
        string email UK
        timestamp email_verified_at "nullable"
        string password
        text two_factor_secret "nullable"
        text two_factor_recovery_codes "nullable"
        timestamp two_factor_confirmed_at "nullable"
        string remember_token "nullable"
        timestamp created_at
        timestamp updated_at
    }

    reimbursement_requests {
        bigint id PK "interno, não exposto"
        uuid uuid UK "chave Eloquent (UUIDv7)"
        uuid user_id FK "users.uuid, ON DELETE RESTRICT"
        string protocol UK "nullable; nulo em rascunho"
        string status "CHECK draft/pending/processing/processed/failed, default draft"
        string requester_name
        char cpf "CHECK 11 digitos numericos"
        string email
        string department
        text justification
        bigint total_requested_cents "default 0, CHECK >= 0"
        bigint total_approved_cents "default 0, CHECK >= 0"
        bigint total_rejected_cents "default 0, CHECK >= 0"
        int approved_count "default 0, CHECK >= 0"
        int rejected_count "default 0, CHECK >= 0"
        timestamp submitted_at "nullable"
        timestamp processed_at "nullable"
        timestamp created_at
        timestamp updated_at
    }

    expenses {
        bigint id PK "interno, não exposto"
        uuid uuid UK "chave Eloquent (UUIDv7)"
        uuid reimbursement_request_id FK "reimbursement_requests.uuid, ON DELETE CASCADE"
        string category "ExpenseCategory"
        string description
        date spent_on
        bigint amount_cents "CHECK > 0"
        string receipt_number
        text notes "nullable"
        string result "nullable; CHECK approved/rejected"
        jsonb rejection_reasons "nullable; array de RejectionReason"
        timestamp created_at
        timestamp updated_at
    }

    processing_attempts {
        bigint id PK "interno, não exposto"
        uuid uuid UK "chave Eloquent (UUIDv7)"
        uuid reimbursement_request_id FK "reimbursement_requests.uuid, ON DELETE CASCADE"
        int attempt "UNIQUE (reimbursement_request_id, attempt)"
        string status "CHECK running/succeeded/failed"
        timestamp started_at
        timestamp finished_at "nullable"
        text error "nullable"
        timestamp created_at
        timestamp updated_at
    }

    users ||--o{ reimbursement_requests : possui
    reimbursement_requests ||--o{ expenses : contem
    reimbursement_requests ||--o{ processing_attempts : registra
```

> A tabela `sessions` permanece do starter kit, sem relação/FK, com `user_id` `varchar(36)` nullable indexado (`SESSION_DRIVER=file`; sessões em arquivo). `password_reset_tokens`, `cache*` e `jobs*` não fazem parte do domínio de reembolsos.

### 5.2. Identidade, UUID e foreign keys

- `User`, `ReimbursementRequest`, `Expense` e `ProcessingAttempt` usam `Illuminate\Database\Eloquent\Concerns\HasUuids` (UUIDv7, `Str::uuid7()`), com `$primaryKey = 'uuid'`, `$keyType = 'string'`, `$incrementing = false` e `$hidden = ['id']`. O `id` bigint autoincremento existe apenas como chave interna do banco (não é exposto em JSON/props, rotas ou validações).
- Como `HasUuids` não usa insert com retorno de ID, o `id` interno não vem preenchido no `create()`; quando necessário, é obtido com `refresh()`.
- Rotas, `getKey()`, `route key`, validações `exists:...,uuid` e relações usam `uuid`. FKs são colunas `uuid` declaradas explicitamente referenciando `*.uuid` (nunca `foreignId()`/`constrained()` para `id`).
- `users.uuid` é único; `users` mantém `$fillable = [name, email, password]`.
- `sessions.user_id` é `string(36)` nullable indexado; `sessions` continua sem FK.

```text
users.uuid (UNIQUE)
  ├── RESTRICT ── reimbursement_requests.user_id
  │                 ├── CASCADE ── expenses.reimbursement_request_id
  │                 └── CASCADE ── processing_attempts.reimbursement_request_id
  └── (sem FK) sessions.user_id varchar(36) nullable index
```

### 5.3. Enums de domínio

Todos os enums são backed strings em `app/Enums` com valores estáveis em inglês e `label()` em pt-BR:

| Enum | Valores estáveis | Labels pt-BR |
| --- | --- | --- |
| `RequestStatus` | `draft`, `pending`, `processing`, `processed`, `failed` | Rascunho, Aguardando processamento, Processando, Processada, Falha |
| `ExpenseCategory` | `food`, `transport`, `lodging`, `fuel`, `office_supplies`, `other` | Alimentação, Transporte, Hospedagem, Combustível, Material de escritório, Outros |
| `ExpenseResult` | `approved`, `rejected` | Aprovada, Reprovada |
| `RejectionReason` | `amount_above_limit`, `date_after_processing`, `duplicate_receipt` | Valor acima de R$ 500,00; Data posterior à data do processamento; Comprovante repetido na solicitação |
| `AttemptStatus` | `running`, `succeeded`, `failed` | Em andamento, Concluída, Falhou |

### 5.4. `MoneyCast`

- `app/Casts/MoneyCast.php` implementa `CastsAttributes` e converte texto monetário brasileiro ↔ centavos inteiros (`bigint`) sem usar `float` em nenhuma etapa.
- `MoneyCast::parse()` aceita `"150,00"`, `"1.234,56"`, `"1234"`, `"150,5"`, prefixo `R$`/`r$` com espaços, sinal `+`/`-` opcional, e rejeita formato americano, agrupamento inválido, mais de duas casas decimais, texto vazio/não numérico, tipos inválidos e valores que estouram `PHP_INT_MAX`/`bigint` (`InvalidArgumentException`). A conversão usa apenas strings/int.
- `MoneyCast::format()` é o inverso: formata em padrão brasileiro sem prefixo `R$` (ex.: `123456 → "1.234,56"`, `-70000 → "-700,00"`).
- Aplicações:
  - `Expense`: cast `amount` (virtual) sobre `amount_cents`; `$fillable` inclui `amount` (nunca `amount_cents`) e `$appends` expõe `amount`.
  - `ReimbursementRequest`: casts virtuais `total_requested`, `total_approved`, `total_rejected` sobre `*_cents`; `$appends` expõe os três formatos. Escritas via cast também atualizam a coluna `*_cents`.

### 5.5. Integridade, constraints e índices

| Tabela | Checks/UNIQUE | FKs | Índices |
| --- | --- | --- | --- |
| `users` | `uuid` único | — | `uuid` (unique) |
| `sessions` | — | — | `user_id` (varchar 36) |
| `reimbursement_requests` | `protocol` único (nulo em rascunho); `cpf ~ '^[0-9]{11}$'`; `status IN ('draft','pending','processing','processed','failed')`; totais e contagens `>= 0` | `user_id → users.uuid` `ON DELETE RESTRICT` | `(user_id, status, created_at)`; `protocol` unique; `uuid` unique |
| `expenses` | `amount_cents > 0`; `result IS NULL OR result IN ('approved','rejected')` | `reimbursement_request_id → reimbursement_requests.uuid` `ON DELETE CASCADE` | `reimbursement_request_id`; `result`; `uuid` unique |
| `processing_attempts` | `status IN ('running','succeeded','failed')`; `UNIQUE (reimbursement_request_id, attempt)` | `reimbursement_request_id → reimbursement_requests.uuid` `ON DELETE CASCADE` | `reimbursement_request_id`; unique composto; `uuid` unique |

- As constraints de CHECK são criadas via `DB::statement` específico de PostgreSQL nas migrations `2026_12_19_000001` a `000003`.
- `expenses.rejection_reasons` é `jsonb` nullable e usa `AsEnumCollection::of(RejectionReason::class)` no model.
- `processing_attempts` mantém `created_at`/`updated_at` além de `started_at`/`finished_at`.

### 5.6. Models, fillable e casts

| Model | `$fillable` (mass assignment permitido) | Casts principais | Relações |
| --- | --- | --- | --- |
| `User` | `name`, `email`, `password` | `email_verified_at`/`two_factor_confirmed_at` datetime, `password` hashed | `reimbursementRequests(): HasMany` |
| `ReimbursementRequest` | `requester_name`, `cpf`, `email`, `department`, `justification` | `status` → `RequestStatus`; totais/contagens int; `total_*` → `MoneyCast`; `submitted_at`/`processed_at` datetime | `user(): BelongsTo`, `expenses(): HasMany`, `processingAttempts(): HasMany` |
| `Expense` | `category`, `description`, `spent_on`, `amount`, `receipt_number`, `notes` | `category` → `ExpenseCategory`; `spent_on` date; `amount_cents` int; `amount` → `MoneyCast`; `result` → `ExpenseResult`; `rejection_reasons` → `AsEnumCollection(RejectionReason)` | `reimbursementRequest(): BelongsTo` |
| `ProcessingAttempt` | `attempt`, `status`, `started_at`, `finished_at`, `error` | `attempt` int; `status` → `AttemptStatus`; datas datetime | `reimbursementRequest(): BelongsTo` |

- `status`, `protocol`, totais/contagens, datas de submissão/processamento e FKs (`user_id`, `reimbursement_request_id`) **nunca** são fillable; seeders/factories usam `forceFill`/mass assignment desguardado controlado. `result`, `rejection_reasons` e `amount_cents` também não são fillable em `Expense`.
- `ReimbursementRequest::$attributes['status'] = 'draft'` reflete o default `draft` do banco mesmo sem `refresh()`.

### 5.7. Factories e seeders

- `ReimbursementRequestFactory` (estados `draft`, `pending`, `processing`, `processed`, `failed`, `forUser`), `ExpenseFactory` (`approved`, `rejected`, `ofCategory`) e `ProcessingAttemptFactory` (`running`, `succeeded`, `failed`, `withAttempt`) usam UUID/FKs gerados por model e valores monetários em centavos inteiros (sem float). `UserFactory` do kit passou a criar usuários com UUID via `HasUuids`.
- `DemoUserSeeder` (idempotente por e-mail) cria usuários fictícios verificados:
  - `demo@example.com` / `password` — Maria Fernanda Lima;
  - `outro@example.com` / `password` — João Pedro Almeida.
- `ReimbursementRequestSeeder` (idempotente por chave natural: `protocol` quando existe, ou `user_id` + snapshot/justificativa nos rascunhos; despesas por descrição; tentativas por `(request, attempt)`) cria dados coerentes por usuário:
  - demo: rascunho incompleto (0 despesas), rascunho completo (2 despesas), processada com o exemplo do README (`REQ-2026-0001`: 150+250+700+250 → solicitado 1.350,00, aprovado 650,00, reprovado 700,00, 3 aprovadas/1 reprovada), processada com os 3 motivos de reprovação (`REQ-2026-0002`: valor acima do limite, data posterior ao processamento, comprovante repetido em duas despesas), falha com 3 tentativas (`REQ-2026-0003`);
  - outro: solicitação processada (`REQ-2026-0004`) e rascunho incompleto, provando isolamento entre usuários.
- `DatabaseSeeder` chama `DemoUserSeeder` e `ReimbursementRequestSeeder`. Executar `php artisan db:seed` repetidamente não duplica registros (7 solicitações, 13 despesas, 6 tentativas, 2 usuários).

### 5.8. Decisões desta issue

1. **Migrations base de `users`/`sessions` ajustadas diretamente** (projeto ainda não implantado): `users.uuid` único e `sessions.user_id varchar(36)` nullable indexado. Instalações novas já nascem corretas; bancos locais/volumes antigos exigem `migrate:fresh --seed` (documentado no `INSTALL.md`).
2. **UUID no banco como coluna `uuid`** (tipo nativo PostgreSQL) além de `id` bigint interno; FKs referenciam `*.uuid` explicitamente, com `RESTRICT` no usuário e `CASCADE` nas despesas/tentativas.
3. **Integridade crítica no banco via CHECK/UNIQUE/FK** em vez de confiar apenas no Eloquent: CPF com 11 dígitos, `amount_cents > 0`, totais/contagens não negativos, status/resultado permitidos, protocolo único e `UNIQUE (reimbursement_request_id, attempt)`.
4. **Dinheiro sempre em centavos inteiros** (`bigint`/`jsonb` sem float), com `MoneyCast` validando na fronteira de entrada e formatando na saída.

## 6. Estrutura de pastas relevante

```text
app/
  Actions/Fortify/          # ações do starter kit (criação/reset de usuário)
  Casts/MoneyCast.php       # texto BR ↔ centavos inteiros (sem float)
  Enums/                    # RequestStatus, ExpenseCategory, ExpenseResult, RejectionReason, AttemptStatus
  Http/Controllers/         # controllers (settings no starter kit; domínio nas próximas issues)
  Http/Middleware/          # HandleAppearance, HandleInertiaRequests
  Http/Requests/Settings/   # Form Requests do starter kit
  Models/                   # User, ReimbursementRequest, Expense, ProcessingAttempt (HasUuids)
  Providers/                # App, Fortify e Horizon
config/
  horizon.php               # configuração publicada do Horizon
database/
  factories/                # User, ReimbursementRequest, Expense, ProcessingAttempt
  migrations/               # base do starter kit (users/sessions ajustados) + domínio (requests, expenses, attempts)
  seeders/                  # DatabaseSeeder, DemoUserSeeder, ReimbursementRequestSeeder
resources/
  js/app.tsx                # entrada Inertia + import.meta.glob lazy das páginas
  js/pages/**               # páginas React (Inertia)
  js/components/**          # componentes shadcn/ui e shared
  css/app.css               # Tailwind 4
tests/
  Pest.php                  # configuração Pest (Feature/Unit estendem Tests\TestCase)
  TestCase.php              # withoutVite() + helper Fortify
  Unit/                     # Example, EnumsTest, MoneyCastTest
  Feature/                  # suíte base, Database/ConstraintsTest, Models/ModelsTest, ReimbursementRequestSeederTest
.github/workflows/tests.yml # CI (PostgreSQL 18, PHP 8.4, Node 22)
compose.yaml                # Sail: app, horizon, pgsql 18, redis + healthchecks
.lerd.yaml                  # site local lerd (reembolsos.test, PHP 8.4, Node 22)
INSTALL.md / ARQUITETURA.md # documentação
```

## 7. Fora do escopo desta issue (próximas issues)

- Regras de validação `Cpf`/`Money`, Actions (`SaveDraft`, `SubmitRequest`, `ProcessRequest`, `RetryRequest`), Policy de reembolso e controllers/rotas de negócio.
- Wizard de 3 etapas (salvar/retomar rascunho, revisão e envio), listagem com filtros/paginação/polling, detalhes e ação de reprocessar.
- Job de processamento, worker/Horizon do fluxo de reembolso, `ExpenseAnalyzer` (RF04), envio/retry atômicos e simulação de falha técnica (`REIMBURSEMENT_SIMULATE_FAILURE`).
- Testes de domínio/IDOR/concorrência, testes de fila via worker real, frontend de reembolso e E2E com Pest Browser.
