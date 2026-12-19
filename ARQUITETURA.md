# Como o sistema funciona

Este documento explica a arquitetura do sistema de reembolsos sem pressupor que você conhece o código.
A ideia é responder três perguntas:

1. **Quais são as peças** e o que cada uma faz?
2. **Que caminho uma solicitação percorre**, do formulário até o resultado?
3. **O que protege o sistema** contra clique duplo, worker travado, erro no meio do processamento e
   usuário curioso olhando o que não é dele?

Para instalar e rodar, veja o [INSTALL.md](INSTALL.md).

---

## 1. A ideia em uma imagem: um restaurante

| No restaurante | No sistema |
| --- | --- |
| O **cliente** faz o pedido | O **usuário** preenche a solicitação de reembolso |
| O **garçom** anota e confere se o pedido faz sentido | As **telas React** coletam e o **Laravel** valida os dados |
| A **comanda** fica salva enquanto o cliente decide | O **rascunho** fica salvo no banco |
| O pedido vai para o **trilho da cozinha** | A solicitação vai para a **fila (Redis)** |
| O **cozinheiro** prepara, no tempo dele | O **worker (Horizon)** analisa as despesas em segundo plano |
| A **receita** diz como preparar | O **`ExpenseAnalyzer`** diz o que aprovar e o que reprovar |
| O cliente **não fica parado na cozinha** esperando | O usuário **continua usando o sistema** enquanto a análise roda |

O ponto mais importante é a última linha. **Enviar** e **processar** são momentos separados. O usuário
clica em "Enviar", recebe a resposta na hora, e o trabalho pesado acontece depois, em outro processo.

---

## 2. As peças

O sistema tem cinco camadas. Cada uma só conversa com a de baixo.

```mermaid
flowchart TD
    T["🖥️ Telas (React)<br/>mostram e coletam"] --> A["🚦 Controllers + Form Requests<br/>validam e autorizam"]
    A --> B["⚙️ Actions<br/>executam um caso de uso"]
    B --> C["🧠 Domínio (ExpenseAnalyzer)<br/>regras de negócio puras"]
    B --> D["🗄️ Models (Eloquent)<br/>leem e gravam no banco"]
    E["📬 Job na fila"] --> B
    P["🔒 Policy<br/>quem pode o quê"] -.protege.-> A
```

### 🖥️ Telas — `resources/js/pages/reimbursements/`

São componentes **React** (TypeScript), ligados ao Laravel pelo **Inertia**: o controller devolve o nome da
tela e os dados prontos, e o React só desenha. Não existe uma API REST separada.

| Arquivo | Tela |
| --- | --- |
| `form.tsx` | O wizard de 3 etapas (Solicitante → Despesas → Revisão) |
| `index.tsx` | A listagem com filtros e paginação |
| `show.tsx` | Os detalhes: resultado, motivos de reprovação, tentativas, botão Reprocessar |

### 🚦 Controllers e Form Requests — `app/Http/`

O `ReimbursementRequestController` recebe cada pedido da tela. Os **Form Requests** validam o formato
dos dados ("o CPF é válido?", "o valor é um número positivo?") e a **Policy** confere se o usuário pode
fazer aquilo. Só então o controller chama uma Action. Nem a tela nem o controller guardam regra de
negócio.

### ⚙️ Actions — `app/Actions/`

Cada Action é **um caso de uso**, com um método `handle()`. O nome diz o que ela faz:

| Action | O que faz | Quem chama |
| --- | --- | --- |
| `SaveDraft` | Salva o rascunho e as despesas | O wizard, a cada "Avançar" |
| `SubmitRequest` | Troca Rascunho → Aguardando e põe na fila | O botão "Enviar solicitação" |
| `ProcessRequest` | Analisa as despesas e grava o resultado | O job, dentro do worker |
| `RetryRequest` | Troca Falha → Aguardando e põe na fila de novo | O botão "Reprocessar" |

Por que separar? A mesma regra pode ser chamada pela tela, por um teste ou por um job, sem depender
de onde veio o clique.

### 🧠 Domínio — `app/Domain/ExpenseAnalyzer.php`

É a "receita": recebe as despesas e a data do processamento e devolve, para cada despesa,
**aprovada** ou **reprovada (e por quê)**, mais os totais.

Ele **não acessa o banco**. Só faz contas. Por isso é a parte mais fácil de testar: basta passar
despesas e conferir o resultado, sem preparar nada.

As três regras de reprovação:

| Regra | Exemplo |
| --- | --- |
| Valor acima de R$ 500,00 | R$ 700,00 → reprovada |
| Data posterior à data do processamento | despesa de amanhã → reprovada |
| Comprovante repetido na mesma solicitação | "NF 123" e "nf123" → **as duas** reprovadas |

Uma despesa pode ter mais de um motivo, e todos são registrados.

### 🗄️ Models — `app/Models/`

Classes do **Eloquent** que representam as tabelas:

- `ReimbursementRequest`: a solicitação, com os dados do solicitante, a situação e os totais;
- `Expense`: cada despesa, com o resultado e os motivos de reprovação;
- `ProcessingAttempt`: cada tentativa de processamento (início, fim, erro).

```mermaid
erDiagram
    users ||--o{ reimbursement_requests : "cria"
    reimbursement_requests ||--|{ expenses : "contém"
    reimbursement_requests ||--o{ processing_attempts : "registra"
```

(O diagrama completo, com todas as colunas, está na seção 11 do [INSTALL.md](INSTALL.md).)

### 🔒 Policy — `app/Policies/ReimbursementRequestPolicy.php`

É o "segurança na porta". Antes de qualquer ação, ela responde **sim ou não**:

| Pergunta | Regra |
| --- | --- |
| Pode **ver**? | Só se for o dono |
| Pode **editar** ou **enviar**? | Só o dono, e só enquanto for rascunho |
| Pode **reprocessar**? | Só o dono, e só se estiver em Falha |

### Peças pequenas de apoio

| Peça | Para que serve |
| --- | --- |
| `app/Enums/` | Listas fixas com o nome em português: situações, categorias, motivos de reprovação |
| `app/Casts/MoneyCast.php` | Converte "1.234,56" ↔ `123456` centavos (ver seção 5) |
| `app/Rules/Cpf.php` | Valida os dígitos verificadores do CPF |
| `app/Jobs/ProcessReimbursementRequest.php` | O "pedido no trilho": o que vai para a fila |
| `config/reimbursements.php` | A chave para simular falha em ambiente local |

---

## 3. O caminho de uma solicitação

### As situações

Toda solicitação passa por estas situações:

```mermaid
stateDiagram-v2
    [*] --> Rascunho: usuário começa o wizard
    Rascunho --> Aguardando: clica em "Enviar"
    Aguardando --> Processando: worker pega o job
    Processando --> Processada: análise concluída
    Processando --> Processando: erro técnico, tenta de novo (até 3x)
    Processando --> Falha: errou nas 3 tentativas
    Falha --> Aguardando: clica em "Reprocessar"
    Processada --> [*]
```

> **Atenção:** "Processada" pode ter despesas **reprovadas**. Reprovação é resultado de negócio, não
> erro. **"Falha" é só para erro técnico** (banco fora do ar, exceção inesperada).

### Passo a passo

**① Preenchendo o wizard (Rascunho)**

O usuário preenche a etapa 1 e clica em "Avançar". O servidor valida os campos e, se estiver tudo
certo, a Action `SaveDraft` grava o rascunho no banco. Isso se repete a cada etapa.

Por isso o usuário pode fechar o navegador e voltar outro dia: o rascunho aparece no dashboard e a
edição continua de onde parou.

**② Clicando em "Enviar" (Rascunho → Aguardando)**

A Action `SubmitRequest`:

1. Muda a situação para **Aguardando processamento**, mas **só se ainda for rascunho** (ver seção 4);
2. Gera o protocolo (ex.: `REE-2026-000042`);
3. Coloca um **job** na fila com o id da solicitação.

O usuário é levado na hora para a tela de detalhes. **Ninguém espera a análise.**

**③ O worker trabalha (Aguardando → Processando → Processada)**

Em outro processo, o **Horizon** (o worker) tira o job da fila e chama a Action `ProcessRequest`, que:

1. Marca a solicitação como **Processando** e registra uma nova **tentativa**;
2. Abre uma **transação** e **trava** a linha da solicitação (ver seção 4);
3. Pede ao `ExpenseAnalyzer` o veredito de cada despesa;
4. Grava o resultado de cada despesa e os totais na solicitação;
5. Marca como **Processada**, fecha a transação e marca a tentativa como concluída.

**④ A tela se atualiza sozinha**

Enquanto a solicitação está Aguardando ou Processando, a tela de detalhes pergunta ao servidor a cada
3 segundos "e aí, mudou?" (`usePoll` do Inertia). Quando chega em Processada ou Falha, ela para de perguntar.

```mermaid
sequenceDiagram
    actor U as Usuário
    participant T as Tela (React)
    participant DB as Banco (PostgreSQL)
    participant F as Fila (Redis)
    participant W as Worker (Horizon)

    U->>T: Enviar solicitação
    T->>DB: Rascunho → Aguardando
    T->>F: coloca o job (depois do commit)
    T-->>U: "Enviada!" (resposta imediata)
    W->>F: pega o job
    W->>DB: Processando + nova tentativa
    W->>DB: analisa e grava tudo numa transação
    loop a cada 3 s
        T->>DB: mudou?
    end
    T-->>U: Processada: aprovadas, reprovadas e motivos
```

**⑤ E se der erro técnico?**

O job tenta **3 vezes**, esperando um pouco mais a cada vez (10 s, depois 30 s). Cada tentativa fica
registrada com a mensagem de erro, e o usuário vê esse histórico na tela.

Se a terceira também falhar, o método `failed()` do job marca a solicitação como **Falha** e grava o
erro no log. Aparece então o botão **Reprocessar**, que chama `RetryRequest` e coloca a solicitação na
fila de novo.

---

## 4. As proteções (a parte mais importante)

Aqui está o que impede o sistema de fazer bobagem em situações difíceis.

### 🛡️ Clique duplo no "Enviar"

**O problema:** o usuário clica duas vezes, ou envia de duas abas. Sem cuidado, a análise entraria duas
vezes na fila.

**A solução:** a troca de situação é **um único comando no banco, com condição**:

```sql
UPDATE reimbursement_requests
SET status = 'pending'
WHERE id = 42 AND status = 'draft'
```

O banco executa um comando por vez nessa linha. O primeiro clique muda a situação e afeta **1 linha**.
O segundo já não encontra "draft", afeta **0 linhas**, e o código simplesmente não faz nada. **Só quem
afetou 1 linha coloca o job na fila.**

Esse comando faz a checagem e a alteração ao mesmo tempo, no banco. Um "`if` antes de salvar" no PHP não
bastaria: entre o `if` e o `save` o outro clique poderia passar. O "Reprocessar" usa a mesma técnica
(`WHERE status = 'failed'`).

### 🛡️ O job chegou antes da hora

**O problema:** se o job entrar na fila antes de o banco confirmar a gravação, o worker pode ler a
solicitação ainda como "rascunho".

**A solução:** `dispatch(...)->afterCommit()`. O job só entra na fila **depois** de o banco confirmar
a transação.

### 🛡️ Dois workers na mesma solicitação

**O problema:** com vários workers, duas cópias do mesmo job poderiam rodar ao mesmo tempo.

**A solução:** são duas camadas.

1. O middleware **`WithoutOverlapping`** cria uma "trava com o id da solicitação". Uma segunda cópia que
   chegar enquanto a primeira roda é descartada.
2. Dentro da transação, **`lockForUpdate()`** trava a linha no banco. Mesmo que algo escape da primeira
   camada, o segundo processo espera o primeiro terminar e, ao ver "Processada", não faz nada.

### 🛡️ O job rodou de novo depois de pronto

**O problema:** filas garantem "entregar **pelo menos** uma vez". Às vezes o mesmo job roda duas vezes.

**A solução:** o job é **idempotente**, ou seja, rodar duas vezes dá o mesmo resultado que rodar uma.
A primeira coisa que ele faz é perguntar "já está Processada?". Se estiver, sai sem tocar em nada.

### 🛡️ O worker morreu no meio

**O problema:** o servidor caiu depois de gravar 3 das 5 despesas.

**A solução:** toda a gravação acontece numa **única transação** (`DB::transaction`). Ou grava tudo
(despesas, totais, situação), ou não grava nada. Se cair no meio, o banco desfaz o que estava pela
metade, e a próxima tentativa começa limpa.

### 🛡️ Alguém tentando ver o que não é seu

**O problema:** o usuário troca o número na URL (`/solicitacoes/7` → `/solicitacoes/8`).

**A solução:** a **Policy** responde "não" e o usuário vê a página "Acesso negado" (erro 403). Além
disso, as listagens sempre começam de `$request->user()->reimbursementRequests()`, então só trazem as
solicitações do próprio usuário. E quem não está logado nem chega às telas: o middleware `auth` manda
para o login.

### 🛡️ Alterar depois de enviar

**O problema:** o usuário abre a URL de edição de uma solicitação já enviada.

**A solução:** a Policy só permite editar **rascunhos**. O próprio `SaveDraft` também trava a linha e
confere a situação antes de gravar: se não for rascunho, recusa.

---

## 5. Dinheiro: por que centavos?

Computadores guardam números "quebrados" (`float`) de forma aproximada:

```php
0.1 + 0.2 == 0.3   // false! (dá 0.30000000000000004)
```

Num sistema de reembolso, um centavo errado é um problema. Por isso **todo valor é guardado como um
número inteiro de centavos**:

| O usuário digita | O banco guarda (`amount_cents`) |
| --- | --- |
| `150,00` | `15000` |
| `1.234,56` | `123456` |

O `MoneyCast` faz essa conversão nos dois sentidos, trabalhando com texto e inteiros, sem passar por
`float`. O banco ainda garante, com uma regra `CHECK (amount_cents > 0)`, que nenhum valor zero ou
negativo seja gravado, mesmo que um bug escape da validação.

---

## 6. Por que estas tecnologias?

| Escolha | Motivo |
| --- | --- |
| **Laravel 12** | Pedido no desafio. Traz fila, transações, validação e autorização prontas |
| **Inertia + React + TypeScript** | Telas modernas em React, mas com rotas, validação e regras no Laravel, sem API REST separada. O TypeScript e o Wayfinder pegam erros de dados e de rotas antes de rodar |
| **shadcn/ui + Tailwind** | Componentes acessíveis e bonitos que ficam no próprio projeto, fáceis de ajustar |
| **Starter kit oficial** | Login, cadastro e recuperação de senha prontos e testados. O foco fica no reembolso |
| **PostgreSQL** | Transações e travas confiáveis, regras `CHECK` e coluna `jsonb` para os motivos |
| **Redis + Horizon** | Fila rápida e um painel (`/horizon`) para ver jobs pendentes, concluídos e com falha |
| **Pest** | Testes curtos e legíveis |
| **Sail (Docker)** | Quem avalia roda tudo com um comando, sem instalar PHP ou PostgreSQL |

E o que **ficou de fora de propósito**: Repository Pattern, DTOs, API REST e camadas genéricas. Para
um sistema deste tamanho, adicionariam arquivos sem resolver nenhum problema real. O Eloquent já é a
camada de acesso ao banco.

---

## 7. Como os testes estão organizados

| Tipo | Onde | O que testa |
| --- | --- | --- |
| **Unitário** | `tests/Unit/` | Peças isoladas, sem banco: `ExpenseAnalyzer`, `MoneyCast`, `Cpf` |
| **Feature** | `tests/Feature/` | O sistema de verdade, com banco: rotas, Actions, job, Policy, seeders |

As telas React são testadas **pelo lado do servidor**: o `assertInertia` confere qual tela é aberta e
exatamente quais dados ela recebe (totais, motivos de reprovação, se o botão Reprocessar aparece, se a
tela deve se atualizar sozinha). O que acontece só no navegador (máscaras, total ao vivo) foi conferido
manualmente, e o TypeScript (`npm run types:check`) garante que as telas usam os dados com os tipos
certos.

Exemplos do que é verificado:

- **Regras de negócio:** cada motivo de reprovação, combinações de motivos e o exemplo do enunciado
  (150 + 250 + 700 + 250 → 3 aprovadas, 1 reprovada, R$ 650,00 aprovados).
- **Duplicidade:** enviar duas vezes coloca **um** job na fila; rodar o job duas vezes não duplica nada.
- **Segurança:** o usuário B recebe 403 ao abrir, editar ou reprocessar a solicitação do usuário A.
- **Falha:** depois das 3 tentativas a solicitação vai para Falha, e o reprocessamento funciona.

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail npm run types:check
```

---

## 8. Perguntas frequentes

**Por que React com Inertia, e não uma API REST?**
O React deixa a interface mais moderna e fluida (máscaras, total ao vivo, atualização sem recarregar a
página). O Inertia liga o React ao Laravel sem uma API separada: o controller devolve a tela e os dados,
e validação, autorização e regras continuam no servidor. Com isso não há duas aplicações para manter.

**Por que não usar o RLS (Row Level Security) do PostgreSQL?**
A aplicação usa um único usuário de banco, e o isolamento entre usuários já é feito em três camadas
(middleware `auth`, consultas a partir do usuário logado e Policy), com testes. O RLS seria uma segunda
barreira, útil quando vários sistemas acessam o mesmo banco. Aqui exigiria informar ao banco quem está
logado a cada requisição e abrir uma exceção para o worker, sem ganho real para o escopo.

**Se o worker estiver desligado, o sistema para?**
Não. O usuário continua preenchendo e enviando. As solicitações ficam em "Aguardando processamento" na
fila e são processadas assim que o worker voltar.

**Por que as regras de reprovação não bloqueiam o envio?**
O enunciado pede que elas sejam aplicadas **na análise assíncrona**. O formulário só barra dados
estruturalmente inválidos (campo vazio, CPF inválido, valor negativo). Uma despesa de R$ 700,00 pode ser
enviada; ela será **reprovada** na análise, com o motivo registrado.

**Por que os totais ficam gravados na solicitação, em vez de somar as despesas na hora?**
A listagem mostra muitas solicitações. Somar as despesas de cada uma geraria uma consulta por linha (o
problema "N+1"). Com o total gravado, a listagem é **uma consulta só**.

**Como simular uma falha para ver o reprocessamento?**
Coloque `REIMBURSEMENT_SIMULATE_FAILURE=true` no `.env` e reinicie o worker. O passo a passo está na
seção 7 do [INSTALL.md](INSTALL.md). A chave só funciona em ambiente local, nunca em produção.

**Onde mexer se a regra do limite mudar de R$ 500 para R$ 800?**
Num lugar só: `ExpenseAnalyzer::LIMIT_CENTS`. O teste do analisador mostra na hora se algo quebrou.
