# ARQUITETURA.md — Sistema de Solicitação e Processamento de Reembolsos

> Documento atualizado até a issue `[07] Policy de ReimbursementRequest e localização pt_BR` (autorização por dono × status, defaults de locale/timezone e traduções Laravel/Fortify e do frontend). A base original foi entregue nas issues `[01] Infra base`, `[03] Modelo de dados`, `[05] Domínio puro` e `[08] Padrão visual`.
> A aplicação contém a base do starter kit oficial Laravel 12 + React/Inertia (autenticação, dashboard e settings), a infraestrutura PostgreSQL/Redis/Horizon, o ambiente local lerd, o build com code-splitting, a suíte Pest 4, a CI, a camada de dados do domínio de reembolsos, as regras puras de validação/RF04, a Policy de solicitação e a localização pt_BR/timezone com os textos visíveis em português.
> O restante do fluxo de domínio (Actions, Form Requests/controllers/rotas de reembolso, wizard, listagem, detalhes, job/worker e RF01–RF07) está **planejado** e será implementado nas próximas issues; os diagramas abaixo distinguem o que já existe do que é o alvo arquitetural.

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

Contorno definido para as próximas issues (Controllers + Form Requests + Actions de reembolso). Nesta issue existem apenas as rotas do starter kit (autenticação Fortify, dashboard e settings), que seguem o mesmo padrão Inertia (`Controller`/closure → `Inertia::render` → página React), além da Policy de `ReimbursementRequest` já pronta (seção 8).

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

Fluxo **planejado** para as próximas issues (Jobs, `ProcessRequest` e histórico de tentativas ainda não existem nesta base). A infraestrutura de fila Redis + Horizon já está pronta e o `ExpenseAnalyzer` puro (RF04) foi implementado na issue 05 — veja a seção 6.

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

## 6. Regras puras e validação (issue 05)

Esta issue entregou as regras puras de validação e análise de despesas (RF04), sem acesso ao banco, sem efeitos colaterais e sem `float`. As Actions, Form Requests do wizard, Job/Horizon e telas permanecem nas próximas issues; a Policy de `ReimbursementRequest` foi entregue na issue 07 (seção 8).

### 6.1. Validação de CPF com `laravellegends/pt-br-validator`

- Dependência `laravellegends/pt-br-validator:^12.0` (lock em `12.2.0`), com suporte declarado a Laravel 12; o provider `LaravelLegends\PtBrValidator\ValidatorProvider` é auto-descoberto pelo Composer e registra a regra `cpf` (e demais regras brasileiras) no validador.
- A validação usa **somente a regra oficial da biblioteca** `LaravelLegends\PtBrValidator\Rules\Cpf`, via string `'cpf'` ou instância `new Cpf`. Não existe `App\Rules\Cpf` nem reimplementação do cálculo de dígitos verificadores.
- A regra oficial remove caracteres não numéricos (`preg_replace('/\D/', '', ...)`) antes de calcular os dígitos, então aceita `529.982.247-25` e `52998224725`. Para impedir letras/símbolos extras (ex.: `52998224725abc`) e tipos não-string, o ponto de uso deve combinar formato estrito + regra da biblioteca:
  ```php
  ['bail', 'required', 'string', 'regex:/^(\d{3}\.\d{3}\.\d{3}-\d{2}|\d{11})$/D', 'cpf']
  ```
  O `bail` interrompe antes da regra da biblioteca quando `string`/`regex` falham, evitando que valores como array cheguem ao `preg_replace` interno da biblioteca. O modificador `D` da regex garante que uma quebra de linha final (`\n`) não seja aceita pela âncora `$` (que, sem `D`/`\z`, casa antes de um newline final). Espaços nas bordas **não** são aceitos pelo formato estrito; se o formulário permitir espaços, normalizar (`trim`) antes de validar.
- Mensagem padrão da biblioteca preservada em pt-BR: `O campo :attribute não é um CPF válido.`
- Persistência: o banco continua guardando somente os 11 dígitos (`cpf ~ '^[0-9]{11}$'`), snapshot da solicitação; máscara é apenas de entrada/exibição no ponto de uso. CPFs em testes são fictícios e numericamente válidos.

### 6.2. Regra `Money`

- `app/Rules/Money.php` implementa `ValidationRule` e reutiliza `MoneyCast::parse` (nenhum parser duplicado), aceitando somente string no formato brasileiro (`"150,00"`, `"1.234,56"`, `"R$ 1.234,56"`, espaços nas bordas e prefixo `R$` opcional). Conversão sempre em centavos inteiros, sem `float`.
- Regras: valor estritamente positivo (zero/negativo reprovam), no máximo 2 casas decimais, limite máximo seguro `Money::MAX_CENTS = 100_000_000_000` centavos (`R$ 1.000.000.000,00`), folgado dentro do `bigint`. Acima do limite a mensagem é `O campo :attribute não pode ultrapassar R$ 1.000.000.000,00.`
- Rejeita `float`, inteiro PHP, array, booleano, nulo, vazio/espaços (a regra declara `public bool $implicit = true` para também rodar em vazios), texto inválido, formato americano, mais de 2 casas e valores acima do limite. Valores com ponto de milhar sem vírgula decimal (ex.: `10.999`) são rejeitados como formato inválido para evitar ambiguidade com decimal americano de três casas; o `MoneyCast` isolado continua aceitando `1.234` como milhar.
- Mensagens pt-BR testadas via `Validator::make`: `O campo :attribute deve estar no formato 1.234,56.`, `O campo :attribute deve ser maior que zero.` e a mensagem de limite acima.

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
  Casts/MoneyCast.php       # texto BR ↔ centavos inteiros (sem float)
  Domain/                   # ExpenseAnalyzer, ExpenseVerdict, ExpenseAnalysis (RF04 puro)
  Enums/                    # RequestStatus, ExpenseCategory, ExpenseResult, RejectionReason, AttemptStatus
  Http/Controllers/         # controllers (settings no starter kit; domínio nas próximas issues)
  Http/Middleware/          # HandleAppearance, HandleInertiaRequests
  Http/Requests/Settings/   # Form Requests do starter kit
  Models/                   # User, ReimbursementRequest, Expense, ProcessingAttempt (HasUuids)
  Policies/                 # ReimbursementRequestPolicy (view/update/submit/retry por dono × status)
  Providers/                # App, Fortify e Horizon
  Rules/Money.php           # regra de valor monetário brasileiro positivo (reutiliza MoneyCast::parse)
config/
  app.php                   # defaults pt_BR/en/pt_BR e timezone America/Sao_Paulo via env
  horizon.php               # configuração publicada do Horizon
lang/
  pt_BR/                    # auth, passwords, pagination, validation e attributes em pt-BR
database/
  factories/                # User, ReimbursementRequest, Expense, ProcessingAttempt
  migrations/               # base do starter kit (users/sessions ajustados) + domínio (requests, expenses, attempts)
  seeders/                  # DatabaseSeeder, DemoUserSeeder, ReimbursementRequestSeeder
resources/
  js/app.tsx                # entrada Inertia + import.meta.glob lazy das páginas
  js/pages/**               # páginas React (Inertia) com textos visíveis em pt-BR
  js/components/**          # componentes shadcn/ui e shared (labels/aria em pt-BR)
  css/app.css               # Tailwind 4
tests/
  Pest.php                  # configuração Pest (Feature/Unit estendem Tests\TestCase)
  TestCase.php              # withoutVite() + helper Fortify
  Unit/                     # Example, EnumsTest, MoneyCastTest, CpfValidationTest, MoneyTest
  Unit/Domain/              # ExpenseAnalyzerTest
  Feature/                  # suíte base, Database/ConstraintsTest, Models/ModelsTest, ReimbursementRequestSeederTest
  Feature/Policies/         # ReimbursementRequestPolicyTest (matriz dono × status)
  Feature/LocalizationTest.php # defaults pt_BR/timezone, validador e fluxos Fortify
.github/workflows/tests.yml # CI (PostgreSQL 18, PHP 8.4, Node 22)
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
- **Escopo**: controllers, rotas e Form Requests de reembolso continuam nas próximas issues e deverão chamar `authorize`/`Gate`/`can` apoiados nesta Policy; nenhum endpoint de usuários/departamentos é exposto.

### 8.2. Localização backend e timezone

- `config/app.php` mantém overrides por `.env` com defaults pt-BR: `APP_LOCALE` → `pt_BR`, `APP_FALLBACK_LOCALE` → `en`, `APP_FAKER_LOCALE` → `pt_BR` e `APP_TIMEZONE` → `America/Sao_Paulo`. O `.env.example` já trazia os valores e não foi alterado; o `.env` local continua não versionado.
- `lang/pt_BR/` contém `auth.php` (`failed`, `password`, `throttle`), `passwords.php` (`reset`, `sent`, `throttled`, `token`, `user`), `pagination.php` (`previous`, `next`) e `validation.php` completo para as regras do Laravel 12 (incluindo `password.*` e regras de tamanho/array/arquivo), com `custom` vazio e `attributes` pt-BR para `name`, `email`, `password`, `password_confirmation`, `current_password`, `cpf`, `requester_name`, `justification`, `department`, `expenses`, `amount`, `spent_on`, `category`, `description`, `receipt_number`, `notes`, `code`, `recovery_code` e `token`.
- Fortify, broker de senhas, `Validator` e as regras `Cpf`/`Money` passam a produzir mensagens em pt-BR coerentes com o glossário do projeto (ex.: `O campo CPF não é um CPF válido.`, `O campo valor deve ser maior que zero.`, `Essas credenciais não correspondem aos nossos registros.`, `A confirmação do campo senha não confere.`).
- `tests/Feature/LocalizationTest.php` cobre os defaults de locale/fallback/faker/timezone, mensagens de regras comuns/domínio e fluxos reais Fortify (login inválido, registro obrigatório/inválido/confirmação, solicitação de reset obrigatória/inválida/inexistente, token inválido, confirmação divergente e senha atual incorreta).
- **Frontend**: os textos visíveis das telas existentes do starter kit (auth, settings, componentes compartilhados, layouts, dashboard e welcome) foram traduzidos para pt-BR literal, sem framework de i18n (aplicação de país único) e sem alterar comportamento, rotas, props, imports, estrutura ou estilos. Acessibilidade também foi traduzida (`aria-label` de aparência para `Aparência`, `Mostrar senha`, `Fechar`, `Carregando`, `Alternar barra lateral`, etc.); termos próprios/técnicos como Laravel, GitHub, React e Laracasts permanecem. Valores persistidos (`light`, `dark`, `system` em cookie/localStorage e o cookie `appearance`) não mudaram — apenas os rótulos visíveis passaram a Claro/Escuro/Sistema e o dashboard a “Painel”; as expectativas dos testes Vitest foram atualizadas mantendo todos os cenários.

## 9. Fora do escopo desta issue (próximas issues)

- Actions (`SaveDraft`, `SubmitRequest`, `ProcessRequest`, `RetryRequest`), Form Requests do wizard e controllers/rotas de reembolso (a Policy de `ReimbursementRequest` já está pronta na seção 8).
- Wizard de 3 etapas (salvar/retomar rascunho, revisão e envio), listagem com filtros/paginação/polling, detalhes e ação de reprocessar.
- Job de processamento, worker/Horizon do fluxo de reembolso, envio/retry atômicos e simulação de falha técnica (`REIMBURSEMENT_SIMULATE_FAILURE`).
- Testes de IDOR/concorrência, testes de fila via worker real, frontend de reembolso e E2E com Pest Browser.
