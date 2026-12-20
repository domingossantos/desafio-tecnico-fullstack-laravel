# Regras de models, IDs e migrations

## Identidade (UUID + id interno)
- Todo model da aplicação (`User`, `ReimbursementRequest`, `Expense`, `ProcessingAttempt` e novos) usa `Illuminate\Database\Eloquent\Concerns\HasUuids` (UUIDv7) como chave Eloquent:
  ```php
  use HasUuids;

  protected $primaryKey = 'uuid';
  protected $keyType = 'string';
  public $incrementing = false; // opcional: HasUuids já retorna false em getIncrementing()
  ```
- No banco, toda tabela mantém `$table->id()` (bigint autoincremento **interno**) + `$table->uuid('uuid')->unique()` (UUID gerado pelo Eloquent no `create`).
- O `id` interno não é a chave Eloquent e não deve ser exposto em props/JSON.
- Rotas, `getKey()`, `exists:...,uuid`, relações e o formulário de despesas usam **uuid**; `id` numérico não circula pela aplicação.

## Foreign keys e relações
- FKs são colunas `uuid` referenciando explicitamente `*.uuid` — nunca `foreignId()`/`constrained()` (que apontam para `id`):
  ```php
  // filho de reimbursement_requests
  $table->uuid('reimbursement_request_id');
  $table->foreign('reimbursement_request_id')->references('uuid')
      ->on('reimbursement_requests')->cascadeOnDelete();

  // filho de users
  $table->uuid('user_id');
  $table->foreign('user_id')->references('uuid')->on('users')->restrictOnDelete();
  ```
- Relações Eloquent padrão (`hasMany`/`belongsTo`) funcionam com a owner key `uuid`; os nomes `*_id` continuam sendo o foreign key padrão.

## Users e sessões
- `users`: adicionar coluna `uuid` única e aplicar `HasUuids` no `User`.
- Sessões em **arquivo**: `SESSION_DRIVER=file`; a tabela `sessions` não é usada no fluxo.
- Ainda assim, na migration de `sessions` trocar `user_id` para varchar:
  ```php
  $table->string('user_id', 36)->nullable()->index(); // não foreignId/bigint
  ```

## Cuidados
- Como o Eloquent não preenche `id` no `create()` (chave uuid sem incremento), não ler `$model->id` esperando valor sem `refresh()` — ex.: geração de protocolo precisa de refresh ou outra fonte.
- `HasUuids` no Laravel 12 gera UUIDv7 (`Str::uuid7()`), ordenável temporalmente.
- Seeders, factories e testes não assumem IDs numéricos; use `uuid`/model binding.
