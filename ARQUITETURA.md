# ARQUITETURA.md — Sistema de Solicitação e Processamento de Reembolsos

> Documento inicial da arquitetura, referente à issue `[01] Infra base`.
> Nesta issue a aplicação contém apenas a base do starter kit oficial Laravel 12 + React/Inertia (autenticação, dashboard e settings), a infraestrutura PostgreSQL/Redis/Horizon, o ambiente local lerd, o build com code-splitting, a suíte Pest 4 e a CI.
> O fluxo de domínio (reembolsos, despesas, tentativas, Policy, wizard, listagem, detalhes e regras RF01–RF07) está **planejado** e será implementado nas próximas issues; os diagramas abaixo distinguem o que já existe do que é o alvo arquitetural.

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

### Decisões desta issue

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
- Sessões em arquivo (`SESSION_DRIVER=file`) não usam a tabela `sessions` no fluxo; a migration permanece do starter kit (a alteração de `sessions.user_id` para varchar(36) e UUID em `users` está reservada às próximas issues, conforme `.ai/rules/model.md`).
- Cache e fila em Redis (`phpredis`), monitorados pelo Horizon no ambiente local/Sail.

## 5. Estrutura de pastas relevante

```text
app/
  Actions/Fortify/          # ações do starter kit (criação/reset de usuário)
  Http/Controllers/         # controllers (settings no starter kit; domínio nas próximas issues)
  Http/Middleware/          # HandleAppearance, HandleInertiaRequests
  Http/Requests/Settings/   # Form Requests do starter kit
  Models/User.php           # model base do starter kit
  Providers/                # App, Fortify e Horizon
config/
  horizon.php               # configuração publicada do Horizon
database/
  migrations/               # migrations base do starter kit
  seeders/DatabaseSeeder.php
resources/
  js/app.tsx                # entrada Inertia + import.meta.glob lazy das páginas
  js/pages/**               # páginas React (Inertia)
  js/components/**          # componentes shadcn/ui e shared
  css/app.css               # Tailwind 4
tests/
  Pest.php                  # configuração Pest (Feature/Unit estendem Tests\TestCase)
  TestCase.php              # withoutVite() + helper Fortify
  Feature/**, Unit/**       # suíte base convertida para Pest 4
.github/workflows/tests.yml # CI (PostgreSQL 18, PHP 8.4, Node 22)
compose.yaml                # Sail: app, horizon, pgsql 18, redis + healthchecks
.lerd.yaml                  # site local lerd (reembolsos.test, PHP 8.4, Node 22)
INSTALL.md / ARQUITETURA.md # documentação
```

## 6. Fora do escopo desta issue (próximas issues)

- Models/migrations de `ReimbursementRequest`, `Expense`, `ProcessingAttempt`; enums de domínio; `HasUuids` em `User`/models; migration de `sessions.user_id` varchar(36).
- Policy de reembolso, wizard de 3 etapas, listagem com filtros/paginação/polling, detalhes e ação de reprocessar.
- Actions `SaveDraft`, `SubmitRequest`, `ProcessRequest`, `RetryRequest`, Job de processamento e `ExpenseAnalyzer` (RF04).
- Seeders de demonstração, simulação de falha técnica (`REIMBURSEMENT_SIMULATE_FAILURE`), testes de domínio/IDOR/concorrência e E2E com Pest Browser.
