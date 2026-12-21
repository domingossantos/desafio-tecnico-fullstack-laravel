# Instalação e execução

## Instalação com Docker (recomendado)

Requisito único: **Docker** (com Compose v2) em execução. Nada de PHP, Composer, Node, MySQL ou Redis na máquina: as dependências são instaladas dentro da imagem e o banco e a fila são containers.

Versões usadas: PHP 8.3 (com `phpredis`, `pdo_mysql`, `pcntl`), Composer 2, Node 22 (só para compilar os assets na imagem), MySQL 8.0 e Redis 7.

Um comando faz tudo, na ordem: constrói a imagem, **roda os testes em um container isolado**, **derruba esse container de teste** e só então sobe a aplicação (banco + web + worker). Se os testes falharem, a aplicação não sobe.

Linux / macOS:

```sh
./scripts/run.sh
```

Windows (PowerShell):

```powershell
.\scripts\run.ps1
```

Ao terminar: **http://localhost:8000** (login `ana@example.com` / `password`). O banco é migrado e populado pelos seeders automaticamente. O MySQL também fica acessível no seu computador em `127.0.0.1:3307` (banco `contabilix`, usuário `contabilix`, senha `secret`).

Outros comandos (mesmos nos dois scripts):

| Comando | O que faz |
|---|---|
| `run.sh` / `run.ps1` | testes → derruba o container de teste → sobe tudo |
| `run.sh test` | só roda os testes |
| `run.sh down` | para a aplicação, mantendo os dados do banco |
| `run.sh reset` | para a aplicação e apaga os dados do banco |

Serviços (`docker-compose.yml`): `db` (MySQL), `redis` (fila e cache), `app` (servidor em :8000), `worker` (Laravel Horizon, obrigatório: sem ele nada é processado), `scheduler` (`schedule:work`, gera as métricas do painel) e `test` (só no perfil de teste). Fuso horário da aplicação: `America/Sao_Paulo` (`APP_TIMEZONE`).

Observações:
- Os testes usam SQLite em memória e **não tocam no banco do compose**. O container de teste propositalmente não recebe variáveis `DB_*`.
- A `APP_KEY` do compose é uma chave de desenvolvimento. Para usar outra: `APP_KEY=base64:... ./scripts/run.sh`.
- Comandos dentro dos containers: `docker compose exec app php artisan tinker`, `docker compose logs -f worker`.
- `run.ps1 test` termina derrubando todos os containers do projeto (inclusive a aplicação, se estiver no ar). Os dados do banco ficam no volume; para voltar, rode `run.ps1` de novo.

## Instalação manual (sem Docker)

Requisitos: PHP 8.3+ com `pdo_mysql`, `pdo_sqlite`, `pcntl` e `posix` (o `composer install` exige as duas últimas, por causa do Horizon; no Windows elas não existem: use `composer install --ignore-platform-req=ext-pcntl --ignore-platform-req=ext-posix` ou, melhor, o Docker), Composer 2, MySQL 8, Node 22 e **Redis** com a extensão `phpredis` (a fila e o cache usam Redis; veja abaixo como trocar para o banco).

```powershell
composer install
copy .env.example .env
php artisan key:generate
```

Crie um banco vazio, ajuste `DB_*` no `.env` e rode:

```powershell
php artisan migrate --seed
npm install
npm run build
php artisan serve
```

Em outro terminal, o worker (obrigatório):

```powershell
php artisan horizon
```

**Atenção, Windows sem Docker:** o Horizon **não funciona** (precisa de `pcntl` e `posix`, que o PHP do Windows não tem) e o painel `/horizon` fica indisponível. A fila continua funcionando com `php artisan queue:work`, que processa do mesmo jeito, só sem o monitoramento. Para ter o Horizon no Windows, use o Docker.

O `.env.example` já aponta `QUEUE_CONNECTION=redis` e `CACHE_STORE=redis` (ajuste `REDIS_HOST` se o Redis não estiver em `127.0.0.1`). **Sem Redis disponível**, troque no `.env` para `QUEUE_CONNECTION=database`, `CACHE_STORE=database` e acrescente `DB_QUEUE_RETRY_AFTER=180`: funciona do mesmo jeito, usando as tabelas `jobs` e `cache` do MySQL. Sem a extensão Redis o worker falha com `Class "Redis" not found`. O Horizon só funciona com Redis; com `QUEUE_CONNECTION=database` use `php artisan queue:work`.

## Dados de demonstração (seeders)

`php artisan migrate:fresh --seed` recria o banco com:

| Usuário | E-mail | Senha |
|---|---|---|
| Ana Souza | ana@example.com | password |
| Bruno Lima | bruno@example.com | password |
| Operador de Filas | admin@example.com | password |

O **Operador de Filas** não tem solicitações: existe só para acessar o painel de filas (veja "Monitoramento das filas").

e 4 departamentos mais 5 solicitações em estados diferentes:

| # | Dono | Estado | Para quê |
|---|---|---|---|
| 1 | Ana | rascunho incompleto | retomar rascunho |
| 2 | Ana | rascunho completo | enviar e ver o worker processar |
| 3 | Ana | processada | exemplo do README: 1350 / 650 / 700, 3 aprovadas, 1 reprovada |
| 4 | Bruno | processada | os 3 motivos de reprovação |
| 5 | Bruno | falha | testar o reprocessamento manual |

O seeder é idempotente: rodar `php artisan db:seed` de novo não duplica as solicitações.

## Fila

O processamento é assíncrono: o envio só muda o status para `pending` e põe um Job na fila. **Sem worker rodando, nada é processado.** A fila é real (**Redis**, `QUEUE_CONNECTION=redis`); só os testes usam `sync`. Comando do worker: `php artisan horizon` (no Docker, o serviço `worker`), que sobe e supervisiona os processos de `queue:work`.

Configuração do Job (`app/Jobs/ProcessReimbursementJob.php`): 3 tentativas, intervalo de 10s e depois 60s, timeout de 120s. `REDIS_QUEUE_RETRY_AFTER=180` precisa ser maior que o timeout; senão o Redis reenfileiraria um Job ainda em execução.

## Monitoramento das filas (Horizon)

O painel do [Laravel Horizon](https://laravel.com/docs/horizon) fica em **http://localhost:8000/horizon**, com link "Monitoramento das filas" no dashboard e o item **Filas** no menu superior (só aparece para quem tem acesso). Dentro do painel, o botão "← Voltar ao sistema" leva de volta ao dashboard. Mostra jobs pendentes, em execução, concluídos e com falha (com a exceção completa e botão para refazer), vazão, tempo de espera e os processos do worker.

**Quem acessa:** só os e-mails listados em `HORIZON_ALLOWED_EMAILS` (separados por vírgula) e autenticados. O padrão, no Docker e no `.env.example`, é `admin@example.com`, usuário criado pelo seeder. Os demais usuários recebem 403 e não veem o link. Lista vazia não libera ninguém. A regra vale em qualquer ambiente: o padrão do Horizon de liberar todos em `local` foi desativado em `HorizonServiceProvider`.

As métricas (tempo médio e vazão por job) são gravadas pelo serviço `scheduler`, a cada 5 minutos, então os gráficos demoram a aparecer depois de subir. Configuração dos workers em `config/horizon.php`: 3 tentativas e timeout de 120 s, iguais aos do Job. O painel mostra o que passa pela fila; o **histórico de tentativas e os motivos de reprovação** continuam nos detalhes de cada solicitação, que é dado do domínio.

Outras formas de acompanhar: `docker compose logs -f worker` e `docker compose exec app php artisan queue:failed`.

## Endpoints (JSON, sessão autenticada)

Todos exigem login (Breeze, em `/login`; o cadastro em `/register` pede nome, e-mail, **CPF** e senha). `perPage` (1 a 100) pagina a listagem; sem ele devolve tudo. Valor de tipo errado em filtro ou corpo responde 422, e tentar enviar campos que só o sistema define (`status`, `user_id`, totais) também. Principais:

| Método | Rota | O que faz |
|---|---|---|
| GET/POST | `/reimbursements` | lista (filtros `status`, `processed_at`, `perPage`) / cria rascunho |
| GET/PUT/DELETE | `/reimbursements/{id}` | consulta / edita / exclui (só rascunho) |
| POST | `/reimbursements/{id}/steps/{1|2|3}` | valida só aquela etapa do wizard (200, ou 422 com os erros); não altera nada |
| POST | `/reimbursements/{id}/submit` | envia para a fila (202) |
| POST | `/reimbursements/{id}/reprocess` | reprocessa uma solicitação com falha (202) |
| GET/POST | `/expenses` | lista (`reimbursement_request_id`) / cria despesa |
| GET/PUT/DELETE | `/expenses/{id}` | consulta / edita / exclui (só em rascunho) |
| CRUD | `/departments`, `/users` | cadastros. Usuário exige `password` (mín. 8) e `cpf` válido; o CPF é gravado só com dígitos e **nunca é devolvido** nas respostas. Cada usuário só acessa o próprio cadastro (403 nos demais) |

Status: `draft` → `pending` → `processing` → `processed` ou `failed`.
Solicitação ou despesa de outro usuário responde 404 (para não revelar que existe); alterar algo já enviado responde 409.

## Telas

Entre em `http://localhost:8000` (a raiz redireciona para `/login`). Quem ainda não tem conta usa o link **Criar conta** da própria tela de login (`/register`: nome, e-mail, CPF e senha). Depois, use o menu:

| Tela | URL | O que tem |
|---|---|---|
| Solicitações | `/app/reimbursements` | listagem, filtros (situação e período de criação), paginação, atualização automática enquanto houver item em processamento, "Continuar" nos rascunhos, "Reprocessar" nas falhas |
| Nova solicitação | `/app/reimbursements/new` | wizard de 3 etapas (identificação, despesas, revisão). O rascunho é salvo no banco; `/app/reimbursements/{id}/wizard` retoma de onde parou. A categoria da despesa é um select com 6 opções fixas (Transporte, Alimentação, Hospedagem, Material, Eventos, Educação) |
| Detalhes | `/app/reimbursements/{id}` | resultado da análise, totais consolidados, motivo de cada reprovação, histórico de tentativas, acompanhamento em tempo real |
| Departamentos | `/app/departments` | cadastro (criar, editar, excluir; não exclui departamento em uso) |

As telas são Blade + Alpine.js e chamam, por `fetch`, as mesmas rotas JSON da tabela acima. O CPF só aparece mascarado (`***.***.247-25`).

## Testes

```powershell
php vendor/bin/phpunit
```

(ou `php artisan test`; com Docker, `./scripts/run.sh test`). Os testes usam SQLite em memória (`phpunit.xml`) e a fila `sync`: **não tocam no seu MySQL**.

A integração contínua (`.github/workflows/tests.yml`) roda a mesma suíte no GitHub Actions a cada push na `main` e em cada pull request (PHP 8.3, assets compilados, sem MySQL nem Redis).

## Como reproduzir uma falha técnica

Falha técnica é um erro do sistema (banco, exceção), diferente de despesa reprovada, que é regra de negócio e termina em `processed`. Para forçar uma de verdade, com o worker real:

0. Comece de um banco limpo, pois a solicitação 2 precisa estar em rascunho (Docker: `docker compose exec app php artisan migrate:fresh --seed --force`).

1. Pare o worker (no Docker: `docker compose stop worker`) para a solicitação ficar na fila sem ser pega.

2. Envie a solicitação 2 (rascunho completo da Ana) e **quebre o banco** antes de o worker pegá-la (no Docker: `docker compose exec app php artisan tinker`):

   ```php
   auth()->setUser(App\Models\User::where('email', 'ana@example.com')->first());
   app(App\Services\Contracts\ReimbursementSubmissionServiceInterface::class)->submit(2);
   DB::statement('RENAME TABLE expenses TO expenses_tmp');
   ```

3. Suba o worker de novo (`docker compose start worker`, ou `php artisan queue:work`). Resultado esperado:
   - tentativa 1 falha → status volta a `pending`;
   - tentativas 2 e 3 após 10s e 60s;
   - esgotadas as 3, a solicitação vira `failed`;
   - `processing_attempts` guarda as 3 tentativas com a mensagem de erro (`Table '...expenses' doesn't exist`) e o log registra cada uma (Docker: `docker compose logs worker`; manual: `storage/logs/laravel.log`).

4. Conserte o problema e reprocesse:

   ```php
   DB::statement('RENAME TABLE expenses_tmp TO expenses');
   auth()->setUser(App\Models\User::where('email', 'ana@example.com')->first());
   app(App\Services\Contracts\ReimbursementSubmissionServiceInterface::class)->reprocess(2);
   ```

   (ou `POST /reimbursements/2/reprocess` logado como Ana). O worker processa, a tentativa 4 fica `succeeded` e a solicitação vira `processed`.

Com a tabela renomeada, a tela de detalhes também não consegue ler as despesas (ela lê a mesma tabela) e mostra a mensagem de erro do banco no alto, já que o Docker roda com `APP_DEBUG=true`. É efeito do jeito de quebrar, não da fila: o status e o histórico de tentativas aparecem normalmente depois de restaurar a tabela, e o botão "Reprocessar" da tela faz o mesmo que o passo 4. Cada Job que esgota as tentativas também fica em `failed_jobs` e na aba "Failed Jobs" do Horizon.

Sem MySQL, o mesmo comportamento é coberto pelo teste `test_falha_tecnica_registra_tentativas_e_permite_reprocessar`, que troca o analisador por um que lança exceção.

## Modelo de dados

Diagrama gerado a partir das migrations (Mermaid, renderizado pelo GitHub):

```mermaid
erDiagram
    users ||--o{ reimbursement_requests : "solicita"
    departments |o--o{ reimbursement_requests : "classifica"
    reimbursement_requests ||--o{ expenses : "contém"
    reimbursement_requests ||--o{ processing_attempts : "registra"

    users {
        bigint id PK
        string name
        string email UK
        char cpf UK "11 dígitos, nunca devolvido nas respostas"
        string password
    }
    departments {
        bigint id PK
        string name
    }
    reimbursement_requests {
        bigint id PK "protocolo exibido (#000010)"
        bigint user_id FK
        bigint department_id FK "opcional"
        text justification
        string status "draft, pending, processing, processed, failed"
        decimal total_requested "12,2"
        decimal total_approved "12,2, preenchido pelo Job"
        decimal total_rejected "12,2, preenchido pelo Job"
        int approved_count
        int rejected_count
        timestamp processed_at
    }
    expenses {
        bigint id PK
        bigint reimbursement_request_id FK
        enum category "Transporte, Alimentação, Hospedagem, Material, Eventos, Educação"
        string description
        date expense_date
        decimal amount "12,2"
        string receipt_number
        text notes
        enum status "pending, approved, rejected"
        json rejection_reasons "motivos da reprovação"
    }
    processing_attempts {
        bigint id PK
        bigint reimbursement_request_id FK
        int attempt "UK com a solicitação"
        enum status "started, succeeded, failed"
        text error_message
        timestamp started_at
        timestamp finished_at
    }
```

- **Integridade:** `user_id` e `department_id` usam `ON DELETE RESTRICT` (não se apaga usuário nem departamento em uso); `expenses` e `processing_attempts` usam `ON DELETE CASCADE`, pois só existem dentro da solicitação.
- **Índices** pensados nas consultas das telas e do Job: `(user_id, status)` e `(user_id, created_at)` nos filtros da listagem; `(reimbursement_request_id, receipt_number)` na busca de comprovante repetido; `(reimbursement_request_id, status)` nas despesas por resultado.
- **Idempotência no banco:** a chave única `(reimbursement_request_id, attempt)` impede duas tentativas com o mesmo número, mesmo com dois workers.
- **Dinheiro:** sempre `decimal(12,2)`, nunca `float`.
- O Laravel cria ainda `jobs`, `failed_jobs`, `job_batches`, `cache`, `sessions` e `password_reset_tokens`, omitidas do diagrama por serem de infraestrutura.

## Principais decisões de arquitetura e justificativas

- **Camadas com contratos:** `Controller` → `FormRequest` → `DTO` → `Service` → `Repository` (Eloquent). Cada Service e Repository tem uma interface, ligada à implementação em `AppServiceProvider`. Mantém o controller fino, deixa as regras testáveis sem HTTP e permite trocar a implementação.
- **Validação só na borda:** o `FormRequest` valida o que o usuário envia. O DTO é montado com `$request->validated()`, então campo que não está nas regras nunca chega ao service. Status, dono, totais e resultado da análise **não existem** nos DTOs, regras nem `$fillable` do usuário: só o Job grava. Duas exceções: o `ReimbursementSubmitValidator` valida o rascunho **já salvo** (etapas do wizard e envio, que não é entrada de request) e o `AuthValidator` atende as telas Livewire do Breeze, que não usam FormRequest.
- **Autorização:** Policies para o dono (`ReimbursementRequestPolicy`, `ExpensePolicy` respondem 404; `UserPolicy`, 403). Regras de **estado** (só editar rascunho, só reprocessar falha) ficam nos services com 409, dentro da transação e depois do lock, para não abrir brecha entre checar e gravar. O dono é checado nas duas camadas de propósito (defesa em profundidade).
- **Fila Redis, Job fino:** o Job só orquestra (reserva a solicitação, chama o analisador, grava). As regras do RF04 estão em `ExpenseAnalyzerService`, uma classe pura que não acessa banco nem fila, o que a torna trivial de testar. O Redis foi escolhido por ser o driver de fila usual e por permitir o painel Horizon, que cobre o monitoramento das filas.
- **Consistência:** `lockForUpdate` na reserva (só quem encontra `pending` processa), transação para despesas, totais e status, `afterCommit` no despacho e tabela `processing_attempts` além de `failed_jobs`, para que o histórico de tentativas apareça na tela e não só no log.
- **Dinheiro:** `decimal(12,2)` no banco e soma em **centavos inteiros** no código (sem `float`). O valor máximo aceito é 9.999.999.999,99, o que cabe na coluna.
- **Categoria como enum:** as categorias são fixas e vivem no `App\Enums\CategoryExpenses`. O mesmo enum alimenta o select do wizard, a validação (`Rule::enum`, 422 para qualquer outro valor) e a coluna `enum` do banco. Sem tabela nem CRUD de categorias; para mudar a lista, altere o enum e crie uma migration. Atenção: a migration que converte a coluna falha se já existirem despesas com texto livre, então em um banco antigo use `.\scripts\run.ps1 reset` (ou `migrate:fresh --seed`).
- **Rascunho no banco:** cada etapa do wizard é validada no servidor e o rascunho persiste, então pode ser retomado em qualquer momento. O protocolo exibido (`#000010`) é o `id` da solicitação.
- **Regras de reprovação só na análise:** valor acima de R$ 500, data posterior ao processamento e comprovante repetido **não** impedem o cadastro nem o envio; a despesa é reprovada, com os motivos, no Job. O README diz que o resultado fica consultável.
- **Fuso horário:** `America/Sao_Paulo`. "Data posterior à data do processamento" compara o dia do usuário no Brasil, não o dia em UTC.
- **Frontend sem SPA:** Blade + Alpine.js, chamando as mesmas rotas JSON, com polling (3 s nos detalhes, 4 s na listagem) só enquanto há item em processamento. É o mínimo que cumpre "acompanhamento do processamento" sem websockets nem framework.
- **Docker:** um comando roda os testes em container isolado (SQLite, sem tocar no MySQL) e só então sobe a aplicação.

## Limitações conhecidas

- **Worker que morre no meio:** se o worker for encerrado durante o processamento, a solicitação pode ficar em `processing` (o Job reentregue pelo Redis não a reserva, pois ela não está `pending`). O reprocesso manual só vale para `failed`. Não há rotina de recuperação automática.
- **Concorrência:** a reserva com `lockForUpdate` e o teste que simula outro worker cobrem a idempotência, mas **não foi testado com dois workers reais**. O `lockForUpdate` não tem efeito no SQLite usado nos testes.
- **Rascunho na listagem:** aparece com `R$ 0,00`, porque o total só é gravado no envio.
- **Atualização automática:** a listagem só faz polling se carregou com algum item pendente ou em processamento. Não há websockets.
- **Datas antigas e comprovantes:** o README não define regra para data passada, então não há rejeição. O comprovante repetido é comparado com `trim`, sem ignorar maiúsculas.
- **Perfis:** não há papéis (admin/usuário). Cada usuário só vê as próprias solicitações, inclusive quem acessa o Horizon, e a lista de usuários não traz CPF.
- **Services acoplados a HTTP:** o 404, 403 e 409 saem de `abort()` nos services, o que os prende ao contexto web.
- **Scripts:** `run.sh` (Linux/macOS) não foi executado em sistemas nativos; o fluxo completo foi validado com `run.ps1` no Windows.
- **Horizon só com Docker (ou Linux/macOS):** em Windows sem Docker o painel de filas não funciona; só o `queue:work`. Fora do Docker, as métricas do painel exigem rodar o agendador (`php artisan schedule:work`).
- **Acesso ao painel por lista de e-mails:** não há perfis de administrador no sistema; só o Horizon usa essa lista.

## Garantias de consistência (RF07)

- **Idempotência:** o Job só reserva a solicitação se ela estiver `pending` (com `lockForUpdate`); rodar duas vezes ou com dois workers não duplica resultado nem tentativa.
- **Transação:** despesas, totais e status final são gravados juntos; se algo falha, nada parcial fica salvo.
- **Envio duplo:** o `submit` trava a linha e só aceita `draft`; o segundo envio recebe 409.
- **Despacho após commit:** o Job só entra na fila depois que o status `pending` foi confirmado no banco.
