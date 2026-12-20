# INSTALL.md — Sistema de Solicitação e Processamento de Reembolsos

> Documento de instalação e execução. Cobre a base Laravel 12 + React/Inertia, PostgreSQL, Redis, Horizon, fila, build do frontend, testes, Pint, tipos e CI (issue `[01] Infra base`), a camada de dados/enums/UUID/`MoneyCast`/seeders (issue `[03] Modelo de dados`), as regras puras CPF/`Money`/RF04 e a Policy/localização (issues `[05]`/`[07]`), o núcleo backend de solicitações — config, Form Requests, Actions, Job com retry/backoff/`failed()` e testes com fila real (issue `[10] Núcleo backend`) —, o fluxo HTTP/Inertia completo — rotas/controller, wizard 3 etapas, listagem com filtros/paginação/polling, detalhes/reprocessar e testes Pest/Vitest (issue `[12] Fluxo HTTP/Inertia`) — e a suíte E2E com Pest Browser/Playwright Chromium, validação manual com Redis/Horizon e CI atualizada (issue `[14] E2E`).
> A revisão final de entrega/PR ao upstream fica para a issue `[15]`.

## 1. Pré-requisitos e versões

| Ferramenta | Versão / observação |
| --- | --- |
| PHP | `^8.3` no `composer.json`; Docker/Sail e lerd configurados com **PHP 8.4** |
| Composer | 2.x |
| Node.js | 22.x (`node -v` → `v22.24.0` no ambiente local validado) |
| npm | 10+ (lockfile `package-lock.json` commitado; CI usa `npm ci`) |
| PostgreSQL | 18 (`postgres:18-alpine`) no Sail/CI; serviço PostgreSQL do lerd (v16) no modo local |
| Redis | `redis:alpine` no Sail; serviço Redis do lerd no modo local |
| Laravel | 12 (`laravel/framework` `^12.0`, validado em `v12.77.0`) |
| Inertia / React | Inertia 2 (`@inertiajs/react` `^2.3.7`), React 19 |
| Testes | Pest 4 (`pestphp/pest` `^4.0` + `pestphp/pest-plugin-laravel` `^4.0`); E2E com `pestphp/pest-plugin-browser` `^4.3` e Playwright fixado em `1.59.1` (Chromium apenas) |
| Docker | Docker Engine + Compose plugin (ou Podman + `podman-compose`) para o modo Sail |
| lerd | Opcional; ambiente local preferido neste repositório (`.lerd.yaml` versionado) |

O projeto foi importado do starter kit oficial `laravel/react-starter-kit` no commit `8f79a71dd98d81eb5c2f409f3426331cc0d30ded` (último commit oficial ainda em Laravel 12). Não use `laravel new` para recriar esta base: ele atualmente instala Laravel 13.

## 2. Modo 1 — lerd (desenvolvimento local preferido)

O arquivo `.lerd.yaml` é **versionado** e configura o site `reembolsos.test`, PHP 8.4, Node 22, framework Laravel `12` e os serviços `postgres` e `redis` do lerd. `.lerd.local.yaml`, `.php-version` e `.node-version` são configurações pessoais/geradas e não devem ser commitados.

### 2.1. Subir o lerd e registrar o site

```bash
# na raiz do repositório
lerd start
lerd service start postgres
lerd service start redis
lerd link reembolsos
```

No ambiente validado, `lerd link reembolsos` registrou o domínio `http://reembolsos.test` e os shims `php`/`node`/`composer`/`npm` passaram a usar PHP 8.4 e Node 22 para o projeto:

```bash
php -v   # PHP 8.4.x
node -v  # v22.x
```

### 2.2. Dependências

```bash
composer install --no-interaction --prefer-dist
npm ci
```

### 2.3. `.env` local e bancos do lerd

O `.env.example` versionado é o arquivo aprovado do projeto e aponta para o Sail (`DB_HOST=pgsql`, `REDIS_HOST=redis`). Para o lerd, crie o `.env` local (não versionado) e deixe o lerd ajustar os hosts/serviços:

```bash
cp .env.example .env
lerd env
```

O comando `lerd env` gera o `APP_KEY`, define `APP_URL=http://reembolsos.test` e troca os hosts para os containers do lerd (`DB_HOST=lerd-postgres`, `REDIS_HOST=lerd-redis`, `DB_USERNAME=postgres`, `DB_PASSWORD=lerd`, `MAIL_MAILER=smtp`/`MAIL_HOST=lerd-mailpit`). Ajuste o banco da aplicação para `laravel` (o `lerd env` tende a usar o nome do site):

```dotenv
DB_DATABASE=laravel
```

Crie os bancos `laravel` (aplicação) e `testing` (testes) no serviço PostgreSQL do lerd. Em um ambiente já pareado como o validado:

```bash
lerd db:create laravel --service postgres
podman exec lerd-postgres psql -U postgres -c 'CREATE DATABASE testing;'
```

> O PHP do lerd roda dentro do container `lerd-php84-fpm`; por isso o `.env` local usa `DB_HOST=lerd-postgres` e `REDIS_HOST=lerd-redis`. Se você executar ferramentas diretamente no host (fora do container), use `127.0.0.1` e a porta publicada do Redis (`6380` no lerd validado). Os comandos desta seção devem ser executados pelos shims `php`/`composer`/`npm` na raiz do projeto.

### 2.4. Banco, seeders, frontend e execução

```bash
php artisan migrate:fresh --seed

npm run build          # obrigatório antes de abrir a UI; também gera os tipos do Wayfinder
php artisan serve      # alternativa ao vhost do lerd; com o lerd use http://reembolsos.test
```

> **Importante (issue 03):** a migration base de `users`/`sessions` foi ajustada para incluir `users.uuid` único e `sessions.user_id varchar(36)` nullable indexado. Em um banco local criado nas issues anteriores, rode `php artisan migrate:fresh --seed` (comando **destrutivo** do banco de desenvolvimento local). O comando também funciona do zero em banco limpo. `php artisan migrate --seed` em banco novo continua válido; em banco antigo, é necessário `migrate:fresh`.

Abra `http://reembolsos.test` (ou o domínio mostrado por `lerd sites`).

#### Credenciais de demonstração (fictícias)

| Nome | E-mail | Senha | Observação |
| --- | --- | --- | --- |
| Maria Fernanda Lima | `demo@example.com` | `password` | usuário principal com 5 solicitações de demonstração |
| João Pedro Almeida | `outro@example.com` | `password` | segundo usuário com 2 solicitações, para provar isolamento |

Os dados criados por `DatabaseSeeder` → `DemoUserSeeder` + `ReimbursementRequestSeeder` são fictícios e idempotentes: executar `php artisan db:seed` novamente não duplica registros. Cenários criados:
- rascunho incompleto (sem despesas) e rascunho completo com despesas;
- solicitação processada com o exemplo do README (150+250+700+250 → total 1.350,00; aprovado 650,00; reprovado 700,00; 3 aprovadas/1 reprovada);
- solicitação processada com os 3 motivos de reprovação (valor acima do limite, data posterior ao processamento, comprovante repetido);
- solicitação em falha com 3 tentativas de processamento registradas;
- solicitações do segundo usuário (`outro@example.com`) para isolamento.

Worker/Horizon local (fila `redis`):

```bash
php artisan horizon
# em outro terminal:
php artisan horizon:status
# alternativa sem Horizon:
php artisan queue:work redis
```

O núcleo backend já inclui o Job `ProcessReimbursementRequest`, as Actions `SaveDraft`/`SubmitRequest`/`ProcessRequest`/`RetryRequest` e a reprodução de falha técnica descrita na seção 3.5.

Telas e rotas de solicitações (issue 12), autenticadas e verificadas:
- `/reimbursement-requests` — listagem com filtros de situação/período, paginação, tabela/cards e polling automático enquanto houver solicitações `pending`/`processing` (pausa com a aba oculta);
- `/reimbursement-requests/create` — wizard de 3 etapas (Identificação, Despesas, Revisão) com salvamento de rascunho e envio; asterisco vermelho nos obrigatórios, campos com formato usam máscara durante a digitação (CPF `000.000.000-00`, valor `1.234,56` com prefixo visual `R$`, data `dd/mm/aaaa` com botão de calendário e conversão para `Y-m-d` no envio) e validação alinhada client/server; o limite RF04 exibido no alerta vem do backend (`amountLimitLabel`, derivado de `ExpenseAnalyzer::AMOUNT_LIMIT_CENTS`/`MoneyCast`);
- `/reimbursement-requests/{uuid}/edit` — retomada/edição de rascunho e envio para processamento;
- `/reimbursement-requests/{uuid}` — detalhes com totais/contagens, despesas aprovadas/reprovadas com motivos, histórico de tentativas e ação “Reprocessar” para solicitações `failed` do dono;
- item “Solicitações” na sidebar e CTA no painel. O acesso a solicitações de outro usuário retorna 403 e UUID inexistente retorna 404.

### 2.5. Testes e portões no modo lerd

```bash
php artisan test                 # suíte Unit + Feature (não exige Chromium)
vendor/bin/pint --test
npm run build
npm run types:check
```

`npm run types:check` deve rodar **depois** de `npm run build`, pois o plugin do Wayfinder gera `resources/js/actions`, `resources/js/routes` e `resources/js/wayfinder` durante o build (pastas ignoradas pelo Git).

Para executar a suíte E2E (Pest Browser + Playwright Chromium) no modo lerd:

```bash
npm run build                    # obrigatório antes do E2E (serve os assets reais)
npx playwright install chromium  # uma vez por ambiente
composer test:e2e                # equivale a: php artisan test --testsuite=Browser
```

O Playwright está fixado em `1.59.1` por compatibilidade com o `run-server` do `pest-plugin-browser` `4.3.1`; versões mais novas encerram o servidor quando o `stdin` do processo é fechado pelo Symfony Process. A suíte Browser usa o banco PostgreSQL `testing` isolado (`RefreshDatabase`), fila `database` e SSR desabilitado, e captura screenshots apenas em falha em `tests/Browser/Screenshots/` (ignorado pelo Git).

## 3. Modo 2 — Sail / Docker Compose (reprodutível / CI)

O `compose.yaml` versionado define:

- `laravel.test`: aplicação PHP 8.4 (Sail runtime 8.4), portas `APP_PORT` e `VITE_PORT`;
- `horizon`: mesma imagem/volume da aplicação, comando `php artisan horizon`, iniciado após `pgsql` e `redis` saudáveis;
- `pgsql`: `postgres:18-alpine`, volume persistente `sail-pgsql` montado em `/var/lib/postgresql` (layout do PostgreSQL 18+), porta `FORWARD_DB_PORT`, healthcheck `pg_isready`, script de init do Sail que cria o banco `testing`;
- `redis`: `redis:alpine`, volume `sail-redis`, porta `FORWARD_REDIS_PORT`, healthcheck `redis-cli ping`.

### 3.1. Preparar dependências e `.env`

O `.env.example` já vem com os valores do Sail: `DB_CONNECTION=pgsql`, `DB_HOST=pgsql`, `DB_DATABASE=laravel`, `DB_USERNAME=sail`, `DB_PASSWORD=password`, `REDIS_HOST=redis`, `REDIS_PORT=6379`, `SESSION_DRIVER=file`, `CACHE_STORE=redis`, `QUEUE_CONNECTION=redis`, `APP_TIMEZONE=America/Sao_Paulo`, `REIMBURSEMENT_SIMULATE_FAILURE=false` e as portas `APP_PORT=80`, `FORWARD_DB_PORT=5432`, `FORWARD_REDIS_PORT=6379`.

```bash
cp .env.example .env

# Se não houver Composer no host, instale as dependências PHP em container:
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravel/sail:8.4 \
    composer install --no-interaction --prefer-dist --optimize-autoloader
```

Com Composer local, basta `composer install --no-interaction --prefer-dist`.

### 3.2. Subir os containers e configurar o banco

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan key:generate
./vendor/bin/sail artisan migrate:fresh --seed
```

> Em volume novo, `migrate:fresh --seed` cria o schema já com `users.uuid` e `sessions.user_id varchar(36)` e popula os dados fictícios de demonstração (`demo@example.com` / `password`, `outro@example.com` / `password`). Em volume preexistente das issues anteriores, `migrate:fresh --seed` também é necessário porque a migration base foi ajustada (ação **destrutiva** dos dados locais); para reaplicar apenas os seeders sem apagar o banco, use `./vendor/bin/sail artisan db:seed` (idempotente).

O serviço `pgsql` cria automaticamente o banco `laravel` e o banco `testing` (script `vendor/laravel/sail/database/pgsql/create-testing-database.sql` montado em `/docker-entrypoint-initdb.d/`). Em um volume já existente, crie o banco de testes manualmente se necessário:

```bash
./vendor/bin/sail exec pgsql createdb -U sail testing
```

### 3.3. Frontend e build

```bash
./vendor/bin/sail npm ci        # ou: ./vendor/bin/sail npm install (se precisar atualizar o lockfile)
./vendor/bin/sail npm run build # obrigatório antes de abrir a UI e antes do types:check
./vendor/bin/sail npm run types:check
```

Abra `http://localhost` (ou `http://localhost:APP_PORT` se alterar `APP_PORT`).

### 3.4. Horizon e fila

O serviço `horizon` sobe junto com `sail up -d` e executa `php artisan horizon` com a mesma imagem da aplicação. A fila padrão é `redis` (`QUEUE_CONNECTION=redis`), o cache é `redis` e as sessões são em arquivo (`SESSION_DRIVER=file`), conforme `.env.example`.

```bash
./vendor/bin/sail logs -f horizon
./vendor/bin/sail restart horizon
```

Com `APP_ENV=local`, o painel fica disponível em `http://localhost/horizon` (ou `http://localhost:APP_PORT/horizon`). Em produção, configure o gate de autorização em `app/Providers/HorizonServiceProvider.php`.

### 3.5. Reprodução de falha técnica e reprocessamento (RF07)

O `config/reimbursement.php` define `simulate_failure` via `REIMBURSEMENT_SIMULATE_FAILURE` (default `false`), `job_tries` (default `3`) e `job_backoff` (default `[5, 15]` segundos). Os testes sobrescrevem esses valores com `config([...])` antes do dispatch (por exemplo, backoff `[0, 0]` e `job_tries` `3`).

Com o worker rodando (`php artisan horizon` ou `php artisan queue:work redis` no lerd; `./vendor/bin/sail artisan queue:work redis` ou o serviço `horizon` no Sail), um envio/retry executa o Job em background:

1. Para simular erro técnico em ambiente local, ajuste `.env`:
   ```dotenv
   REIMBURSEMENT_SIMULATE_FAILURE=true
   ```
   e recarregue a config (`php artisan config:clear`). Cada tentativa registra um `ProcessingAttempt` com `status=failed`, `finished_at` e `error` contendo “Falha técnica simulada…”, mantendo a solicitação em `processing` durante o retry automático. Esgotadas as tentativas (`job_tries`), o worker chama `failed()` do Job: a solicitação passa para `failed`, o erro vai para `Log::error` (com `request_uuid` e mensagem) e o job entra em `failed_jobs`. Na tela de detalhes, o frontend recebe apenas uma mensagem genérica sanitizada; o texto técnico bruto permanece no banco/logs.
2. Desligue a simulação (`REIMBURSEMENT_SIMULATE_FAILURE=false`), rode `php artisan config:clear` e reprocesse via `RetryRequest` (dono + status `failed` → `pending`, `processed_at` limpo, histórico de tentativas preservado) com o worker ativo: a nova tentativa conclui em `processed` com resultados/totais do RF04. Reprovações de despesa (RF04) por si só nunca levam a solicitação a `failed`.
3. A suíte automatizada cobre o fluxo sem depender de worker externo: os testes usam `QUEUE_CONNECTION=database` (tabela `jobs`) e executam o worker real via `queue:work database --once`:
   ```bash
   php artisan test tests/Feature/ReimbursementRequests/ProcessingJobTest.php
   php artisan test tests/Feature/ReimbursementRequests/RetryRequestTest.php
   ```
   No Sail, prefixe com `./vendor/bin/sail artisan test ...`.

### 3.6. Testes e portões no modo Sail

```bash
./vendor/bin/sail artisan test                 # Unit + Feature (sem Chromium)
./vendor/bin/sail bin pint --test
./vendor/bin/sail npm run build
./vendor/bin/sail npm run types:check
./vendor/bin/sail npm run test:unit -- --reporter=dot
./vendor/bin/sail npm run lint:check
./vendor/bin/sail npm run format:check
./vendor/bin/sail npm run build:ssr

# E2E (Pest Browser + Playwright Chromium)
./vendor/bin/sail npm run build
./vendor/bin/sail npx playwright install --with-deps chromium   # uma vez por ambiente
./vendor/bin/sail composer test:e2e                            # ou: ./vendor/bin/sail artisan test --testsuite=Browser
```

Os testes usam o banco PostgreSQL `testing` configurado em `phpunit.xml` (`DB_CONNECTION=pgsql`, `DB_DATABASE=testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`). Host, porta, usuário e senha vêm do ambiente (`.env` local ou variáveis do job de CI). Os testes de processamento assíncrono sobrescrevem a fila para `database` e exercitam o worker real. O `defaultTestSuite="Unit,Feature"` no `phpunit.xml` mantém `php artisan test` independente de Chromium; a suíte `Browser` é executada por `--testsuite=Browser`/`composer test:e2e`. Em ambiente Docker Compose/Sail, o Chromium é instalado dentro do container da aplicação (`npx playwright install --with-deps chromium`), onde o Pest Browser inicia o `playwright run-server` a partir de `node_modules/.bin/playwright`.

## 4. Variáveis de ambiente relevantes

| Variável | Valor em `.env.example` | Observação |
| --- | --- | --- |
| `APP_URL` | `http://localhost` | No lerd, `lerd env` ajusta para `http://reembolsos.test` |
| `APP_LOCALE` / `APP_TIMEZONE` | `pt_BR` / `America/Sao_Paulo` | `config/app.php` lê `APP_TIMEZONE` (padrão `America/Sao_Paulo`) |
| `DB_CONNECTION` | `pgsql` | PostgreSQL |
| `DB_HOST` / `DB_PORT` | `pgsql` / `5432` | No lerd local: `lerd-postgres` (container) |
| `DB_DATABASE` | `laravel` | Testes sobrescrevem para `testing` via `phpunit.xml` |
| `DB_USERNAME` / `DB_PASSWORD` | `sail` / `password` | Credenciais locais de desenvolvimento do Sail |
| `SESSION_DRIVER` | `file` | Sessões em arquivo |
| `CACHE_STORE` | `redis` | Cache em Redis |
| `QUEUE_CONNECTION` | `redis` | Fila em Redis; driver `sync` não é usado no fluxo de processamento (testes de job usam `database`) |
| `REDIS_CLIENT` / `REDIS_HOST` / `REDIS_PORT` | `phpredis` / `redis` / `6379` | No lerd local: `REDIS_HOST=lerd-redis` |
| `REIMBURSEMENT_SIMULATE_FAILURE` | `false` | Simulação de falha técnica lida por `config/reimbursement.php` (usar em ambiente local/testes; ver seção 3.5) |
| `APP_PORT` / `FORWARD_DB_PORT` / `FORWARD_REDIS_PORT` | `80` / `5432` / `6379` | Portas publicadas no `compose.yaml` |

Nunca commite `.env`, `.lerd.local.yaml`, `vendor/`, `node_modules/`, `public/build/` ou segredos reais.

## 5. Frontend, bundle e `types:check`

- O resolver do Inertia usa `import.meta.glob('./pages/**/*.tsx')` (sem `eager`), gerando um chunk separado por página. O build validado gerou chunks de página incluindo `welcome`, `login`, `register`, `dashboard`, `settings/profile`, `settings/security`, `reimbursement-requests/{index,form,show}`.
- `vite.config.ts` separa o vendor em `react-vendor` (React/ReactDOM/scheduler) e `inertia-vendor` (`@inertiajs/*`) via `build.rollupOptions.output.manualChunks`, sem aumentar `chunkSizeWarningLimit`.
- Tamanhos reais do build validado (Vite 7.3.8, após a issue 12):
  - entrada da aplicação `app-*.js`: **102,41 kB** (gzip 35,27 kB);
  - `react-vendor-*.js`: **223,18 kB** (gzip 69,55 kB);
  - `inertia-vendor-*.js`: **232,04 kB** (gzip 78,66 kB);
  - `app-*.css`: **100,55 kB** (gzip 17,48 kB);
  - páginas de reembolso sob demanda: `form-*.js` **32,12 kB** (gzip 10,24 kB), `show-*.js` **21,88 kB** (gzip 7,51 kB) e `reimbursement-requests-*.js` **14,01 kB** (gzip 4,80 kB);
  - nenhum chunk individual ultrapassa 500 kB e o aviso de tamanho do Vite não aparece. O total inicial em JS (app + vendors) é ~557 kB minificados (~183 kB gzip), dividido em três chunks.
- `npm run build:ssr` compila também o entry SSR (`bootstrap/ssr/ssr.js` + assets) sem erro.
- Antes do `manualChunks`, a entrada `app-*.js` tinha 558,17 kB e o Vite emitia o aviso de chunk > 500 kB.
- `npm run types:check` (`tsc --noEmit`) requer o build prévio para que os arquivos tipados do Wayfinder existam.

## 6. Testes, Pest e Pint

- Suíte convertida para Pest 4 (`tests/Pest.php` estende `Tests\TestCase` em `Feature` e `Unit`); todos os cenários do starter kit foram mantidos (autenticação, registro, verificação de e-mail, confirmação/reset de senha, desafio 2FA, dashboard, perfil e segurança) e ajustados para UUID em `User`/verificação de e-mail.
- Testes da camada de dados (issue 03), todos rodando em PostgreSQL real (`testing`):
  - `tests/Unit/EnumsTest.php`: todos os cases e labels pt-BR dos 5 enums;
  - `tests/Unit/MoneyCastTest.php`: `format`/`parse`, round-trip, formatos aceitos/rejeitados, prefixo `R$`, milhar, centavos, negativo, limite `bigint` e precisão inteira sem float;
  - `tests/Feature/Database/ConstraintsTest.php`: CHECKs de CPF/`amount_cents`/totais/contagens/status/result, `protocol` único, FK `RESTRICT`/`CASCADE`, `UNIQUE (reimbursement_request_id, attempt)` e índices/colunas esperados;
  - `tests/Feature/Models/ModelsTest.php`: UUIDv7 como chave, `id` interno não exposto, relacionamentos, casts de enums/datas/money, fillable bloqueando campos sensíveis e estados das factories;
  - `tests/Feature/ReimbursementRequestSeederTest.php`: cenários dos seeders, isolamento entre usuários, idempotência e login com credenciais demo.
- Testes do núcleo backend de solicitações (issue 10), em `tests/Feature/ReimbursementRequests/`:
  - `FormRequestsTest.php`: regras/atributos pt-BR de `SaveDraftRequest` e `SubmitRequestRequest`, CPF mascarado obrigatório, `Money` + máscara canônica `1.234,56`, enum, data `Y-m-d` e RF04 não bloqueando a submissão;
  - `SaveDraftTest.php`: criação/atualização de rascunho, normalização de CPF, recálculo de total, substituição atômica de despesas, Policy e mass assignment;
  - `SubmitRequestTest.php`: transição `draft`→`pending`, protocolo único, UPDATE condicional, `afterCommit`, envio duplicado e autorização;
  - `ProcessingJobTest.php` e `RetryRequestTest.php`: Job com fila real (`QUEUE_CONNECTION=database` + `queue:work database --once`), exemplo de totais do README, motivos RF04, idempotência, `processing` órfão, falha simulada/retries/backoff/`failed()`/`Log::error`, `failed()` preservando `processed` e fluxo `failed → RetryRequest → worker → processed`.
- Testes do fluxo HTTP/Inertia (issue 12):
  - `HttpFlowTest.php`: convidado (rotas `auth`), listagem isolada por usuário com ordenação estável/filtros/período/combinações/query string/paginação/props sem `id`, create/edit e defaults/rascunho (`amountLimitLabel`), store/update/submit com erros pt-BR e flashes, negações IDOR/não-rascunho sem alterar dados, aceite de despesas RF04 no submit, show completo/motivos/tentativas/erro sanitizado/404, retry dono+failed/negações/duplicidade, dispatch com `Queue::fake()`/`Queue::assertPushed` e fluxo HTTP real com fila `database` + worker (`submit → processed → failed → retry → processed`);
  - Vitest: `resources/js/lib/__tests__/reimbursement.test.ts`, `resources/js/hooks/__tests__/use-conditional-polling.test.tsx` e `resources/js/components/__tests__/flash-message.test.tsx` (além da suíte existente).
- Testes E2E (issue 14), em `tests/Browser/` (somente Chromium, `RefreshDatabase` no PostgreSQL `testing`, determinísticos e sem sleeps arbitrários):
  - `AuthAndAccessTest.php`: login pt-BR/tema escuro, validação de credenciais, login `demo@example.com`/`password`, logout, dashboard e isolamento entre `demo` e `outro@example.com`;
  - `WizardTest.php`: asteriscos/obrigatórios, máscaras de CPF (`000.000.000-00`), valor (`1.234,56`) e data (`dd/mm/aaaa` com seletor), total ao vivo, revisão, salvar rascunho, retomar após recarregar e enviar para processamento;
  - `ListFiltersPollingTest.php`: filtros por situação/período, limpar filtros, estado vazio, paginação e `PollingIndicator` com atualização parcial (`router.reload`) sem recarregar a página inteira;
  - `DetailsAndRetryTest.php`: solicitação processada com totais/resultados/motivos, solicitação em falha com histórico sanitizado de tentativas, diálogo e ação “Reprocessar” (`failed → pending`) e bloqueio 403 de outro usuário;
  - `ErrorsAndResponsiveTest.php`: 404 no design system (pt-BR, dark, skip link “Pular para o conteúdo principal”) e navegação mobile 375 px com sidebar sheet sem overflow horizontal.
  - Estado validado: **5 testes E2E / 198 asserções** em Chromium; `composer test:e2e` (após `npm run build`).
- Total validado no estado atual: **435 testes / 2175 asserções** Pest em PostgreSQL (`Unit`+`Feature`, sem Browser) e **163 testes Vitest** verdes, além dos 5 fluxos E2E.
- `tests/TestCase.php` aplica `$this->withoutVite()` no `setUp()`, então `php artisan test` não depende de `public/build` existir. `tests/BrowserTestCase.php` (usado só em `tests/Browser/`) não chama `withoutVite()` e configura `queue.default=database` e `inertia.ssr.enabled=false`, pois o E2E precisa dos assets reais compostos pelo Vite e valida o estado `pending` sem worker externo.
- `tests/Pest.php` configura o Pest Browser com `inChrome()`, `inDarkMode()` e timeout de 15 s, sem modo headed por padrão; o Playwright está fixado em `1.59.1` no `package.json`/`package-lock.json`.
- Formatação PHP: `vendor/bin/pint --test` (preset `laravel`).
- Para validar banco/seeders manualmente no PostgreSQL local:
  ```bash
  php artisan migrate:fresh --seed
  php artisan db:seed   # repetir: deve ser idempotente (sem duplicar usuários/solicitações/despesas/tentativas)
  ```

## 7. CI (GitHub Actions)

O workflow `.github/workflows/tests.yml` roda em `push` e `pull_request`:

1. serviço `postgres:18-alpine` com banco `testing`, usuário `sail`/senha `password` e healthcheck `pg_isready`;
2. PHP 8.4 com extensões `pdo_pgsql`, `pgsql`, `redis`, `intl`, `bcmath` e `composer:v2`;
3. Node 22 com cache de npm; cache do Composer por `composer.lock`;
4. passos: `composer install` → `.env` + `key:generate` → `npm ci` → `npm run build` → `npm run types:check` → `npm run test:unit` → `vendor/bin/pint --test` → `php artisan test` (suíte `Unit,Feature`, sem Chromium) → `npx playwright install --with-deps chromium` → `php artisan test --testsuite=Browser` (E2E após o build).
5. extensões PHP: `pdo_pgsql`, `pgsql`, `redis`, `intl`, `bcmath` e `sockets` (exigida pelo `pest-plugin-browser`/Amp).

A execução real no GitHub Actions depende de fazer push; nesta execução o workflow foi apenas validado localmente (sintaxe YAML e comandos equivalentes). O ambiente de CI não usa `compose.yaml`: o PostgreSQL é um service container do próprio runner.

## 8. Troubleshooting

### Porta 80 em uso ou Windows/WSL2

- Erro comum: `Bind for 0.0.0.0:80 failed: port is already allocated` (ou conflito com nginx/lerd/outro serviço local).
- Solução no Sail: escolha outra porta no `.env` e ajuste a URL:

  ```dotenv
  APP_PORT=8080
  APP_URL=http://localhost:8080
  ```

  Depois recrie os serviços: `./vendor/bin/sail up -d` (ou `./vendor/bin/sail restart`). Se mudar `APP_URL`, rode `./vendor/bin/sail artisan config:clear`.
- Se você usa lerd ao mesmo tempo, pare o nginx do lerd (`lerd stop`) antes de subir o Sail na porta 80, ou mantenha o Sail na `8080` e acesse o lerd em `http://reembolsos.test`.
- No Windows com WSL2, mantenha o repositório dentro do filesystem do WSL (ex.: `~/projetos/...`) para evitar lentidão/permissões; use Docker Desktop com integração WSL2 e, se `localhost` não responder, habilite *mirrored networking* ou acesse via `http://127.0.0.1:8080`. Permissões de arquivo: se houver erro de escrita em `storage/`/`bootstrap/cache`, verifique o usuário do container (`WWWUSER`/`WWWGROUP` no `.env`/Compose) e rode `./vendor/bin/sail artisan storage:link` quando aplicável.
- Se o `pgsql` não ficar saudável, verifique `./vendor/bin/sail ps` e `./vendor/bin/sail logs pgsql`; em volumes antigos de PostgreSQL (<18), o caminho do volume mudou (`/var/lib/postgresql` no PostgreSQL 18+). Para recriar um volume de desenvolvimento: `./vendor/bin/sail down -v` (apaga os dados locais).

### Redis / Horizon

- `Horizon is inactive` significa apenas que o processo `php artisan horizon` não está rodando; no Sail ele é o serviço `horizon`, no lerd rode `php artisan horizon` em um terminal. Confira com `php artisan horizon:status`.
- A fila precisa de `QUEUE_CONNECTION=redis` e `REDIS_CLIENT=phpredis`; o container PHP 8.4 do Sail e o PHP do lerd já incluem a extensão `redis`. No CI ela é instalada via `shivammathur/setup-php`.

## 9. Seções a completar nas próximas issues

- **Regras de negócio e fluxo de reembolsos (RF01–RF07):** implementadas — camada de dados (issue 03), regras puras `Cpf`/`Money`/`ExpenseAnalyzer`, Policy/localização (issues 05/07), núcleo backend (issue 10: `config/reimbursement.php`, Form Requests, Actions e Job) e fluxo HTTP/Inertia completo (issue 12: rotas/controller, wizard 3 etapas, listagem com filtros/paginação/polling, detalhes/reprocessar e navegação “Solicitações”).
- **Reprodução de falha técnica e reprocessamento (RF07):** implementada no núcleo backend — passos em 3.5 (`REIMBURSEMENT_SIMULATE_FAILURE=true/false`, `job_tries=3`, `job_backoff=[5,15]`, `failed()`, `RetryRequest` e testes com worker real); o seed de demonstração contém uma solicitação em falha com 3 tentativas registradas e a tela de detalhes oferece a ação “Reprocessar”.
- **Credenciais de demonstração e seeders fictícios:** implementados na issue 03 — `demo@example.com` / `password` e `outro@example.com` / `password`, criados por `DemoUserSeeder` + `ReimbursementRequestSeeder` de forma idempotente (`php artisan migrate:fresh --seed`).
- **Testes E2E e validação manual (issue 14):** suíte Pest Browser/Playwright Chromium em `tests/Browser/` (5 fluxos, 198 asserções), script `composer test:e2e`, CI com instalação do Chromium e passo E2E, e validação manual via MCP `browse` em Docker Compose/Redis/Horizon (fluxo `submit → pending → processed` com polling, falha simulada `REIMBURSEMENT_SIMULATE_FAILURE=true → tentativas/backoff/failed → retry com simulação desligada → processed`, isolamento demo/outro, listagem/filtros/detalhes/403/404/mobile). Evidências locais (ignoradas pelo Git) em `.design/e2e-validation-report.md` e `.design/e2e-validation/`.
- **Limitações conhecidas:** o workflow de CI ainda não foi executado no GitHub (sem push nesta etapa; validado localmente com os mesmos comandos); `compose.yaml` foi validado com os containers locais ativos. O Playwright está fixado em `1.59.1` porque versões mais novas (ex.: `1.66.1`) encerram o `run-server` quando o Symfony Process fecha o `stdin`; revisar o pin ao atualizar o `pest-plugin-browser`. A suíte E2E usa fila `database` e não sobe worker no navegador (o processamento assíncrono real é validado em testes de Feature com worker real e na validação manual com Horizon).
