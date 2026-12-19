# Instalação e execução

Sistema de Solicitação e Processamento de Reembolsos — Laravel 12 + Inertia + React.

O caminho recomendado usa **Docker (Laravel Sail)**: sobe a aplicação, o PostgreSQL, o Redis e o worker
(Horizon) com um comando, sem instalar PHP, Composer ou Node na máquina. Há também um roteiro
[sem Docker](#8-execução-sem-docker).

Sumário:

1. [Pré-requisitos](#1-pré-requisitos)
2. [Instalação (Docker / Sail)](#2-instalação-docker--sail)
3. [Banco de dados](#3-banco-de-dados)
4. [Frontend e backend](#4-frontend-e-backend)
5. [Fila e worker](#5-fila-e-worker)
6. [Testes](#6-testes)
7. [Reproduzir uma falha técnica](#7-reproduzir-uma-falha-técnica)
8. [Execução sem Docker](#8-execução-sem-docker)
9. [Credenciais de demonstração](#9-credenciais-de-demonstração)
10. [Decisões de arquitetura](#10-decisões-de-arquitetura)
11. [Modelo de dados (diagrama ER)](#11-modelo-de-dados-diagrama-er)
12. [Limitações conhecidas](#12-limitações-conhecidas)

---

## 1. Pré-requisitos

| Ferramenta | Versão | Observação |
| --- | --- | --- |
| Docker Engine + Docker Compose v2 | Docker 24+ | Docker Desktop no macOS/Windows |
| Git | qualquer recente | |
| Sistema | Linux, macOS ou **Windows com WSL2** | No Windows, rode os comandos dentro do WSL2 (o script `sail` não roda no PowerShell nem no Git Bash) |

Versões usadas dentro dos containers (não precisam estar instaladas na máquina):

| Componente | Versão |
| --- | --- |
| PHP | 8.4 |
| Laravel | 12.x |
| Inertia / React / TypeScript | 2.x / 19 / 5.x (starter kit oficial de React) |
| Tailwind CSS / shadcn/ui | 4.x |
| PostgreSQL | 18 |
| Redis | 7+ (`redis:alpine`) |
| Laravel Horizon | 5.x |
| Node.js | 24 (imagem do Sail) |
| Pest | 4.x |

> **Windows:** para melhor desempenho, clone o projeto dentro do sistema de arquivos do WSL2
> (ex.: `~/projetos`), e não em `C:\` ou em pastas do OneDrive.

## 2. Instalação (Docker / Sail)

Todos os comandos abaixo são executados na raiz do projeto.

```bash
# 1. Clonar
git clone <url-do-repositorio> reembolsos
cd reembolsos

# 2. Variáveis de ambiente (o .env.example já vem configurado para o Sail)
cp .env.example .env

# 3. Dependências PHP, usando um container do Composer (não precisa de PHP local)
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php84-composer:latest \
    composer install --ignore-platform-reqs

# 4. Subir os containers: app, horizon (worker), pgsql e redis
#    Na primeira vez a imagem é construída e leva alguns minutos.
./vendor/bin/sail up -d

# 5. Chave da aplicação
./vendor/bin/sail artisan key:generate
```

> O `-u "$(id -u):$(id -g)"` faz o `vendor/` pertencer ao seu usuário. Sem ele, os arquivos ficam
> com o root e o Composer/Pest dentro do Sail não conseguem gravar neles depois.

Dica: crie um alias para não digitar `./vendor/bin/sail` sempre:

```bash
alias sail='sh $([ -f sail ] && echo sail || echo vendor/bin/sail)'
```

## 3. Banco de dados

O PostgreSQL sobe junto com o Sail (`DB_HOST=pgsql`, usuário `sail`, senha `password`, banco `laravel`).
Na primeira inicialização o Sail também cria o banco `testing`, usado pelos testes.

```bash
# Cria as tabelas e os dados fictícios (usuários e solicitações em todos os status)
./vendor/bin/sail artisan migrate --seed

# Para recomeçar do zero a qualquer momento
./vendor/bin/sail artisan migrate:fresh --seed
```

Acesso por um cliente de banco (DBeaver, TablePlus etc.): host `127.0.0.1`, porta `5432`,
banco `laravel`, usuário `sail`, senha `password`.

## 4. Frontend e backend

O backend (PHP) já está rodando desde o `sail up`. Falta compilar o frontend (React + TypeScript). O
build também gera, com o Wayfinder, as funções TypeScript das rotas do Laravel; por isso ele roda com os
containers no ar:

```bash
./vendor/bin/sail npm install
./vendor/bin/sail npm run build     # build de produção
# ou, durante o desenvolvimento, com recarga automática:
./vendor/bin/sail npm run dev
```

Depois de configurar o `.env`, reinicie o worker para ele ler a chave e as configurações:

```bash
./vendor/bin/sail restart horizon
```

Acesse **http://localhost** e entre com as [credenciais de demonstração](#9-credenciais-de-demonstração).

> Se a porta 80 já estiver em uso, defina `APP_PORT=8080` e `APP_URL=http://localhost:8080` no `.env`
> e rode `./vendor/bin/sail up -d` de novo.
> No Windows, se `localhost` cair em outro servidor web, use `http://127.0.0.1`.

Para parar tudo: `./vendor/bin/sail down` (os dados do banco ficam no volume do Docker).

## 5. Fila e worker

- **Driver:** Redis (`QUEUE_CONNECTION=redis` no `.env.example`).
- **Worker:** Laravel Horizon, no serviço `horizon` do `compose.yaml`. Ele **já inicia com o `sail up`**;
  não é preciso abrir outro terminal.
- **Painel:** **http://localhost/horizon** (liberado em `APP_ENV=local`), com jobs pendentes, concluídos e
  com falha.

Comandos úteis:

```bash
./vendor/bin/sail logs -f horizon      # acompanhar o worker
./vendor/bin/sail restart horizon      # obrigatório depois de alterar código ou .env
./vendor/bin/sail stop horizon         # parar o worker
./vendor/bin/sail start horizon        # iniciar o worker
```

Alternativa sem Horizon: o código funciona igual com `QUEUE_CONNECTION=database`. Nesse caso, o worker é
`./vendor/bin/sail artisan queue:work` (ou `php artisan queue:work` fora do Docker).

**Worker parado:** a aplicação continua funcionando. Pare o worker (`sail stop horizon`), envie uma
solicitação e veja que ela fica em "Aguardando processamento". Ao iniciar o worker de novo
(`sail start horizon`), ela é processada e a tela atualiza sozinha.

## 6. Testes

```bash
./vendor/bin/sail artisan test          # suíte completa (Pest), no banco PostgreSQL "testing"
./vendor/bin/sail artisan test --filter=ExpenseAnalyzer   # só um grupo
./vendor/bin/sail bin pint --test       # padrão de código (PHP)
./vendor/bin/sail npm run types:check   # tipos do frontend (rode depois de um build)
```

Os testes usam o PostgreSQL de verdade (CHECK constraints, `jsonb` e `lockForUpdate` dependem dele) e a
fila `sync` ou `Queue::fake()`. As telas são testadas pelo lado do servidor: `assertInertia` confere qual
tela React é aberta e os dados que ela recebe (totais, motivos de reprovação, permissões, polling).

O workflow do GitHub Actions (`.github/workflows/tests.yml`) roda, a cada push e pull request, o build do
frontend, a checagem de tipos (`tsc`), o Pint e a suíte completa com PHP 8.4 e PostgreSQL 18.

Onde estão os cenários pedidos no enunciado:

| Cenário obrigatório | Arquivo(s) |
| --- | --- |
| Validação dos dados da solicitação | `tests/Feature/Reimbursements/ReimbursementFormTest.php`, `tests/Unit/CpfTest.php`, `tests/Unit/MoneyCastTest.php` |
| Cadastro com múltiplas despesas | `ReimbursementFormTest.php`, `SaveDraftTest.php` |
| Persistência e retomada de rascunho | `ReimbursementFormTest.php`, `SaveDraftTest.php` |
| Envio para a fila | `SubmitRequestTest.php` |
| Regras de negócio e cálculo dos totais | `tests/Unit/Domain/ExpenseAnalyzerTest.php`, `ProcessReimbursementRequestTest.php` |
| Reprovação por valor, data futura e comprovante duplicado | `ExpenseAnalyzerTest.php` (datasets) |
| Prevenção de processamento duplicado | `SubmitRequestTest.php`, `ProcessReimbursementRequestTest.php`, `RetryRequestTest.php` |
| Restrições de acesso entre usuários | `ReimbursementRequestPolicyTest.php`, `ReimbursementListTest.php`, `ReimbursementShowTest.php`, `ReimbursementFormTest.php` |
| Falha técnica e reprocessamento | `ProcessReimbursementRequestTest.php`, `RetryRequestTest.php`, `ReimbursementShowTest.php` |
| Listagem com filtros, paginação e atualização automática | `ReimbursementListTest.php` |

## 7. Reproduzir uma falha técnica

A variável `REIMBURSEMENT_SIMULATE_FAILURE` faz o job falhar em toda tentativa. Ela **só tem efeito com
`APP_ENV=local`** e é ignorada em qualquer outro ambiente.

1. No `.env`, defina `REIMBURSEMENT_SIMULATE_FAILURE=true` e reinicie o worker:
   ```bash
   ./vendor/bin/sail restart horizon
   ```
2. Entre na aplicação, crie uma solicitação e clique em **Enviar solicitação**.
3. A tela de detalhes mostra "Aguardando processamento" e "Processando". O job tenta **3 vezes**
   (imediatamente, depois de 10 s e depois de 30 s). Após uns 45 s a situação muda sozinha para **Falha**.
4. Confira:
   - na tela de detalhes, o histórico de tentativas com a mensagem de erro de cada uma;
   - em `storage/logs/laravel.log`, a linha `Falha ao processar solicitação de reembolso.`;
   - em http://localhost/horizon, a aba **Failed Jobs**.
5. Volte a flag para `false`, reinicie o worker (`./vendor/bin/sail restart horizon`) e clique em
   **Reprocessar** na tela de detalhes. A solicitação volta para a fila e termina como **Processada**,
   com uma nova tentativa no histórico.

Os seeders também criam uma solicitação já em **Falha** para o usuário demo, que pode ser reprocessada
direto (com a flag em `false`).

## 8. Execução sem Docker

Requisitos: PHP 8.4 com as extensões `pdo_pgsql`, `mbstring`, `intl`, `bcmath` e `redis` (esta última só
se usar Redis), Composer 2, Node.js 20+, PostgreSQL 15+ e, opcionalmente, Redis 7+.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

No `.env`, ajuste:

```dotenv
DB_HOST=127.0.0.1
DB_USERNAME=<seu usuário>
DB_PASSWORD=<sua senha>
REDIS_HOST=127.0.0.1          # se usar Redis
# ou, sem Redis:
QUEUE_CONNECTION=database
CACHE_STORE=database
```

```bash
createdb laravel && createdb testing     # ou crie os bancos pelo seu cliente
php artisan migrate --seed
npm install && npm run build
php artisan serve                        # http://127.0.0.1:8000
php artisan horizon                      # worker com Redis (outro terminal)
php artisan queue:work                   # ou worker com QUEUE_CONNECTION=database
php artisan test                         # testes (usam o banco "testing")
```

## 9. Credenciais de demonstração

Todas fictícias, criadas pelos seeders:

| E-mail | Senha | O que tem |
| --- | --- | --- |
| `demo@example.com` | `password` | Uma solicitação em cada situação: rascunho, aguardando, processada (com exemplos dos três motivos de reprovação) e falha (com 3 tentativas registradas) |
| `outro@example.com` | `password` | Um rascunho e uma solicitação aguardando. Serve para conferir que um usuário não vê as solicitações do outro |

Também é possível criar uma conta nova pela tela de cadastro.

## 10. Decisões de arquitetura

> Para uma explicação passo a passo, com diagramas e exemplos, veja o [ARQUITETURA.md](ARQUITETURA.md).

**Stack: Laravel 12 + Inertia 2 + React 19 + TypeScript (starter kit oficial de React).** O starter kit
entrega autenticação completa e testada (cadastro, login, logout, recuperação de senha via Fortify), além
do layout com shadcn/ui. Com o Inertia, as telas são componentes React, mas as rotas, a validação, a
autorização e as regras continuam no Laravel: os controllers devolvem as páginas com os dados já prontos,
**sem uma API REST separada**. O Wayfinder gera funções TypeScript tipadas para as rotas do Laravel, então
um endereço errado vira erro de compilação. O que é puramente de cliente (máscaras de CPF e valor, total
das despesas atualizado enquanto se digita) fica no React.

**Camadas: React (telas) → Controllers + Form Requests → Actions → Models, com as regras em `app/Domain`.**

- As telas (`resources/js/pages/reimbursements`: `form.tsx`, `index.tsx`, `show.tsx`) só exibem e coletam
  dados.
- O `ReimbursementRequestController` e os Form Requests (`app/Http/Requests/Reimbursements`) validam no
  servidor e checam a Policy antes de chamar as Actions.
- As Actions (`app/Actions`) são os casos de uso: `SaveDraft`, `SubmitRequest`, `ProcessRequest` e
  `RetryRequest`.
- O `ExpenseAnalyzer` (`app/Domain`) aplica as regras do RF04 **sem acessar o banco**. Por isso pode ser
  testado com datasets puros.

Evitei Repository Pattern, DTOs genéricos e camadas extras: o Eloquent já é a camada de persistência.

**Dinheiro em centavos (`bigint`), nunca `float`.** O `MoneyCast` converte "1.234,56" ↔ `123456`
manipulando texto e inteiros, sem passar por ponto flutuante. A coluna tem `CHECK (amount_cents > 0)`.

**Situações e falha técnica.** `draft → pending → processing → processed | failed`. A situação `failed`
é só para erro técnico; despesa reprovada não é falha.

**Envio e reprocessamento sem duplicidade.**

- Envio: `UPDATE ... WHERE status = 'draft'` atômico, que exige pelo menos uma despesa. Se afetar 0 linhas
  (duplo clique, duas abas), nada acontece e nenhum job é criado.
- Reprocessar: segue a mesma ideia, com `failed → pending`.
- O job é despachado com `afterCommit()`, para o worker nunca ler um estado ainda não gravado.

**Job resiliente e idempotente (`ProcessReimbursementRequest`).**

- `$tries = 3` com backoff de 10, 30 e 60 s.
- Middleware `WithoutOverlapping(id)`: dois workers nunca processam a mesma solicitação. Uma cópia
  duplicada é descartada, e o lock expira sozinho se um worker morrer.
- A análise roda numa **única transação** com `lockForUpdate()`: ou grava todos os resultados e totais,
  ou nada. Uma interrupção no meio não deixa dados pela metade.
- Se a solicitação já está processada, o job sai sem fazer nada. Repetir o job não duplica resultados.
- Cada tentativa é gravada em `processing_attempts`, com início, fim e erro, inclusive as que falham.
- `failed()` marca a solicitação como Falha e registra o erro no log.

**Rascunho salvo a cada "Avançar".** Cada etapa do wizard é validada no servidor antes de salvar. O
rascunho ganha um endereço próprio (`/solicitacoes/{id}/editar?etapa=2`), e o dashboard lista os
rascunhos para retomar. Depois do envio, a Policy bloqueia qualquer edição.

**Autorização sempre por Policy** (`ReimbursementRequestPolicy`): ver, editar, enviar e reprocessar só
o dono, e cada ação só na situação certa. As consultas partem sempre de
`$request->user()->reimbursementRequests()`. Todas as rotas do sistema ficam atrás do middleware `auth`.

**Isolamento por usuário na aplicação, sem RLS.** A aplicação usa um único usuário de banco, então o
isolamento fica no Laravel (middleware, consultas a partir do usuário e Policy), com testes para cada
caso. O Row Level Security do PostgreSQL seria uma segunda barreira útil em sistemas multi-inquilino ou com
outros sistemas acessando o mesmo banco; aqui exigiria informar o usuário ao banco a cada requisição e
abrir uma exceção para o worker, sem ganho real para o escopo.

**Consultas sem N+1.** Os totais e as quantidades ficam gravados na solicitação, então a listagem não
precisa somar despesas. O índice `(user_id, status, created_at)` atende a listagem com os filtros de
situação e período.

**Acompanhamento em tempo real com o polling do Inertia (`usePoll`)**, ativo só enquanto há solicitação
aguardando ou processando na tela: a cada 3 s nos detalhes e 5 s na listagem. O servidor diz quando parar
(`shouldPoll`) e o polling para assim que o processamento termina.

**Redis + Horizon** para a fila, com o painel do Horizon como observabilidade. O código não depende do
Redis: funciona igual com `QUEUE_CONNECTION=database`.

**Protocolo `REE-AAAA-000123`**, gerado no envio a partir do id. É único sem precisar de sequência
extra.

**Interface.** Todas as telas estão em português e funcionam no celular: menu em gaveta (botão de
menu), filtros que rolam para o lado, wizard com barra de progresso e total fixo no rodapé. Os erros 403,
404, 419, 500 e 503 abrem uma página no mesmo visual do sistema (`resources/js/pages/error.tsx`); em modo
debug, os erros 5xx continuam mostrando o detalhe técnico do Laravel.

## 11. Modelo de dados (diagrama ER)

```mermaid
erDiagram
    users ||--o{ reimbursement_requests : "cria"
    reimbursement_requests ||--|{ expenses : "contém"
    reimbursement_requests ||--o{ processing_attempts : "registra"

    users {
        bigint id PK
        string name
        string email UK
        string password
        timestamp email_verified_at
    }

    reimbursement_requests {
        bigint id PK
        bigint user_id FK "ON DELETE RESTRICT"
        string protocol UK "nulo no rascunho"
        string status "draft | pending | processing | processed | failed"
        string requester_name
        char11 cpf "CHECK: só dígitos"
        string email
        string department
        text justification
        bigint total_requested_cents
        bigint total_approved_cents
        bigint total_rejected_cents
        int approved_count
        int rejected_count
        timestamp submitted_at
        timestamp processed_at
        timestamp created_at
        timestamp updated_at
    }

    expenses {
        bigint id PK
        bigint reimbursement_request_id FK "ON DELETE CASCADE"
        string category "food | transport | lodging | fuel | office_supplies | other"
        string description
        date spent_on
        bigint amount_cents "CHECK > 0"
        string receipt_number
        text notes "opcional"
        string result "approved | rejected | nulo"
        jsonb rejection_reasons "nulo se aprovada"
        timestamp created_at
        timestamp updated_at
    }

    processing_attempts {
        bigint id PK
        bigint reimbursement_request_id FK "ON DELETE CASCADE"
        smallint attempt
        string status "running | succeeded | failed"
        timestamp started_at
        timestamp finished_at
        text error
    }
```

Índices além das chaves: `reimbursement_requests (user_id, status, created_at)`,
`reimbursement_requests.protocol` (único), `expenses.reimbursement_request_id` e
`processing_attempts.reimbursement_request_id`.

Fluxo do processamento:

```mermaid
sequenceDiagram
    actor U as Usuário
    participant W as Tela (React + Inertia)
    participant DB as PostgreSQL
    participant Q as Redis (fila)
    participant H as Horizon (worker)

    U->>W: Enviar solicitação
    W->>DB: UPDATE status = pending WHERE status = draft
    W-->>Q: dispatch(ProcessReimbursementRequest) após o COMMIT
    W-->>U: Tela de detalhes (Aguardando processamento)
    H->>Q: pega o job
    H->>DB: status = processing + registra a tentativa
    H->>DB: BEGIN, lockForUpdate, ExpenseAnalyzer, grava resultados e totais, COMMIT
    U->>W: usePoll a cada 3 s
    W-->>U: Processada (resultado, totais e motivos)
```

## 12. Limitações conhecidas

- **Windows:** o Sail precisa do WSL2. Fora dele, use o [roteiro sem Docker](#8-execução-sem-docker).
- **Sem testes automatizados de JavaScript:** os testes (Pest) cobrem o servidor, incluindo os dados que
  cada tela React recebe (`assertInertia`). O comportamento só de navegador (máscaras, total ao vivo,
  voltar de etapa sem perder o que foi digitado) foi verificado manualmente; o `tsc` no CI garante os
  tipos.
- **Exclusão de conta removida:** a FK `user_id` usa `RESTRICT`, porque solicitações de reembolso são
  histórico financeiro. Por isso a opção "Excluir conta" do starter kit foi retirada.
- **Categorias de despesa fixas:** Alimentação, Transporte, Hospedagem, Combustível, Material de escritório
  e Outros. O departamento é texto livre.
- **Reprocessar fica só na tela de detalhes**, não na listagem.
- **Sem upload de comprovantes**, como o próprio enunciado permite.
