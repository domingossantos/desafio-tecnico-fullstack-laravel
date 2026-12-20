# ARQUITETURA.md — Sistema de Solicitação e Processamento de Reembolsos

> Documento atualizado no estado final do projeto, consolidando as issues `[01] Infra base`, `[03] Modelo de dados`, `[05] Domínio puro`, `[07] Policy pt_BR/timezone`, `[08] Padrão visual`, `[10] Núcleo backend`, `[12] Fluxo HTTP/Inertia` e `[14] E2E`, além dos ajustes finais integrados em `feature/solucao-desafio` (painel real, login/redirect da raiz, wizard com salvamento automático e retomada `?step=1|2|3`, validação da etapa 3, guard de simulação fora de produção, seeders ampliados, `failed()` encerrando tentativa `running`, teste real de concorrência com dois workers e documentação consolidada).
> A aplicação contém a base do starter kit oficial Laravel 12 + React/Inertia (autenticação, dashboard real e settings), a infraestrutura PostgreSQL/Redis/Horizon, o ambiente local lerd, o build com code-splitting, a suíte Pest 4 (Unit/Feature) e E2E (Pest Browser/Playwright Chromium), a CI, a camada de dados do domínio de reembolsos, as regras puras de validação/RF04, a Policy de solicitação, a localização pt_BR/timezone, o **núcleo backend** de validação/aplicação/fila e o **fluxo HTTP/Inertia completo** de solicitações.
> Estado do repositório nesta entrega: todos os recursos consolidados na branch `feature/solucao-desafio` (HEAD atual), com o CI `tests` do GitHub Actions configurado e verde; a entrega final será avaliada pelo PR aberto de `skay1994:feature/solucao-desafio` para `domingossantos/desafio-tecnico-fullstack-laravel:main` (mantido aberto, sem merge no upstream). Os diagramas e seções abaixo descrevem o estado implementado; decisões, rastreabilidade RF01–RF07, validação final e limitações conhecidas estão nas seções 12 e 13.

## 1. Stack e decisões travadas

| Camada | Tecnologia |
| --- | --- |
| Backend | PHP 8.4 no ambiente (`"php": "^8.3"` no `composer.json`), Laravel 12 (`laravel/framework ^12.0`; lock `v12.77.0`) |
| Frontend | React 19 + Inertia 2 + TypeScript + Tailwind CSS 4 + shadcn/ui + Wayfinder, Vite 7 |
| Autenticação | Laravel Fortify (`laravel/fortify ^1.30`; lock `1.45.0`), starter kit oficial `laravel/react-starter-kit` no commit `8f79a71dd98d81eb5c2f409f3426331cc0d30ded` |
| Banco | PostgreSQL 18 no Sail/CI (`postgres:18-alpine`); PostgreSQL do lerd no modo local |
| Fila / cache | Redis (`CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`) + Laravel Horizon 5 (`5.52.0`); sessões em arquivo (`SESSION_DRIVER=file`) |
| Testes | Pest 4.7.8 (`pestphp/pest` `^4.0`), `pestphp/pest-plugin-laravel` 4.1.0, banco PostgreSQL `testing`; E2E com `pestphp/pest-plugin-browser` 4.3.1 (`^4.3`) + Playwright `1.59.1` (Chromium) |
| Qualidade | Laravel Pint, `tsc --noEmit` (`npm run types:check`), Vite build, GitHub Actions |
| Ambientes | lerd local (`.lerd.yaml` versionado, domínio `*.test`, PHP 8.4/Node 22) e Sail/Docker Compose (reprodutível/CI) |

### Decisões da issue 01 — infra base

1. **Starter kit fixado no último commit Laravel 12** (`8f79a71d…`) em vez de `laravel new`, que hoje instalaria Laravel 13. O `composer.json` mantém `laravel/framework ^12.0` e exige `php ^8.3`; o runtime Docker/Sail é PHP 8.4.
2. **Pest 4** substituiu PHPUnit 11 direto no `require-dev`. O PHPUnit 12 entra como dependência transitiva do Pest 4. Os 12 arquivos de teste do kit foram convertidos para o estilo Pest mantendo os 40 cenários (146 asserções) verdes. `tests/Pest.php` aplica `Tests\TestCase` em `Feature` e `Unit`.
3. **Testes independentes de manifest**: `tests/TestCase.php` chama `$this->withoutVite()` no `setUp()`. Validado com `public/build` removido antes de `php artisan test`; o build foi refeito depois para uso manual.
4. **PostgreSQL 18 no Compose**: o volume persistente `sail-pgsql` é montado em `/var/lib/postgresql` (mudança do PostgreSQL 18+, cujo `PGDATA` fica em `/var/lib/postgresql/18/docker`). O script `vendor/laravel/sail/database/pgsql/create-testing-database.sql` cria automaticamente o banco `testing` na inicialização do volume.
5. **Horizon em serviço próprio**: `compose.yaml` tem `laravel.test` (app), `horizon` (mesma imagem/build, comando `php artisan horizon`), `pgsql` (`postgres:18-alpine`), `redis` (`redis:alpine`), com healthchecks e `depends_on` por `condition: service_healthy`. Portas configuráveis por `APP_PORT`, `FORWARD_DB_PORT` e `FORWARD_REDIS_PORT`.
6. **Sessão em arquivo, cache e fila em Redis**: `.env.example` aprovado preservado com `SESSION_DRIVER=file`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `REDIS_CLIENT=phpredis`, `DB_CONNECTION=pgsql`, `APP_TIMEZONE=America/Sao_Paulo` e `REIMBURSEMENT_SIMULATE_FAILURE=false`. A fila `redis` é a configuração de runtime do fluxo de processamento (Redis + Horizon); `sync` fica restrito ao default dos testes (`phpunit.xml`) e os testes de processamento sobrescrevem para `database` com worker real.
7. **`config/app.php` lê `APP_TIMEZONE`** (padrão `America/Sao_Paulo`), com `APP_LOCALE=pt_BR` e `APP_FAKER_LOCALE=pt_BR` vindos do `.env`.
8. **Code-splitting real no frontend**: páginas carregadas por `import.meta.glob('./pages/**/*.tsx')` (sem `eager`) e `manualChunks` no `vite.config.ts` separando `react-vendor` e `inertia-vendor`. Nenhum chunk individual passou de 500 kB no build validado (detalhes em `INSTALL.md`), sem aumentar `chunkSizeWarningLimit`.
9. **Ambiente local lerd versionado** via `.lerd.yaml` (`reembolsos.test`, PHP 8.4, Node 22, Laravel 12, serviços `postgres` + `redis`), mantendo `.lerd.local.yaml` pessoal fora do Git. O `.env.example` continua orientado ao Sail; o `.env` local do lerd não é versionado.
10. **CI em GitHub Actions** (`.github/workflows/tests.yml`) em push/PR, runner `ubuntu-24.04`, `timeout-minutes: 20`, `permissions: contents: read` e `concurrency` com `cancel-in-progress: true`, com PostgreSQL 18 como service container, PHP 8.4 (extensões `pdo_pgsql`, `pgsql`, `redis`, `intl`, `bcmath` e `sockets`), Node `22.22.2`, caches de Composer/npm e os passos de instalação, `.env`/`APP_KEY`, build, `types:check`, Vitest, Pint, Pest e Chromium/E2E.

## 2. Fluxo de uma requisição web

Fluxo implementado na issue 12 (seção 10): rotas autenticadas/verificadas em `routes/web.php` → `ReimbursementRequestController` (métodos finos) → Form Requests (`SaveDraftRequest`/`SubmitRequestRequest`) e Policy (middleware `can:*` + `Gate::authorize`) → Actions (`SaveDraft`/`SubmitRequest`/`ProcessRequest`/`RetryRequest`) → Eloquent/PostgreSQL, com resposta Inertia (`Inertia::render`) para as páginas React do wizard, listagem e detalhes. A fila segue o fluxo da seção 3; o polling condicional nas telas consulta apenas props específicas via `router.reload`.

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

Fluxo implementado nas issues 10/12: `SubmitRequest`/`RetryRequest` persistem o status e despacham `ProcessReimbursementRequest` com `afterCommit()`; o worker executa `ProcessRequest` com `lockForUpdate`, registra `ProcessingAttempt` e persiste a análise RF04 do `ExpenseAnalyzer` puro (seção 6). A infraestrutura de fila Redis + Horizon é o runtime configurado; a simulação de falha só é honrada fora de produção (`! app()->isProduction()`); os testes de processamento usam `QUEUE_CONNECTION=database` com worker real, incluindo dois workers concorrentes (`ProcessingConcurrencyTest`).

```mermaid
flowchart LR
    U["Usuário confirma<br/>solicitação no wizard"] --> SR["SubmitRequest<br/>(transação + lockForUpdate +<br/>UPDATE condicional draft→pending)"]
    SR -->|"dispatch()->afterCommit()"| Q[("Fila<br/>database em testes /<br/>Redis + Horizon em runtime")]
    SR -->|"resposta imediata"| U
    Q --> H["Worker<br/>php artisan horizon / queue:work"]
    H --> J["ProcessReimbursementRequest<br/>WithoutOverlapping + tries/backoff<br/>failed() seguro"]
    J --> PR["ProcessRequest<br/>lockForUpdate + ProcessingAttempt"]
    PR --> EA["ExpenseAnalyzer<br/>regras RF04 (app/Domain puro)"]
    EA -->|"aprova/reprova cada despesa<br/>com motivos"| PR
    PR -->|"persiste resultado, totais, contagens e<br/>tentativa em transação"| DB[("PostgreSQL")]
    PR -->|"status processed"| ST["Solicitação consultável<br/>(listagem/detalhes com polling)"]
    PR -.->|"exceção técnica: tentativa failed<br/>e relança para retry do Job"| J
    J -.->|"tentativas esgotadas: failed() marca status failed<br/>+ Log::error + histórico preservado"| FL["status failed"]
    FL -.->|"RetryRequest UPDATE condicional failed→pending<br/>+ dispatch()->afterCommit()"| Q
```

Invariantes implementadas (registradas em `AGENTS.md`/seção 9):

- Dinheiro em centavos inteiros (`bigint` + `MoneyCast`), nunca `float`.
- Reprovação de despesa (RF04) é resultado de negócio e nunca altera o status para falha técnica; `failed` é exclusivo para erro técnico.
- Envio e reprocessamento atômicos, job idempotente, `WithoutOverlapping`, `lockForUpdate` em transação, `UNIQUE (reimbursement_request_id, attempt)` e histórico de tentativas.
- IDs públicos em UUIDv7 (`HasUuids` no Eloquent + `uuid` único no banco; `id` bigint interno não exposto).
- Testes de fila via worker/fila real (`QUEUE_CONNECTION=database` + `queue:work`), não apenas `Queue::fake()`/`handle()` manual.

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
        GH["ubuntu-24.04 (20 min)<br/>PHP 8.4 + Node 22.22.2"] --> PGSVC[("service postgres:18-alpine<br/>banco testing")]
        GH --> STEPS["composer install → .env/key → npm ci →<br/>npm run build → types:check → unit → pint --test → pest (Unit,Feature) →<br/>npx playwright install --with-deps chromium → pest --testsuite=Browser"]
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
- `ReimbursementRequestSeeder` (idempotente por chave natural: `protocol` quando existe, ou `user_id` + snapshot/justificativa nos rascunhos; despesas por descrição; tentativas por `(request, attempt)`) cria 15 solicitações para cada usuário demo — **3 em cada `RequestStatus`** (`draft`, `pending`, `processing`, `processed`, `failed`) — com protocolos únicos `REQ-2026-0001`..`REQ-2026-0024` (rascunhos sem protocolo), datas `created_at`/`updated_at` variadas entre novembro e dezembro de 2026 (cada situação de cada usuário tem cenários nos dois meses), `submitted_at`/`processed_at` coerentes com `created_at` e despesas/totais/contagens em centavos:
  - demo (`demo@example.com`): 3 rascunhos (incompleto com 0 despesas, completo com 2 despesas e adicional com 1), 3 pendentes (`REQ-2026-0005`..`0007`, despesas sem resultado), 3 em processamento (`REQ-2026-0008`..`0010`, tentativa `running` e despesas sem resultado), 3 processadas (`REQ-2026-0001` com o exemplo do README — 150+250+700+250 → solicitado 1.350,00, aprovado 650,00, reprovado 700,00, 3 aprovadas/1 reprovada; `REQ-2026-0002` com os 3 motivos de reprovação; `REQ-2026-0011` com aprovadas e uma reprovada por valor) e 3 em falha (`REQ-2026-0003`, `0012` e `0013`, cada uma com 3 tentativas `failed` com erro e despesas sem resultado);
  - outro (`outro@example.com`): 3 rascunhos, 3 pendentes (`REQ-2026-0014`..`0016`), 3 em processamento (`REQ-2026-0017`..`0019`), 3 processadas (`REQ-2026-0004`, `0020` e `0021`, com resultados/motivos/totais coerentes) e 3 em falha (`REQ-2026-0022`..`0024`, com 3 tentativas cada), provando isolamento entre usuários.
- `DatabaseSeeder` chama `DemoUserSeeder` e `ReimbursementRequestSeeder`. Executar `php artisan db:seed` repetidamente não duplica registros (2 usuários, 30 solicitações — 24 com protocolo e 6 rascunhos —, 53 despesas e 30 tentativas: 6 `succeeded`, 6 `running` e 18 `failed`). Os cenários permitem exercitar filtros de situação e período (`from`/`to`) na listagem, com ao menos 3 resultados por situação para cada usuário e cenários em novembro e dezembro de 2026.

### 5.8. Decisões desta issue

1. **Migrations base de `users`/`sessions` ajustadas diretamente** (projeto ainda não implantado): `users.uuid` único e `sessions.user_id varchar(36)` nullable indexado. Instalações novas já nascem corretas; bancos locais/volumes antigos exigem `migrate:fresh --seed` (documentado no `INSTALL.md`).
2. **UUID no banco como coluna `uuid`** (tipo nativo PostgreSQL) além de `id` bigint interno; FKs referenciam `*.uuid` explicitamente, com `RESTRICT` no usuário e `CASCADE` nas despesas/tentativas.
3. **Integridade crítica no banco via CHECK/UNIQUE/FK** em vez de confiar apenas no Eloquent: CPF com 11 dígitos, `amount_cents > 0`, totais/contagens não negativos, status/resultado permitidos, protocolo único e `UNIQUE (reimbursement_request_id, attempt)`.
4. **Dinheiro sempre em centavos inteiros** (`bigint`/`jsonb` sem float), com `MoneyCast` validando na fronteira de entrada e formatando na saída.

## 6. Regras puras e validação (issue 05)

Esta issue entregou as regras puras de validação e análise de despesas (RF04), sem acesso ao banco, sem efeitos colaterais e sem `float`. As Actions, Form Requests do wizard, Job/Horizon e telas foram entregues nas issues 10 (seção 9), 12 (seção 10) e nos ajustes finais (seção 13); a Policy de `ReimbursementRequest` foi entregue na issue 07 (seção 8).

### 6.1. Validação de CPF com `laravellegends/pt-br-validator`

- Dependência `laravellegends/pt-br-validator:^12.0` (lock em `12.2.0`), com suporte declarado a Laravel 12; o provider `LaravelLegends\PtBrValidator\ValidatorProvider` é auto-descoberto pelo Composer e registra a regra `cpf` (e demais regras brasileiras) no validador.
- A validação usa **somente a regra oficial da biblioteca** `LaravelLegends\PtBrValidator\Rules\Cpf`, via string `'cpf'` ou instância `new Cpf`. Não existe `App\Rules\Cpf` nem reimplementação do cálculo de dígitos verificadores.
- A regra oficial remove caracteres não numéricos (`preg_replace('/\D/', '', ...)`) antes de calcular os dígitos, então aceita `529.982.247-25` e `52998224725` quando usada isoladamente. Nos Form Requests do wizard o formato mascarado `###.###.###-##` é obrigatório (a UI aplica a máscara durante a digitação e valida o formato antes da regra numérica); para impedir letras/símbolos extras, valores sem máscara e tipos não-string, o ponto de uso combina formato estrito + regra da biblioteca:
  ```php
  ['bail', 'required', 'string', 'regex:/^\d{3}\.\d{3}\.\d{3}-\d{2}$/D', 'cpf']
  ```
  O `bail` interrompe antes da regra da biblioteca quando `string`/`regex` falham, evitando que valores como array cheguem ao `preg_replace` interno da biblioteca. O modificador `D` da regex garante que uma quebra de linha final (`\n`) não seja aceita pela âncora `$` (que, sem `D`/`\z`, casa antes de um newline final). Espaços nas bordas **não** são aceitos pelo formato estrito; se o formulário permitir espaços, normalizar (`trim`) antes de validar.
- Mensagem padrão da biblioteca preservada em pt-BR: `O campo :attribute não é um CPF válido.`
- Persistência: o banco continua guardando somente os 11 dígitos (`cpf ~ '^[0-9]{11}$'`), snapshot da solicitação; máscara é apenas de entrada/exibição no ponto de uso. CPFs em testes são fictícios e numericamente válidos.

### 6.2. Regra `Money`

- `app/Rules/Money.php` implementa `ValidationRule` e reutiliza `MoneyCast::parse` (nenhum parser duplicado), aceitando somente string no formato brasileiro (`"150,00"`, `"1.234,56"`, `"R$ 1.234,56"`, espaços nas bordas e prefixo `R$` opcional). Conversão sempre em centavos inteiros, sem `float`.
- Regras: valor estritamente positivo (zero/negativo reprovam), no máximo 2 casas decimais, limite máximo seguro `Money::MAX_CENTS = 100_000_000_000` centavos (`R$ 1.000.000.000,00`), folgado dentro do `bigint`. Acima do limite a mensagem é `O campo :attribute não pode ultrapassar R$ 1.000.000.000,00.`
- Rejeita `float`, inteiro PHP, array, booleano, nulo, vazio/espaços (a regra declara `public bool $implicit = true` para também rodar em vazios), texto inválido, formato americano, mais de 2 casas e valores acima do limite. Valores com ponto de milhar sem vírgula decimal (ex.: `10.999`) são rejeitados como formato inválido para evitar ambiguidade com decimal americano de três casas; o `MoneyCast` isolado continua aceitando `1.234` como milhar.
- Mensagens pt-BR testadas via `Validator::make`: `O campo :attribute deve estar no formato 1.234,56.`, `O campo :attribute deve ser maior que zero.` e a mensagem de limite acima.
- Os Form Requests do wizard acrescentam, depois de `Money` (com `bail`), a exigência do formato mascarado canônico `1.234,56` (`regex:/^(?:R\$\s*)?\d{1,3}(?:\.\d{3})*,\d{2}$/D`), preservando as mensagens de zero/negativo/limite da regra `Money`; `app/Rules/Money.php` não foi alterado.

### 6.3. Domínio puro — RF04

```mermaid
flowchart LR
    E["Despesas não persistidas<br/>(amount_cents, spent_on, receipt_number)"] --> A["ExpenseAnalyzer::analyze(iterable, DateTimeInterface)"]
    A --> N["Pré-cálculo de comprovantes<br/>preg_replace('/\\s+/u','') + mb_strtoupper"]
    N --> R{"Para cada despesa<br/>acumula todos os motivos"}
    R -->|"> 50.000 centavos"| M1["RejectionReason::AmountAboveLimit"]
    R -->|"dia spent_on > dia processedAt<br/>(Y-m-d em America/Sao_Paulo)"| M2["RejectionReason::DateAfterProcessing"]
    R -->|"comprovante normalizado repetido<br/>na mesma solicitação"| M3["RejectionReason::DuplicateReceipt"]
    R --> V["ExpenseVerdict<br/>(expense, ExpenseResult, reasons[])"]
    V --> AN["ExpenseAnalysis<br/>verdicts na ordem + totais/contagens em centavos"]
    AN --> T["totalRequestedCents = totalApprovedCents + totalRejectedCents<br/>approvedCount / rejectedCount"]
```

- `app/Domain/ExpenseVerdict.php` (`readonly`): referência à `Expense`, `ExpenseResult` (`Approved`/`Rejected`) e `list<RejectionReason>` em `$reasons`; `isApproved(): bool`.
- `app/Domain/ExpenseAnalysis.php` (`final readonly`): `$verdicts` (`list<ExpenseVerdict>`), `totalRequestedCents`, `totalApprovedCents`, `totalRejectedCents`, `approvedCount` e `rejectedCount`. Todos os valores são somados em centavos inteiros; `totalRequested = totalApproved + totalRejected`.
- `app/Domain/ExpenseAnalyzer.php`: `analyze(iterable $expenses, DateTimeInterface $processedAt): ExpenseAnalysis`.
  - **Valor**: reprova quando `amount_cents > 50_000` (estritamente maior que R$ 500,00); exatamente `50_000` é aprovado.
  - **Data**: compara o **dia de calendário** (`Y-m-d`, sem hora) de `spent_on` com o dia de `$processedAt` convertido para o fuso do app (`config('app.timezone')`, padrão `America/Sao_Paulo`) quando as datas são `DateTimeInterface`/Carbon. Mesmo dia e dias anteriores aprovam; dia posterior reprova. Horário tardio não muda a comparação.
  - **Comprovante duplicado**: normaliza cada `receipt_number` removendo todos os espaços (`preg_replace('/\s+/u', '', ...)`) e convertendo para maiúsculas (`mb_strtoupper(..., 'UTF-8')`). Se o valor normalizado aparece mais de uma vez na mesma solicitação, **todas** as ocorrências (inclusive a primeira) recebem `RejectionReason::DuplicateReceipt`.
  - **Múltiplos motivos**: sem short-circuit; todos os motivos aplicáveis são acumulados na ordem `AmountAboveLimit`, `DateAfterProcessing`, `DuplicateReceipt`. A despesa reprovada conta **uma única vez** em `rejectedCount`/`totalRejectedCents`.
  - **Aprovada**: somente quando `$reasons === []`, com `ExpenseResult::Approved`.
  - **Entrada e ordem**: aceita qualquer `iterable` (array, `Collection`, `LazyCollection`), materializa a lista uma vez preservando a ordem de saída; entrada vazia retorna totais/contagens 0 e `verdicts` vazio.
  - **Pureza**: não usa query/builder/save, não executa queries (validado com query log) e não altera os models recebidos (apenas lê `amount_cents`, `spent_on`, `receipt_number` e a referência; `isDirty()` permanece falso e atributos preservados).
- Exemplo do README coberto em teste: 150,00 + 250,00 + 700,00 + 250,00 → solicitado 1.350,00 (135000), aprovado 650,00 (65000), reprovado 700,00 (70000), 3 aprovadas / 1 reprovada (apenas a de 700,00 com `AmountAboveLimit`).

### 6.4. Decisões da issue 05

1. **CPF pela biblioteca oficial** (`pt-br-validator`), sem regra própria; o formato estrito é combinado no ponto de uso com `regex` + `bail` para rejeitar letras/símbolos e tipos inválidos sem alterar a regra oficial.
2. **`Money` como `ValidationRule` implícita** reutilizando `MoneyCast::parse`, com limite explícito de R$ 1.000.000.000,00 em centavos e mensagens pt-BR; nenhuma etapa usa `float`.
3. **Domínio RF04 isolado em `app/Domain`** com objetos somente leitura (`ExpenseVerdict`/`ExpenseAnalysis`) e analisador sem dependência de banco/HTTP, facilitando reuso pelo `ProcessRequest` e testes puros.
4. **Normalização de comprovantes e data por calendário** documentadas acima para garantir determinismo: espaços removidos + caixa alta; comparação apenas do dia `Y-m-d` no fuso do app, sem hora.

## 7. Estrutura de pastas relevante

```text
app/
  Actions/Fortify/          # ações do starter kit (criação/reset de usuário)
  Actions/ReimbursementRequests/ # SaveDraft, SubmitRequest, ProcessRequest, RetryRequest
  Casts/MoneyCast.php       # texto BR ↔ centavos inteiros (sem float)
  Domain/                   # ExpenseAnalyzer, ExpenseVerdict, ExpenseAnalysis (RF04 puro)
  Enums/                    # RequestStatus, ExpenseCategory, ExpenseResult, RejectionReason, AttemptStatus
  Http/Controllers/         # DashboardController, ReimbursementRequestController e settings do starter kit
  Http/Middleware/          # HandleAppearance, HandleInertiaRequests
  Http/Requests/ReimbursementRequests/ # SaveDraftRequest, SubmitRequestRequest
  Http/Requests/Settings/   # Form Requests do starter kit
  Jobs/ProcessReimbursementRequest.php # Job ShouldQueue (UUID, WithoutOverlapping, tries/backoff, failed() encerrando running)
  Models/                   # User, ReimbursementRequest, Expense, ProcessingAttempt (HasUuids)
  Policies/                 # ReimbursementRequestPolicy (view/update/submit/retry por dono × status)
  Providers/                # App, Fortify e Horizon
  Rules/Money.php           # regra de valor monetário brasileiro positivo (reutiliza MoneyCast::parse)
config/
  app.php                   # defaults pt_BR/en/pt_BR e timezone America/Sao_Paulo via env
  fortify.php               # features do Fortify e redirects.logout = /login
  horizon.php               # configuração publicada do Horizon
  reimbursement.php         # simulate_failure, job_tries e job_backoff
lang/
  pt_BR/                    # auth, passwords, pagination, validation e attributes em pt-BR
database/
  factories/                # User, ReimbursementRequest, Expense, ProcessingAttempt
  migrations/               # base do starter kit (users/sessions ajustados) + domínio (requests, expenses, attempts, jobs)
  seeders/                  # DatabaseSeeder, DemoUserSeeder, ReimbursementRequestSeeder
resources/
  js/app.tsx                # entrada Inertia + import.meta.glob lazy das páginas
  js/pages/**               # páginas React (Inertia) em pt-BR, incluindo dashboard, auth/login e reimbursement-requests/{index,form,show}.tsx
  js/components/**          # shadcn/ui e compartilhados (PageHeader, SectionCard, StatCard, StatusBadge, MoneyText, StepIndicator, EmptyState, PollingIndicator, FlashMessage, ErrorPage)
  js/hooks/use-conditional-polling.ts # polling condicional com pausa em document.hidden
  js/hooks/use-current-url.ts # estado ativo exato/pai da navegação
  js/lib/reimbursement.ts   # helpers puros de formulário/validação/formatação/moeda em centavos
  js/lib/auth.ts            # validateLogin client-side acessível
  css/app.css               # Tailwind 4 e tokens de tema (dark padrão)
tests/
  Pest.php                  # Pest: Feature/Unit→TestCase; Browser→BrowserTestCase + Configuration Chromium/dark
  TestCase.php              # withoutVite() + helper Fortify (suítes Unit/Feature)
  BrowserTestCase.php       # E2E sem withoutVite, fila database e SSR desabilitado
  Unit/                     # Example, EnumsTest, MoneyCastTest, CpfValidationTest, MoneyTest
  Unit/Domain/              # ExpenseAnalyzerTest
  Feature/                  # suíte base, DashboardTest, ErrorPageTest, Database/ConstraintsTest, Models/ModelsTest, ReimbursementRequestSeederTest
  Feature/Policies/         # ReimbursementRequestPolicyTest (matriz dono × status)
  Feature/ReimbursementRequests/ # FormRequestsTest, SaveDraftTest, SubmitRequestTest, ProcessingJobTest, RetryRequestTest, ProcessingConcurrencyTest, HttpFlowTest
  Feature/LocalizationTest.php # defaults pt_BR/timezone, validador e fluxos Fortify
  Browser/                  # E2E Chromium: AuthAndAccess, Wizard, ListFiltersPolling, DetailsAndRetry, ErrorsAndResponsive
docs/DESIGN_SYSTEM.md       # design system, tema escuro e acessibilidade
.github/workflows/tests.yml # CI (ubuntu-24.04, PostgreSQL 18, PHP 8.4, Node 22.22.2, Chromium/E2E)
compose.yaml                # Sail: app, horizon, pgsql 18, redis + healthchecks
.lerd.yaml                  # site local lerd (reembolsos.test, PHP 8.4, Node 22)
INSTALL.md / ARQUITETURA.md # documentação
```

## 8. Autorização (Policy) e localização pt_BR (issue 07)

### 8.1. `ReimbursementRequestPolicy`

`app/Policies/ReimbursementRequestPolicy.php` autoriza `App\Models\ReimbursementRequest` com exatamente quatro habilidades explícitas, comparando o dono pelo UUID (`$request->user_id === $user->getKey()`) e o status castado para `RequestStatus`:

| Habilidade | Dono `draft` | Dono `pending` | Dono `processing` | Dono `processed` | Dono `failed` | Outro usuário (qualquer status) | Convidado |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `view` | ✅ | ✅ | ✅ | ✅ | ✅ | ❌ | ❌ |
| `update` | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `submit` | ✅ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| `retry` | ❌ | ❌ | ❌ | ❌ | ✅ | ❌ | ❌ |

- **Auto-discovery**: o Laravel resolve `App\Models\ReimbursementRequest` → `App\Policies\ReimbursementRequestPolicy` pelo `Gate`, sem registro manual de Gate nem traits/Policy genérica. Confirmado em `tests/Feature/Policies/ReimbursementRequestPolicyTest.php` com `Gate::forUser($dono)->allows(...)`, `Gate::forUser($outro)->denies(...)` e `Gate::allows(...)` para convidados, cobrindo os cinco status.
- **Sem N+1**: a verificação usa apenas o atributo `user_id` já carregado na solicitação e a chave UUID do usuário autenticado; não consulta relações.
- **Escopo**: as rotas de reembolso usam middleware `can:update,reimbursementRequest`/`can:submit,...`/`can:view,...`/`can:retry,...` (além de `Gate::authorize` nos controllers/actions), garantindo 403 antes de validação/IDOR; nenhum endpoint de usuários/departamentos é exposto.

### 8.2. Localização backend e timezone

- `config/app.php` mantém overrides por `.env` com defaults pt-BR: `APP_LOCALE` → `pt_BR`, `APP_FALLBACK_LOCALE` → `en`, `APP_FAKER_LOCALE` → `pt_BR` e `APP_TIMEZONE` → `America/Sao_Paulo`. O `.env.example` já trazia os valores e não foi alterado; o `.env` local continua não versionado.
- `lang/pt_BR/` contém `auth.php` (`failed`, `password`, `throttle`), `passwords.php` (`reset`, `sent`, `throttled`, `token`, `user`), `pagination.php` (`previous`, `next`) e `validation.php` completo para as regras do Laravel 12 (incluindo `password.*` e regras de tamanho/array/arquivo), com `custom` vazio e `attributes` pt-BR para `name`, `email`, `password`, `password_confirmation`, `current_password`, `cpf`, `requester_name`, `justification`, `department`, `expenses`, `amount`, `spent_on`, `category`, `description`, `receipt_number`, `notes`, `code`, `recovery_code` e `token`.
- Fortify, broker de senhas, `Validator` e as regras `Cpf`/`Money` passam a produzir mensagens em pt-BR coerentes com o glossário do projeto (ex.: `O campo CPF não é um CPF válido.`, `O campo valor deve ser maior que zero.`, `Essas credenciais não correspondem aos nossos registros.`, `A confirmação do campo senha não confere.`).
- `tests/Feature/LocalizationTest.php` cobre os defaults de locale/fallback/faker/timezone, mensagens de regras comuns/domínio e fluxos reais Fortify (login inválido, registro obrigatório/inválido/confirmação, solicitação de reset obrigatória/inválida/inexistente, token inválido, confirmação divergente e senha atual incorreta).
- **Frontend**: os textos visíveis das telas existentes do starter kit (auth, settings, componentes compartilhados, layouts e dashboard) foram traduzidos para pt-BR literal, sem framework de i18n (aplicação de país único) e sem alterar comportamento, rotas, props, imports, estrutura ou estilos. Acessibilidade também foi traduzida (`aria-label` de aparência para `Aparência`, `Mostrar senha`, `Fechar`, `Carregando`, `Alternar barra lateral`, etc.); termos próprios/técnicos como Laravel, GitHub, React e Laracasts permanecem. Valores persistidos (`light`, `dark`, `system` em cookie/localStorage e o cookie `appearance`) não mudaram — apenas os rótulos visíveis passaram a Claro/Escuro/Sistema e o dashboard a “Painel”; as expectativas dos testes Vitest foram atualizadas mantendo todos os cenários. A página `welcome` do starter kit foi removida: `/` (`home`) redireciona convidado para `/login` e usuário autenticado para `/dashboard`.

## 9. Núcleo backend do fluxo de solicitações (issue 10)

Esta seção descreve o config, os Form Requests, as Actions e o Job entregues na issue 10 (a integração HTTP/Inertia está na seção 10).

### 9.1. Configuração — `config/reimbursement.php`

- `simulate_failure`: lê `REIMBURSEMENT_SIMULATE_FAILURE` (default `false`); quando `true` **e** fora de produção (`! app()->isProduction()`), `ProcessRequest` lança exceção técnica proposital após registrar a tentativa em andamento, permitindo demonstrar o fluxo de retry/falha/reprocessamento (RF07). Em produção a flag é ignorada e o processamento ocorre normalmente mesmo com `REIMBURSEMENT_SIMULATE_FAILURE=true`.
- `job_tries`: default `3` — tentativas automáticas do Job.
- `job_backoff`: default `[5, 15]` segundos — espera entre tentativas.
- Os testes sobrescrevem esses valores via `config([...])` **antes do dispatch** do Job (os valores vão no payload da fila). O `.env.example` não foi alterado e já contém `REIMBURSEMENT_SIMULATE_FAILURE=false`.

### 9.2. Form Requests (`app/Http/Requests/ReimbursementRequests`)

| Request | Regras estruturais | Observações |
| --- | --- | --- |
| `SaveDraftRequest` | identificação obrigatória: `requester_name` string max 255, `cpf` `bail` + `required` + `string` + regex estrita `###.###.###-##` + regra oficial `cpf`, `email` email max 255, `department` string max 255, `justification` string max 2000; `expenses` opcional/nulo/array nas etapas 1/2 e em rascunho manual (sem `step`), mas obrigatório `bail`/`required`/`array`/`min:1` quando `step=3` (mensagem pt-BR “O campo despesas é obrigatório.”); cada despesa informada completa: `category` enum `ExpenseCategory`, `description` string max 255, `spent_on` `date_format:Y-m-d`, `amount` string + regra `Money` + regex de máscara `1.234,56` (R$ opcional), `receipt_number` string max 255, `notes` nullable string max 1000 | Permite rascunho sem despesas nas etapas 1/2 ou sem `step`; a revisão (`step=3`) exige ao menos uma despesa válida, alinhada à validação client-side do wizard. `authorize()` retorna `true` (Policy é aplicada via middleware/controller). |
| `SubmitRequestRequest` | mesmas regras de identificação + `expenses` obrigatório, array `min:1` e todas as despesas completas | Validação apenas estrutural: não bloqueia RF04 (valor > R$ 500,00, data futura, comprovante duplicado) — essas regras são da análise assíncrona. |

- O CPF é validado no formato estrito combinado com a regra oficial da biblioteca (seção 6.1); a normalização para 11 dígitos é feita nas Actions.
- As mensagens pt-BR vêm de `lang/pt_BR/validation.php` e dos `attributes()` dos Requests (incluindo aliases wildcard `expenses.*.amount` → valor, etc.); nenhuma regra de domínio duplicada.

### 9.3. Actions (`app/Actions/ReimbursementRequests`)

| Action | Autorização | Transação / atomicidade | Efeitos |
| --- | --- | --- | --- |
| `SaveDraft::handle(User $user, ?ReimbursementRequest $request, array $data)` | Criação vinculada ao usuário autenticado; atualização autoriza `update` via `Gate::forUser($user)->authorize(...)` (dono + `draft`) | `DB::transaction` + `lockForUpdate` no rascunho existente; substituição atômica das despesas (`delete` + `create` via relação/`MoneyCast`); rollback preserva o rascunho anterior | Normaliza CPF para 11 dígitos; só aceita campos de identificação/despesas (ignora `status`, `protocol`, totais, datas, `user_id`); recalcula `total_requested_cents` como soma de `amount_cents` (0 sem despesas); zera totais aprovados/reprovados/contagens; mantém `status=draft` e protocolo/datas nulos. |
| `SubmitRequest::handle(User $user, ReimbursementRequest $request, array $data)` | Dono via Policy `submit` (outro usuário → `AuthorizationException`); dono fora de `draft` → `ValidationException` pt-BR | `DB::transaction` + `lockForUpdate`; exige `draft` e ao menos uma despesa; persiste identificação/despesas e total; `UPDATE` condicional `WHERE uuid = ? AND user_id = ? AND status = 'draft'` para `pending` (afeta 0 → `ValidationException` e rollback); `ProcessReimbursementRequest::dispatch($uuid)->afterCommit()` | Gera protocolo único `REQ-YYYYMMDD-XXXXXX` (verificação de existência + `UNIQUE protocol`), define `submitted_at = now()`, `processed_at = null`, recalcula total e persiste despesas. Reprovação RF04 não é avaliada aqui. |
| `ProcessRequest::handle(string $requestUuid)` | Executada pelo Job (o worker já passou pela verificação de autorização do envio/retry) | Transação 1 com `lockForUpdate`: aceita somente `pending`/`processing` (ignora `draft`/`processed`/`failed` e UUID inexistente — idempotência); encerra tentativas `running` órfãs como `failed` ("Tentativa interrompida antes da conclusão."); cria `ProcessingAttempt` sequencial `max(attempt)+1` como `running` com `started_at`; promove status para `processing`. Transação 2 com `lockForUpdate`: revalida `processing`, executa `ExpenseAnalyzer::analyze(despesas, now())` puro, persiste `result`/`rejection_reasons` por despesa (motivos vazios → `null`), totais/contagens e `status=processed`/`processed_at`, marca tentativa `succeeded` com `finished_at`. Em exceção (inclusive `simulate_failure=true`): transação separada marca a tentativa como `failed` com `finished_at` e `error` e relança a exceção para o Job | Idempotente e seguro para concorrência; sem `float` (tudo em centavos); falha técnica não deixa status intermediário inconsistente nem perde tentativas; reprovação de despesa é resultado de negócio e termina em `processed`. |
| `RetryRequest::handle(User $user, ReimbursementRequest $request)` | `Gate::forUser($user)->authorize('retry', ...)` antes e dentro da transação (`lockForUpdate`) — dono + `failed` | `DB::transaction` + `UPDATE` condicional `WHERE uuid = ? AND user_id = ? AND status = 'failed'` para `pending`, limpando `processed_at`; preserva `submitted_at`, `protocol` e todo o histórico de `ProcessingAttempt`; `ProcessReimbursementRequest::dispatch($uuid)->afterCommit()` | Retry duplicado/concorrente não despacha segundo Job (`AuthorizationException`/`ValidationException`). |

### 9.4. Job — `app/Jobs/ProcessReimbursementRequest.php`

- Implementa `ShouldQueue` com `Dispatchable`, `InteractsWithQueue`, `Queueable` e `SerializesModels`; carrega apenas o `requestUuid` (UUID público, nunca `id` numérico).
- `tries()` e `backoff()` são lidos de `config('reimbursement.job_tries')`/`config('reimbursement.job_backoff')` no momento do dispatch e gravados no payload (`maxTries`/`backoff`).
- `middleware()` aplica `WithoutOverlapping($requestUuid)` (`releaseAfter(5)`, `expireAfter(300)`) além do `lockForUpdate` nas transações de `ProcessRequest` — execução concorrente do mesmo UUID não processa em duplicidade.
- `handle(ProcessRequest $processRequest)` delega para `ProcessRequest::handle($this->requestUuid)`.
- `failed(Throwable $exception)`: em transação com `lockForUpdate`, altera para `failed` somente se a solicitação ainda estiver em `pending`/`processing` (nunca sobrescreve `processed`/`draft`/`failed`); nesse caso também encerra tentativas `running` dessa solicitação como `failed` (`finished_at`/`updated_at = now()`, `error` com a mensagem da exceção truncada em até 5000 caracteres), preservando histórico e sem alterar tentativas já `succeeded`/`failed`; registra sempre `Log::error` com contexto `request_uuid`, `previous_status`, `updated_to_failed`, `error` e classe da exceção.
- Runtime usa a fila configurada (`QUEUE_CONNECTION=redis` + Horizon no Sail/lerd). Testes usam `QUEUE_CONNECTION=database` (tabela `jobs` existente) e executam o worker real via `queue:work database --once`, sem `Queue::fake()`/`handle()` manual; `ProcessingConcurrencyTest` sobe dois processos PHP reais concorrentes com jobs duplicados da mesma solicitação, cache/locks no banco de teste (`CACHE_STORE=database` → `cache_locks`) e dados commitados (PostgreSQL `testing` sem transação de teste), validando uma única tentativa `succeeded` e limpeza de `jobs`/cache/locks.

### 9.5. Matriz de status, falha e idempotência

| Situação de origem | Evento / ação | Situação resultante | Efeitos principais |
| --- | --- | --- | --- |
| — | `SaveDraft` (criação) | `draft` | Rascunho do usuário com despesas opcionais, total solicitado recalculado, demais totais/contagens 0. |
| `draft` | `SaveDraft` (atualização do dono) | `draft` | Despesas substituídas atomicamente; identificação/CPF normalizados; totais consolidados/datas/protocolo zerados. |
| `draft` | `SubmitRequest` | `pending` | Protocolo único, `submitted_at`, despesas persistidas, Job despachado após commit. |
| `pending` | `ProcessRequest` (início) | `processing` | `ProcessingAttempt` sequencial `running` registrada. |
| `processing` (órfão) | `ProcessRequest` (recuperação) | `processing` → `processed` | Tentativa `running` anterior marcada `failed` (interrompida); nova tentativa `max+1`; análise concluída. |
| `processing` | `ProcessRequest` (sucesso RF04) | `processed` | Resultados/motivos por despesa, totais/contagens, `processed_at`; tentativa `succeeded`. Aprovações e reprovações RF04 são ambas `processed`. |
| `processing` | `ProcessRequest` (exceção técnica/simulada) | `processing` | Tentativa `failed` com `finished_at`/`error`; exceção relançada; worker libera o Job com backoff até esgotar `tries`. |
| `pending`/`processing` | `Job::failed()` (tentativas esgotadas) | `failed` | Tentativas `running` encerradas como `failed` (`finished_at`/`error` seguro); `Log::error` com UUID/erro; histórico de tentativas preservado. `processed` nunca é sobrescrito. |
| `failed` | `RetryRequest` (dono) | `pending` | `processed_at` limpo; `submitted_at`/protocolo/tentativas preservados; novo Job após commit. |
| `draft`/`processed`/`failed` | `ProcessRequest` / Job duplicado | inalterada | No-op idempotente: não cria tentativa, não duplica despesas/resultados/totais. |

### 9.6. Testes do núcleo backend

- `tests/Feature/ReimbursementRequests/FormRequestsTest.php`: regras de `SaveDraftRequest` (identificação obrigatória/válida, CPF mascarado/sem máscara e inválido, despesas opcionais/completas nas etapas 1/2 e sem `step`, `step=3` sem despesas rejeitado com mensagem pt-BR e `step=3` com despesa válida aceito, `Money`, enum e data) e `SubmitRequestRequest` (`min:1`, campos completos, aceitação de despesas estruturalmente válidas que o RF04 reprovará), com mensagens pt-BR.
- `SaveDraftTest.php`: criação com/sem despesas, normalização de CPF, recálculo de total, atualização do dono substituindo despesas, reset de totais/datas/protocolo, negação a outro usuário/não-rascunho, mass assignment ignorado e atomicidade em falha no meio da transação.
- `SubmitRequestTest.php`: transição `draft`→`pending`, protocolo único, persistência de despesas, recálculo de total, payload do Job (`maxTries`/`backoff`/UUID), RF04 não bloqueando submissão, autorização, segundo envio sem novo Job, `afterCommit` (rollback externo não enfileira).
- `ProcessingJobTest.php` + `RetryRequestTest.php`: fila real `database` + `queue:work database --once` cobrindo exemplo do README (135000/65000/70000, 3/1), os três motivos RF04 persistidos, idempotência, recuperação de `processing` órfão, falha simulada com 3 tentativas/backoff/`failed`/`failed_jobs`/`Log::error`, `failed()` não sobrescrevendo `processed`, retry do dono, negações e fluxo completo `failed → RetryRequest → worker → processed` preservando tentativas.
- Estado validado no fechamento da issue 10 (histórico): **395 testes / 1499 asserções** verdes em PostgreSQL (`php artisan test`) e `vendor/bin/pint --test` verde; contagem final consolidada na seção 13.2.

## 10. Fluxo HTTP/Inertia de solicitações (issue 12)

### 10.1. Rotas e controller

Todas as rotas ficam em `routes/web.php` dentro de `middleware(['auth', 'verified'])`, usam bind implícito por UUID (`{reimbursementRequest}` resolve `uuid`, nunca `id`) com `->whereUuid('reimbursementRequest')` em todas as rotas dinâmicas (valores não-UUID retornam 404 sem chegar à consulta PostgreSQL) e `ReimbursementRequestController` fino (sem Repository/DTO/Services cerimoniais):

| Método | URI | Nome | Ação | Autorização | Redirecionamento/flash |
| --- | --- | --- | --- | --- | --- |
| GET | `/reimbursement-requests` | `reimbursement-requests.index` | `index` | somente `user()->reimbursementRequests()` | — (Inertia `reimbursement-requests/index`) |
| GET | `/reimbursement-requests/create` | `reimbursement-requests.create` | `create` | `auth`+`verified` | — (Inertia `reimbursement-requests/form`, defaults do usuário) |
| POST | `/reimbursement-requests` | `reimbursement-requests.store` | `store` | `SaveDraftRequest` + `SaveDraft` | `reimbursement-requests.edit` + `status` “Rascunho salvo com sucesso.” |
| GET | `/reimbursement-requests/{reimbursementRequest}/edit` | `reimbursement-requests.edit` | `edit` | `can:update` (dono+rascunho) | 403 para não-dono/não-rascunho |
| PUT | `/reimbursement-requests/{reimbursementRequest}` | `reimbursement-requests.update` | `update` | `can:update` + `SaveDraftRequest` + `SaveDraft` | `reimbursement-requests.edit` + `status` “Rascunho atualizado com sucesso.” |
| POST | `/reimbursement-requests/{reimbursementRequest}/submit` | `reimbursement-requests.submit` | `submit` | `can:submit` + `SubmitRequestRequest` + `SubmitRequest` | `reimbursement-requests.show` + `status` “Solicitação enviada para processamento.” |
| GET | `/reimbursement-requests/{reimbursementRequest}` | `reimbursement-requests.show` | `show` | `can:view` (dono) | — (Inertia `reimbursement-requests/show`) |
| POST | `/reimbursement-requests/{reimbursementRequest}/retry` | `reimbursement-requests.retry` | `retry` | `can:retry` (dono+`failed`) + `RetryRequest` | `reimbursement-requests.show` + `status` “Solicitação reenviada para processamento.” |

- **Ordem de rotas**: `create` é registrada antes de `{reimbursementRequest}` para não ser capturada como UUID. UUIDs inexistentes/inválidos retornam 404; não-dono ou status incompatível retornam 403 (página de erro Inertia).
- **Validação**: server-side sempre via Form Requests existentes (sem duplicar regras), com erros 422/redirecionamento back e mensagens pt-BR de `lang/pt_BR/validation.php` + `attributes()`; filtros de listagem validam `status` (enum `RequestStatus`) e `from`/`to` (`date_format:Y-m-d`) sobre `created_at`.
- **Flash messages**: `HandleInertiaRequests` compartilha `flash.status`/`flash.error` via `session()->pull()` (consumo explícito apenas quando a resposta Inertia é renderizada; redirects preservam o flash); o frontend exibe `FlashMessage` (Alert success/destructive) e `retry`/ações de erro usam feedback local amigável. O polling parcial das telas de reembolso inclui `flash` no `only` para não manter mensagem obsoleta após o reload.
- **Props seguras e explícitas** (sem `id` numérico, sem `cpf`/e-mail/dados de terceiros na listagem; nunca dados de outro usuário):
  - listagem: `requests` paginado (10 por página, `withQueryString()`), ordenado por `created_at desc` e `id desc` (desempate estável pela coluna interna, que continua oculta nas props), cada item com `uuid`, `protocol`, `status`/`status_label`, `total_requested_cents`, `created_at`/`processed_at` ISO, `expenses_count`; `filters` (`status`/`from`/`to`); `statusOptions`;
  - formulário: `mode` (`create`/`edit`), `request` rascunho (identificação, `cpf` normalizado, despesas com `amount` BR e `amount_cents`, categoria/labels) ou `null`, `defaults` (nome/e-mail do usuário), `categoryOptions`, `amountLimitLabel` derivado de `ExpenseAnalyzer::AMOUNT_LIMIT_CENTS`/`MoneyCast` (limite RF04 exibido no wizard sem hardcode), `step` (etapa atual 1..3 resolvida de `?step=`; também aceita por `store`/`update` como campo opcional validado `between:1,3` no `SaveDraftRequest`, removido antes da Action, e devolvido na query string do redirect para `edit`);
  - detalhes: identificação, totais/contagens em centavos, `can` (`update`/`submit`/`retry`), despesas com `result`/`result_label`/`rejection_reasons` (value/label) e `amount_cents`, `processingAttempts` ordenadas por `attempt` com status/label/datas e `error` sanitizado (mensagem genérica quando há falha técnica; SQL/caminhos/configuração permanecem apenas no banco/logs); datas em ISO (formatadas em pt-BR no frontend, fuso `America/Sao_Paulo`).
- **Dashboard**: rota `GET /dashboard` (`dashboard`) agora usa `DashboardController` (middleware `auth`+`verified`), renderizando `dashboard` com `overview(counts, totals, recentRequests)`; guest continua redirecionado para `login`.
- **Verificação de e-mail**: as rotas de reembolso ficam no grupo `middleware(['auth', 'verified'])` como no starter kit; o model `User` permanece sem `MustVerifyEmail` (comportamento original de `verified`/perfil/settings preservado) e contas demo do seeder são verificadas.
- **Máscaras e formatos obrigatórios**: CPF com máscara `000.000.000-00` durante a digitação e exigido no client/server (backend só aceita mascarado; Actions normalizam e persistem 11 dígitos); valor com `formatCurrencyInput` sempre em `1.234,56` (2 casas), formato canônico exigido no client e via regex após `Money` no backend; data da despesa como texto mascarado `dd/mm/aaaa` validado como data real (incluindo bissexto), convertido para ISO `Y-m-d` no payload e persistido em `Y-m-d` (`date_format:Y-m-d` no backend); campos livres (nome, e-mail, departamento, justificativa, descrição, comprovante, observações) não recebem máscara. Valores RF04 (acima de R$ 500,00, data futura, comprovante repetido) são aceitos no submit e analisados só no worker.
- **Limite monetário**: `parseBrlToCents` no frontend converte qualquer valor seguro em centavos inteiros sem aplicar o teto de R$ 1.000.000.000,00; o limite e a mensagem pt-BR ficam na regra `Money` do backend via FormRequest. `amountLimitLabel` (R$ 500,00) é apenas o aviso do RF04 na análise assíncrona.

### 10.2. Telas React/Inertia e polling

- **Wizard 3 etapas** (`pages/reimbursement-requests/form.tsx`, compartilhada por create/edit): `StepIndicator` horizontal/compact, etapas Identificação/Despesas/Revisão; asterisco vermelho `aria-hidden` nos campos obrigatórios com nota “* Campos obrigatórios” (Observações permanece “(opcional)”); máscaras durante a digitação para CPF (`000.000.000-00`), valor (`0,00` → `1.234,56`, centavos inteiros, com prefixo visual `R$` agrupado ao input) e data (`dd/mm/aaaa`, convertida para `Y-m-d` no payload e exibida mascarada na revisão, com botão de calendário agrupado que abre o seletor nativo via `input[type=date]` auxiliar/`showPicker()` com fallback de foco/click), com dados retomados formatados; despesas dinâmicas (adicionar/remover/editar), total ao vivo em centavos (`MoneyText`, parser BR sem float), validação client-side real de datas (incluindo bissexto) e formatos por escopo/etapa considerando também erros server-side do escopo (incluindo a exigência de ao menos uma despesa na etapa 3 — “Adicione pelo menos uma despesa para continuar.” — alinhada ao `step=3` do backend, que responde “O campo despesas é obrigatório.”) + exibição inline (`InputError`/`aria-invalid`/`aria-describedby`), preservação de dados entre etapas e em erro, limpeza dos erros server-side de `expenses.*` quando a lista de linhas não vazias muda (sem desalinhar índices), erro geral de ação visível em `Alert` (`status`/`message`/fallback), bloqueio de navegação/edição durante envio (`processing = form.processing || chainedSubmitting`), salvamento manual (POST/PUT), **salvamento automático ao clicar em “Avançar”/“Revisar” após a validação client-side da etapa** (cria/atualiza o rascunho via `store`/`update` antes de avançar, sem duplicar o rascunho, com `preserveState`, `aria-busy`, spinner/“Salvando...” e `role="status"` oculto), revisão com “Editar”, diálogo de confirmação e envio sem duplicidade (botões desabilitados/`aria-busy`/guarda de processamento; no create o envio salva o rascunho e chama `submit` mantendo `chainedSubmitting` até o segundo post terminar; no edit chama `submit` diretamente). A etapa atual (1 a 3) vem da prop Inertia `step`/query `?step=1|2|3` e é mantida na URL (`withWizardStep` + `history.replaceState` ao voltar/editar erros) e no redirect de `store`/`update`, permitindo recarregar ou retomar o rascunho na mesma etapa; a prop `step` é resolvida por `ReimbursementRequestController` (valores inválidos caem na etapa 1) e documentada no controller/types.
- **Dashboard** (`pages/dashboard.tsx` + `DashboardController`): substitui o estado vazio genérico por uma visão geral somente das solicitações do usuário autenticado — `overview.counts` (total, rascunhos, aguardando, processando, em andamento, processadas, falhas) e `overview.totals` (solicitado, aprovado, reprovado em centavos) agregados em uma única query, e `overview.recentRequests` (até 5 mais recentes com `withCount('expenses')`, sem N+1) com protocolo, data, total, `StatusBadge` e link para detalhes; `StatCard`/`MoneyText` para contadores e valores, `EmptyState` com CTA “Nova solicitação” quando não há solicitações, heading “Painel” e nome do usuário no menu lateral preservados; sem `id` numérico, CPF ou dados de terceiros nas props.
- **Autenticação e navegação**: tela de login com validação client-side acessível (`validateLogin` em `lib/auth.ts`, `noValidate` no formulário mantendo `required`, mensagens inline pt-BR, `aria-invalid`/`aria-describedby`/`InputError`, foco no primeiro campo inválido e erros server-side do Fortify preservados via `useForm`); logout redireciona para `/login` via `redirects.logout` em `config/fortify.php`; a rota `/` (`home`) não renderiza mais o `welcome` do Laravel — redireciona convidado para `/login` e autenticado para `/dashboard`; links “Repositório” e “Documentação” da sidebar/header apontam para o repositório do projeto e seu README.
- **Listagem** (`pages/reimbursement-requests/index.tsx`): filtros de situação/período com aplicar/limpar preservando query string, tabela semântica no desktop e cards no mobile, protocolo/data/total/situação/conclusão/link de detalhes, paginação com `from`/`to`/total, `EmptyState` com CTA “Nova solicitação”.
- **Detalhes** (`pages/reimbursement-requests/show.tsx`): cabeçalho com protocolo/status/ações (voltar, editar rascunho quando `can.update`, reprocessar quando `can.retry` com diálogo de confirmação/estado/feedback), 4 `StatCard` com `MoneyText`, despesas com categoria/descrição/data/valor/comprovante/observações/`ExpenseVerdictBadge`/motivos de reprovação em destaque, cards “Solicitante” e “Processamento” (datas e histórico de tentativas com status pt-BR e mensagem sanitizada de erro técnico em bloco monoespaçado; detalhes brutos não vão ao frontend), alertas para rascunho/pendente/falha e estados vazios amigáveis.
- **Polling condicional**: hook `useConditionalPolling` (5 s) ativo somente quando há solicitação `pending`/`processing` na lista ou nos detalhes; usa `router.reload({ only: ['requests', 'flash'] })` / `['request', 'flash']` (sem recarregar a página inteira), chave estável para `only` e trava de visita em andamento (`inFlight` via `useRef`, liberada apenas por `onFinish`/`onError`/`onCancel`, sem reset no cleanup do efeito) para não sobrepor requisições em conexão lenta; pausa quando `document.hidden` via `visibilitychange`, para automaticamente ao não haver pendências, limpa `lastUpdatedAt` ao pausar/parar e só marca “Atualizado agora” no `onSuccess` se o polling ainda estiver ativo/visível; `PollingIndicator` exibe o estado/atualização.
- **Navegação**: item “Solicitações” na sidebar/header apontando para `reimbursement-requests.index`, com estado ativo também nas rotas filhas (`isCurrentOrParentUrl` apenas para rotas `/reimbursement-requests*`); “Painel”/`/dashboard` usa correspondência exata (`isCurrentUrl`), preservando `aria-current="page"`; CTA “Nova solicitação”/“Ver solicitações” no painel.
- **Decisões mantidas**: o reload parcial da listagem re-renderiza com `requests` e recalcula `hasPending` no cliente; `lastUpdatedAt` é limpo ao pausar/parar para não exibir “Atualizado agora” obsoleto; o fluxo create→submit do wizard usa o redirect para edit e `onSuccess(page.props.request.uuid)` para chamar `submit` sem duplicidade.
- **Design system**: reutiliza `PageHeader`, `SectionCard`, `StatCard`, `StatusBadge`, `ExpenseVerdictBadge`, `MoneyText`, `StepIndicator`, `EmptyState`, `PollingIndicator`, primitives shadcn/ui e tokens existentes (dark padrão, pt-BR, mobile, foco visível, alvos de toque ≥44 px no mobile, `aria-live` para total/erros/status, redução de movimento dos spinners/pulsos); Wayfinder gerado no build (`@/routes/reimbursement-requests`), sem novas libs de UI/estado/i18n.

### 10.3. Testes da issue 12

- `tests/Feature/ReimbursementRequests/HttpFlowTest.php`: convidado (rotas `auth`), isolamento/ordenação estável e filtros/paginação/query string/props sem `id`, create/edit props (incluindo `amountLimitLabel`), store/update/submit com validações pt-BR/redirects/flash, negações de não-dono/não-rascunho sem alteração, aceite de despesas RF04 no submit, show com resultados/motivos/tentativas/erro sanitizado/IDOR/404, retry dono+failed e negações, duplicidade sem segundo Job, dispatch verificado com `Queue::fake()`/`Queue::assertPushed`, e fluxo HTTP real `submit → worker → failed → retry → worker → processed`.
- Vitest: `resources/js/lib/__tests__/reimbursement.test.ts` (parser monetário em centavos, CPF/identificação, despesas/total/payload, datas pt-BR, `normalizeWizardStep`/`withWizardStep`), `resources/js/lib/__tests__/auth.test.ts` (`validateLogin` pt-BR), `resources/js/hooks/__tests__/use-conditional-polling.test.tsx` (pausa/remoção/condição ativa, inFlight, conclusão após desativar/ocultar), `resources/js/hooks/__tests__/use-current-url.test.ts` (item ativo exato vs. pai em reembolsos) e `resources/js/components/__tests__/flash-message.test.tsx`; suíte existente permanece verde.
- `tests/Feature/DashboardTest.php`: visão vazia, resumo por situação/totais somente do usuário autenticado, props seguras sem `id`/CPF e ausência de N+1 (contagem de queries igual com 1 ou 5 solicitações); `FormRequestsTest`/`HttpFlowTest` cobrem `step` opcional 1..3 (com `step=3` exigindo ao menos uma despesa), fallback de `?step` inválido e redirect com etapa preservada; `ProcessingJobTest` cobre `failed()` encerrando tentativa `running`, o guard de simulação em produção e `ProcessingConcurrencyTest` cobre dois workers reais concorrentes com jobs duplicados.
- Estado validado no fechamento da issue 12 (histórico): **449 testes / 3467 asserções** (Pest, PostgreSQL `testing`); `pint --test`, `tsc`, `eslint`, `prettier`, `vite build` e `build:ssr` verdes. Contagem final consolidada na seção 13.2: **455 testes / 3568 asserções**, **16 arquivos / 177 testes** Vitest, **117 arquivos** no Pint e **5 testes E2E / 228 asserções**.

## 11. Testes E2E, CI com Chromium e validação manual (issue 14)

### 11.1. Infraestrutura Pest Browser + Playwright (Chromium)

- Dependências de desenvolvimento: Pest `4.7.8` (`pestphp/pest` `^4.0`), `pestphp/pest-plugin-laravel` `4.1.0`, `pestphp/pest-plugin-browser` `^4.3` (lock `4.3.1`, compatível com Pest 4 / PHP 8.4, exigindo `ext-sockets`) e `playwright` fixado em **`1.59.1`** no `package.json`/`package-lock.json`. O pin exato é intencional: o `playwright run-server` de versões mais novas (ex.: `1.66.1`) encerra o processo quando o Symfony Process fecha o `stdin`; com `1.59.1` o servidor permanece ativo durante a suíte.
- `tests/Pest.php` aplica `Tests\TestCase` em `Unit`/`Feature` e `Tests\BrowserTestCase` em `Browser`, além de `Configuration` com `inChrome()`, `inDarkMode()` e `timeout(15_000)` (headless por padrão, sem headed).
- `tests/BrowserTestCase.php` **não** chama `withoutVite()` (o E2E precisa dos assets reais do build em `public/build`), configura `queue.default=database` (submissão/retry ficam em `pending` com Job enfileirado, sem processamento síncrono) e desabilita SSR (`inertia.ssr.enabled=false`).
- `phpunit.xml` declara as suítes `Unit`, `Feature` e `Browser`, com `defaultTestSuite="Unit,Feature"`: `php artisan test` continua independente de Chromium; o E2E roda com `php artisan test --testsuite=Browser` ou `composer test:e2e` (script que limpa config e executa a suíte Browser). O build (`npm run build`) é pré-requisito do E2E.
- O Pest Browser inicia um servidor HTTP Laravel em processo (`LaravelHttpServer`) e o Playwright via `node_modules/.bin/playwright run-server`; cada teste usa `RefreshDatabase` no banco PostgreSQL `testing`, dados fictícios via seeders/factories, sem dados externos e sem sleeps arbitrários. Screenshots de falha vão para `tests/Browser/Screenshots/` (ignorado no Git).
- CI (`.github/workflows/tests.yml`): runner `ubuntu-24.04`, `timeout-minutes: 20`, `permissions: contents: read`, `concurrency` com `cancel-in-progress: true`, PostgreSQL 18 como service container, PHP 8.4 com `sockets`, Node `22.22.2`; mantém build, `types:check`, Vitest, Pint e `php artisan test`, acrescentando `npx playwright install --with-deps chromium` e `php artisan test --testsuite=Browser` após o build/testes. O workflow está configurado e verde no GitHub Actions na branch `feature/solucao-desafio` (eventos `push`/`pull_request`, runner `ubuntu-24.04` com Playwright Chromium).

### 11.2. Fluxos E2E (`tests/Browser/`, 5 testes / 228 asserções)

| Arquivo | Fluxo coberto |
| --- | --- |
| `AuthAndAccessTest.php` | Login pt-BR/dark com validação client-side inline acessível (campos obrigatórios, `aria-invalid`, foco) e credenciais inválidas no servidor, login demo, dashboard com resumo/últimas solicitações, logout redirecionando para `/login`, `/` redirecionando convidado para `/login` e autenticado para `/dashboard`, e isolamento `demo` × `outro`. |
| `WizardTest.php` | Asteriscos/obrigatórios, máscaras CPF/valor/data + seletor de data, total ao vivo, validação da etapa 3 exigindo ao menos uma despesa, salvamento automático ao avançar/Revisar (`?step=2`/`?step=3`, rascunho único), salvar rascunho manual, retomada na etapa via recarga com `?step=3`, revisão e envio (`pending` + Job enfileirado). |
| `ListFiltersPollingTest.php` | Listagem, filtro por situação, período, combinação, estado vazio, paginação e `PollingIndicator` com reload parcial (`window` preservado em ~5 s, sem recarga total). |
| `DetailsAndRetryTest.php` | Processada com totais/despesas aprovadas/reprovadas/motivos e tentativas, falha com histórico sanitizado, diálogo “Reprocessar” (`failed → pending`) e 403 de outro usuário. |
| `ErrorsAndResponsiveTest.php` | 404 no design system (pt-BR, dark, skip link “Pular para o conteúdo principal”) e mobile 375 px com cards, sidebar sheet e sem overflow horizontal. |

### 11.3. Validação manual final (MCP `browse`, Docker Compose/Redis/Horizon)

- Realizada em navegador Chromium real via MCP `browse` contra `http://localhost` (Docker Compose: `laravel.test`, `horizon`, `pgsql`, `redis`), registrada em `.design/e2e-validation-report.md` com screenshots em `.design/e2e-validation/` (ambos ignorados pelo Git).
- Fluxos validados com PASS: login/dark; wizard com máscaras e revisão; submit → `pending` (Horizon parado brevemente para observar o estado) → retomada do Horizon → atualização automática por polling para `processed` (marcador JS preservado); `REIMBURSEMENT_SIMULATE_FAILURE=true` → 3 tentativas reais com backoff `[5,15]` (tentativas 4–6), `failed_jobs`, `Log::error`, status `failed` e histórico sanitizado; simulação desligada + retry → tentativa 7 concluída → `processed`; listagem/filtro/limpeza, detalhes com 3 motivos, isolamento `demo` × `outro`, 403 sem vazamento, 404 no design system e mobile 390×844 com sidebar sheet sem overflow.
- Ao final, `.env` local foi restaurado com `REIMBURSEMENT_SIMULATE_FAILURE=false` e Horizon permaneceu ativo. No estado atual verificado do banco local (`migrate:fresh --seed`), há 2 usuários, 30 solicitações, 53 despesas, 30 tentativas e 0 jobs/failed jobs.
- Observações: nenhum bug funcional da aplicação foi encontrado na validação manual; foram adicionados apenas `data-test` estáveis nos botões de reprocessar (`retry-request-button`, `confirm-retry-button`). O pin do Playwright e o passo de fechar `stdin` são a única incompatibilidade de ferramenta diagnosticada.

## 12. Design system, tema escuro, máscaras e acessibilidade

- **Tema dark padrão**: `HandleAppearance` e `resources/views/app.blade.php` resolvem o cookie `appearance` (`light`, `dark`, `system`; fallback `dark`) e aplicam `class="dark"`/`color-scheme` antes do primeiro paint; o hook `use-appearance` sincroniza cookie (servidor) e localStorage (cliente/abas), atualiza `color-scheme`/meta e expõe os rótulos pt-BR Claro/Escuro/Sistema. Tokens light/dark em oklch ficam em `resources/css/app.css`; a especificação completa está em `docs/DESIGN_SYSTEM.md`.
- **Componentes reutilizáveis**: `BrandMark`, `PageHeader`, `SectionCard`, `StatCard`, `StatusBadge`, `ExpenseVerdictBadge`, `MoneyText`, `StepIndicator`, `EmptyState`, `PollingIndicator`, `FlashMessage`, `ErrorPage` e primitives shadcn/ui restilizadas, sem nova biblioteca de UI/estado/i18n.
- **Máscaras e formatos (RF02)**: CPF `000.000.000-00`, valor `1.234,56` com prefixo visual `R$` (centavos inteiros, sem float) e data `dd/mm/aaaa` com botão de calendário/seletor nativo (`input[type=date]` auxiliar + `showPicker()` com fallback), convertida para `Y-m-d` no payload; asterisco vermelho `aria-hidden` nos obrigatórios com a nota “* Campos obrigatórios”; validação alinhada client/server, incluindo a etapa 3 exigindo ao menos uma despesa; limite RF04 (`amountLimitLabel` = R$ 500,00) vindo do backend.
- **Acessibilidade e responsividade**: foco visível, `aria-current`, `aria-live`/`role="status"` para total/erros/status, `aria-invalid`/`aria-describedby`/`InputError`, skip link “Pular para o conteúdo principal”, páginas de erro 403/404/419/500/503 em pt-BR no design system, tabela no desktop e cards no mobile, sidebar em sheet mobile com alvos ≥44 px e respeito a `prefers-reduced-motion`.
- **Limitação aceita de SSR**: no servidor/hidratação SSR, `system` resolve como `dark` de forma determinística (o servidor não conhece a preferência do SO); o cliente aplica o valor real após hidratar. Documentado em `docs/DESIGN_SYSTEM.md`; o SSR é desabilitado na suíte E2E.

## 13. Entrega final, rastreabilidade RF01–RF07 e limitações

### 13.1. Rastreabilidade dos requisitos

| Requisito | Implementação principal | Cobertura de testes |
| --- | --- | --- |
| RF01 — autenticação e autorização | Fortify + `ReimbursementRequestPolicy` + middleware `auth`/`verified`/`can:*`, login com validação client-side e redirects da raiz/logout | `tests/Feature/Auth/*`, `ReimbursementRequestPolicyTest`, `HttpFlowTest` (IDOR/403/404), `LocalizationTest`, `AuthAndAccessTest` |
| RF02 — cadastro de solicitação (wizard) | `form.tsx` (Identificação/Despesas/Revisão), máscaras/validações, salvamento automático/retomada `?step=1|2|3`, `SaveDraft`/`SubmitRequest`, `SaveDraftRequest`/`SubmitRequestRequest` | `FormRequestsTest`, `SaveDraftTest`, `SubmitRequestTest`, `HttpFlowTest`, Vitest de `reimbursement.ts`/`auth.ts`, `WizardTest` |
| RF03 — processamento assíncrono | `SubmitRequest`/`RetryRequest` com `afterCommit()`, `ProcessReimbursementRequest`, `ProcessRequest`, Horizon/Redis | `SubmitRequestTest`, `ProcessingJobTest` (fila `database` + worker real), `RetryRequestTest`, `ProcessingConcurrencyTest`, `HttpFlowTest`; validação manual Redis/Horizon |
| RF04 — regras de negócio | `ExpenseAnalyzer` puro (`app/Domain`), regra oficial `Cpf`, `Money`, `MoneyCast` | `ExpenseAnalyzerTest`, `CpfValidationTest`, `MoneyTest`, `MoneyCastTest`, `ProcessingJobTest`, `HttpFlowTest` |
| RF05 — situações da solicitação | `RequestStatus` + transições condicionais/transacionais e histórico | `EnumsTest`, `ModelsTest`, `ProcessingJobTest`, `RetryRequestTest`, `HttpFlowTest`, `DetailsAndRetryTest` |
| RF06 — consulta, filtros, paginação e polling | `DashboardController`/`dashboard.tsx`, `index.tsx`/`show.tsx`, `useConditionalPolling`, `ReimbursementRequestController@index/show` | `DashboardTest`, `HttpFlowTest`, Vitest de polling/`useCurrentUrl`, `ListFiltersPollingTest`, `DetailsAndRetryTest` |
| RF07 — falhas e reprocessamento | `ProcessingAttempt`, Job com `tries`/`backoff`/`failed()`/`WithoutOverlapping`/`Log::error`, guard de simulação fora de produção, `RetryRequest` | `ProcessingJobTest` (inclui `failed()` encerrando `running` e guard em produção), `RetryRequestTest`, `ProcessingConcurrencyTest`, `HttpFlowTest`, `DetailsAndRetryTest`; reprodução manual em `INSTALL.md` §3.5 |

### 13.2. Estado final validado

- **Portões locais (Docker Compose: `laravel.test`, `horizon`, `pgsql`, `redis`)**: `php artisan test` → **455 testes / 3568 asserções**; `composer test:e2e` (após `npm run build`) → **5 testes / 228 asserções** em Chromium; `npm run test:unit -- --reporter=dot` → **16 arquivos / 177 testes**; `vendor/bin/pint --test` → **117 arquivos** PASS; `npm run types:check`, `npm run lint:check`, `npm run format:check`, `npm run build` (tamanhos atuais na seção 5 do `INSTALL.md`) e `npm run build:ssr` verdes.
- **Seeders e banco local**: `php artisan migrate:fresh --seed`/`php artisan db:seed` idempotentes — 2 usuários, 30 solicitações (15 por usuário, 3 em cada situação), 53 despesas, 30 tentativas (6 `succeeded`, 6 `running`, 18 `failed`) e 24 protocolos; banco local verificado com 0 `jobs`/0 `failed_jobs`.
- **CI e estado do repositório**: workflow `tests` configurado e verde no GitHub Actions na branch `feature/solucao-desafio` (runner `ubuntu-24.04`, eventos `push`/`pull_request`, com Playwright Chromium). Todos os recursos estão integrados em `feature/solucao-desafio` (HEAD atual); a entrega final é avaliada pelo PR aberto de `skay1994:feature/solucao-desafio` para `domingossantos/desafio-tecnico-fullstack-laravel:main`, mantido aberto sem merge no upstream. Procedimento de clone limpo em `INSTALL.md` §9.3.

### 13.3. Limitações conhecidas e itens não concluídos

- **SSR `system` → dark determinístico**: limitação aceita e documentada (seção 12 e `docs/DESIGN_SYSTEM.md`).
- **E2E sem worker externo**: a suíte `tests/Browser/` usa fila `database`, SSR desabilitado e não sobe worker; o processamento assíncrono real com Redis/Horizon foi validado manualmente via MCP `browse` (relatório local ignorado pelo Git) e é coberto pelos testes de Feature com worker real (`queue:work database --once`) e pelo `ProcessingConcurrencyTest`.
- **Playwright fixado em `1.59.1`**: versões mais novas encerram o `run-server` quando o Symfony Process fecha o `stdin`; revisar o pin ao atualizar o `pest-plugin-browser`. O CI fixa `ubuntu-24.04` pela mesma compatibilidade de Chromium.
- **CI:** o workflow `tests` do GitHub Actions está configurado e verde na branch `feature/solucao-desafio` (runs de `push`/`pull_request`, runner `ubuntu-24.04` com Playwright Chromium). A entrega final fica no PR aberto de `skay1994:feature/solucao-desafio` para `domingossantos/desafio-tecnico-fullstack-laravel:main`, mantido aberto sem merge no upstream.
- **Funcionalidades não concluídas**: nenhum requisito obrigatório do `README.md` ficou pendente; upload de arquivos e integrações com serviços externos continuam fora do escopo do desafio.
