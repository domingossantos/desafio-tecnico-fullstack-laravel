# Instalação e execução

## Pré-requisitos
- PHP 8.3+ com as extensões `pdo_mysql`, `mbstring`, `xml`, `curl`, `zip`, `fileinfo` e `openssl`
- Composer 2
- MySQL 8 ou superior (validado com MySQL 9.7 e PHP 8.3 no Windows/WampServer)
- Node.js não é necessário (CSS estático em `public/css/app.css`)

## Instalação
```bash
composer install
cp .env.example .env      # no CMD do Windows: copy .env.example .env
php artisan key:generate
```

## Banco de dados
Execute como administrador do MySQL (`mysql -u root -p`):
```sql
CREATE DATABASE reembolsos;
CREATE DATABASE reembolsos_test;
CREATE USER 'reembolsos'@'localhost' IDENTIFIED BY 'secret';
GRANT ALL ON reembolsos.* TO 'reembolsos'@'localhost';
GRANT ALL ON reembolsos_test.* TO 'reembolsos'@'localhost';
```
Depois:
```bash
php artisan migrate --seed
```
A senha é fictícia, apenas para desenvolvimento local. As tabelas são criadas em InnoDB (definido em `config/database.php`), necessário para transações e chaves estrangeiras.

## Execução
Em dois terminais:
```bash
php artisan serve         # http://localhost:8000
php artisan queue:work    # worker
```
Com o worker parado, a aplicação continua funcionando e as solicitações ficam em "Aguardando processamento" até ele ser iniciado. Após alterar código ou `.env`, reinicie o worker.

**Acesso de demonstração (fictício):** `demo@example.com` / `password`

## Testes
```bash
php artisan test
```
Os testes usam o banco `reembolsos_test` (ver `phpunit.xml`).

## Reproduzindo uma falha técnica
1. No `.env`, defina `REIMBURSEMENT_SIMULATE_FAILURE=true`.
2. Reinicie o worker e envie uma solicitação.
3. Após 3 tentativas (esperas de 5 s e 15 s) a situação passa para **Falha**. Os erros ficam em `storage/logs/laravel.log` e o histórico aparece nos detalhes.
4. Volte a variável para `false`, reinicie o worker e clique em **Reprocessar**.

A variável é ignorada quando `APP_ENV=production`.

## Decisões de arquitetura
| Decisão | Justificativa |
|---|---|
| Livewire + Blade | Wizard e atualização automática com validação no servidor, sem API separada nem build de frontend. |
| `Actions`, `Services`, `Domain` | Componentes apenas orquestram; `ExpenseAnalyzer` é puro e testável sem banco. |
| Valores em centavos (inteiros) | Evita erros de ponto flutuante. |
| Fila `database` na mesma conexão | A situação e o job são gravados na mesma transação: não há solicitação pendente sem job. Ao trocar para Redis, é preciso usar `afterCommit()`. |
| `run_uuid` por envio | Jobs antigos, anteriores a um reprocessamento, não têm efeito. |
| `processing_token` + `lockForUpdate` | Só a execução mais recente grava resultados. |
| Resultados em uma única transação | Uma interrupção não deixa análise parcial. |
| Duas transações (assumir e analisar) | A situação "Processando" fica visível durante a análise. |
| 404 para registros alheios | Não revela a existência de solicitações de outros usuários. |

## Modelo de dados
```mermaid
erDiagram
    users ||--o{ reimbursements : possui
    reimbursements ||--o{ expenses : contem
    reimbursements ||--o{ processing_attempts : registra
```

## Limitações conhecidas
- Sem Docker Compose e sem CI.
- Sem recuperação de senha e verificação de e-mail.
- Rascunhos não podem ser excluídos.
- O acompanhamento usa polling (3 s), não WebSocket.
- O comprovante é comparado sem diferenciar maiúsculas e sem espaços nas pontas.
- Não há teste com dois processos realmente simultâneos; a concorrência é coberta por simulação.
- As mensagens de validação do cadastro e login estão em inglês.
- O CPF é exibido sem máscara nos detalhes.
- Não validado com PostgreSQL.