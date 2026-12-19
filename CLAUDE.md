# Sistema de Reembolsos (Laravel 12)

O enunciado completo está no `README.md` (não altere esse arquivo). Este arquivo guarda as decisões de arquitetura e as regras de trabalho. Siga-as em todas as etapas.

## Stack (decidida, não troque)

- PHP 8.4, Laravel 12
- React 19 + TypeScript + Inertia 2 + shadcn/ui (starter kit oficial de React do Laravel 12), Wayfinder para rotas tipadas
- PostgreSQL
- Filas: Redis + Laravel Horizon (o código deve funcionar igual com `QUEUE_CONNECTION=database`)
- Testes: Pest
- Ambiente: Laravel Sail (pgsql + redis)
- Interface em português (pt_BR), timezone `America/Sao_Paulo`

## Princípios

- Código simples e legível acima de tudo. Nada de Repository Pattern, DDD, Services genéricos, API REST separada ou DTOs desnecessários.
- Camadas: React (UI) → Controllers + Form Requests (Inertia, sem API REST) → Actions (casos de uso) → Eloquent Models. Regras de negócio puras em `app/Domain`.
- Validação sempre no servidor. Autorização sempre por Policy.
- Toda escrita com mais de uma tabela vai em `DB::transaction`.
- Evitar N+1: usar eager loading e totais gravados na solicitação.

## Estrutura

```
app/
├─ Enums/          RequestStatus, RejectionReason (string-backed, com label() em pt_BR)
├─ Models/         ReimbursementRequest, Expense, ProcessingAttempt
├─ Casts/          MoneyCast (centavos <-> "1.234,56")
├─ Actions/        SaveDraft, SubmitRequest, ProcessRequest, RetryRequest
├─ Domain/         ExpenseAnalyzer (regras do RF04, sem acesso a banco)
├─ Http/           Controllers (Inertia) e Form Requests
├─ Jobs/           ProcessReimbursementRequest
├─ Policies/       ReimbursementRequestPolicy
└─ Rules/          Cpf

resources/js/
├─ pages/          telas React: auth, settings, dashboard, reimbursements (form, index, show) e error
├─ components/     componentes do sistema e do shadcn/ui (ui/)
└─ lib/masks.ts    máscaras de CPF e dinheiro (só texto e inteiros, sem float)
```

## Modelo de dados

- `reimbursement_requests`: user_id (FK), protocol (unique, gerado no envio), status, requester_name, cpf char(11) só dígitos, email, department, justification, total_requested_cents, total_approved_cents, total_rejected_cents, approved_count, rejected_count, submitted_at, processed_at, timestamps.
  Índice composto (user_id, status, created_at).
- `expenses`: reimbursement_request_id (FK cascade), category, description, spent_on (date), amount_cents bigint CHECK > 0, receipt_number, notes nullable, result nullable (approved/rejected), rejection_reasons jsonb nullable, timestamps.
- `processing_attempts`: reimbursement_request_id (FK cascade), attempt, status, started_at, finished_at, error text nullable.

Dinheiro SEMPRE em centavos inteiros (bigint). Nunca usar float.

## Status

Draft (Rascunho) → Pending (Aguardando processamento) → Processing (Processando) → Processed (Processada) | Failed (Falha).
Failed é só para erro técnico. Reprovação de despesa não é falha.

## Regras críticas

- Envio: UPDATE condicional atômico `where status = draft`. Se 0 linhas afetadas, não faz nada. Dispatch com `->afterCommit()`.
- Só rascunho pode ser editado (Policy).
- Job: `$tries = 3`, `backoff = [10, 30, 60]`, middleware `WithoutOverlapping($requestId)`. Análise numa única transação com `lockForUpdate()`. Se o status já for Processed, sai sem fazer nada. Cada tentativa grava em `processing_attempts`. `failed()` marca Failed e registra log.
- Reprocessar: UPDATE condicional Failed → Pending + novo dispatch.
- Reprovação: valor > R$ 500,00; data posterior à data do processamento; comprovante repetido na mesma solicitação (todas as ocorrências).
- Simulação de falha: `REIMBURSEMENT_SIMULATE_FAILURE=true`, lida só em ambiente local.

## Forma de trabalho

- Trabalhe SOMENTE na etapa pedida. Não adiante etapas futuras.
- Ao final de cada etapa: rode `sail artisan test` (e `sail bin pint`), mostre o resultado, liste os arquivos criados/alterados, explique como testar manualmente no navegador e sugira uma mensagem de commit (Conventional Commits, em português).
- Depois disso, PARE e espere minha confirmação.
- Se algo do enunciado estiver ambíguo, pergunte antes de decidir.
- Commits pequenos e frequentes na branch `feature/solucao-desafio`.