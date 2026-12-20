# AGENTS.md — Sistema de Solicitação e Processamento de Reembolsos

> Constituição curta do repositório. **Requisitos completos: `README.md`** (não alterar). **Decisões técnicas e diagramas: `ARQUITETURA.md`**. **Escopo da tarefa: corpo da issue atual**.
> Precedência em caso de conflito: `README.md` > `AGENTS.md` > regra aplicável em `.ai/rules/*.md` > escopo da issue.

## Regras detalhadas (obrigatórias — leia antes de codar)
Antes de planejar ou editar qualquer arquivo, **abra `.ai/rules/index.md`**, encontre a linha cujo glob corresponde ao caminho e leia o arquivo de regra indicado (se mais de uma casar, leia todas). Qualquer agente deve seguir esse índice. No OpenCode, `.opencode/opencode.jsonc` carrega automaticamente `.ai/rules/index.md` (`"instructions": [".ai/rules/index.md"]`).
Ao criar um novo arquivo de regra em `.ai/rules/`, adicione a linha correspondente no `index.md` no mesmo commit — não liste arquivos aqui.

## Origem e uso de IA
- Construído com **OpenCode + DeepSeek V4.1 Flash 1214** (`deepseek-v4.1-flash`, provider `opencode-go`).
- Processo: **1 chat de análise e planejamento** (plano, issues, este arquivo) + **1 chat dedicado por issue**.
- Skills: **`conventional-commit`** em todo commit e título de PR interno; skills superpowers conforme a tarefa (TDD, debugging, verificação). Registrar no fechamento da issue e no rodapé do PR final **apenas** as ferramentas/modelos/skills realmente usados (incluindo OCR/OpenCodeReview, Context7, MCP de navegador e subagentes, se usados). Ajustar o modelo se mudar.

## Stack (travada)
- PHP 8.4 (constraint `^8.3`), Laravel 12, PostgreSQL 18, Redis + Horizon (suportar `QUEUE_CONNECTION=database`).
- **React 19 + Inertia 2 + TypeScript + Tailwind CSS 4 + shadcn/ui + Wayfinder**, via starter kit oficial React + Pest do Laravel 12.
- Pest 4; Vitest + `@testing-library/react`; E2E com Pest Browser; Sail/Docker Compose; GitHub Actions.
- **Sessões em arquivo** (`SESSION_DRIVER=file`); cache `redis`; fila `redis`.
- **Dev local com lerd:** PHP 8.4, Node 22, domínio local `*.test` (`lerd site link`), serviços PostgreSQL + Redis do lerd; `.lerd.yaml` versionado, `.lerd.local.yaml` pessoal não versionado. Sail/Docker Compose permanece como ambiente reproduzível do `INSTALL.md`. Documentar os dois modos no `INSTALL.md`.

## Regras gerais
- Nunca alterar o `README.md`. Branch da issue criada a partir de `feature/solucao-desafio`; PR interno → `feature/solucao-desafio` com `Closes #N` e **squash merge**.
- Commit e título de PR interno via **`conventional-commit`**. PR final: `feature/solucao-desafio` → `domingossantos/desafio-tecnico-fullstack-laravel:main`, título exato `Desafio Full Stack Laravel — [SEU NOME]`; **nunca usar `Closes #N` no PR final** (referenciar issues do fork por URL completa).
- Sem overengineering: sem Repository/DTO/Services cerimoniais, API REST paralela ou CRUD de usuários/departamentos. Nunca commitar segredos ou dados reais.
- Rodar os portões e reportar output real; nunca inventar resultados. Decisão nova atualiza este arquivo/`ARQUITETURA.md`/`.ai/rules/` e o `index.md` no mesmo commit.

## Arquitetura em uma frase
React (telas) → Controllers + Form Requests + Policy → Actions (`SaveDraft`, `SubmitRequest`, `ProcessRequest`, `RetryRequest`) → Eloquent/PostgreSQL; Job → worker → `ProcessRequest` → `ExpenseAnalyzer` puro em `app/Domain`. Enums com labels pt-BR; fuso `America/Sao_Paulo`; locale `pt_BR`.

## Invariantes críticas (não violar)
- **IDs/modelos**: `HasUuids` (UUIDv7) é a chave Eloquent (`$primaryKey='uuid'`, `$keyType='string'`), com `id` autoincremento interno no banco; FKs, rotas e validações usam `uuid`. Sessões em arquivo (`SESSION_DRIVER=file`) e `sessions.user_id` varchar(36). **Detalhes obrigatórios na regra de model apontada por `.ai/rules/index.md`**.
- **Dinheiro em centavos inteiros** (`bigint` + `MoneyCast`); **nunca `float`**. Valor positivo, até 2 casas, limite que caiba em `bigint`.
- **RF04 somente na análise assíncrona**: não bloquear salvamento/envio de dados estruturalmente válidos; reprovação de despesa nunca é `failed`. Regras conforme `README.md`; normalização de comprovantes (espaços/caixa) documentada em `ARQUITETURA.md`.
- **Integridade no banco**: CHECK de CPF (11 dígitos) e `amount_cents > 0`; totais/contagens ≥ 0; protocolo único; `UNIQUE (reimbursement_request_id, attempt)`; índice `(user_id, status, created_at)`. `$fillable` nunca expõe status/protocolo/totais/datas/resultado.
- **Fila**: envio/retry atômicos (`UPDATE` condicional) + `dispatch()->afterCommit()`; job idempotente com `WithoutOverlapping` + `lockForUpdate` em transação; attempts registradas; `failed()` só em `pending/processing` + `Log::error`; recuperar `processing` órfão; `$tries`/backoff coerentes. Testar via worker/fila real — não só `handle()` manual/`Queue::fake()`.
- **Segurança**: Policy `view/update/submit/retry`; consultas via usuário autenticado; sem endpoints de usuários; CPF não exposto em listagens; validação server-side sempre.
- **Frontend**: wizard 3 etapas com rascunho/retomada/revisão/confirmação; listagem com filtros+paginação+polling condicional; detalhes com motivos/tentativas/Reprocessar; pt-BR, mobile, a11y básica, telas 403/404/419/500/503; bundle inicial < 500 KB (lazy/code-splitting).
- **Manifest**: `withoutVite()` em `tests/TestCase.php`; CI e E2E exigem `npm run build` antes de `types:check`/navegador.

## Portões por issue
```bash
./vendor/bin/sail artisan test
./vendor/bin/sail bin pint --test
./vendor/bin/sail npm run build
./vendor/bin/sail npm run types:check   # tsc --noEmit
```
- Testes completos: cenários da seção 6 do `README.md` + os da issue + worker real, concorrência, constraints, seeders, N+1, IDOR/mass assignment e bordas (R$ 500,00 vs 500,01; data igual/virada de dia; comprovantes normalizados; 3 motivos).
- E2E enxuto: 4–5 fluxos, só Chromium; MCP de navegador só inspeção/smoke (não CI). Bug achado vira teste automatizado.
- Context7 para docs atuais; OCR (OpenCodeReview) ao final das issues de backend/frontend e da entrega.

## Achado/bug → comentário na issue
Todo achado/bug (OCR, testes, revisão, MCP de navegador ou manual) vira **comentário na issue correspondente**, nunca correção silenciosa:

```markdown
### Achado — [origem: OCR / teste / revisão / MCP / manual]
- Severidade: [alta/média/baixa]
- Local: `arquivo:linha` (se houver)
- Descrição: [o que está errado e como reproduzir]
- Correção: [commit/PR ou “não corrigido”]
- Status: [aberto | corrigido | aceito como limitação]
```

Ao fechar a issue, **abertos = 0**; não corrigidos viram limitação documentada e entram no PR final.

## Documentação e fechamento
- `INSTALL.md`: instalação Sail/sem Docker, **dev local com lerd** (`lerd start`, `lerd site link`/domínio `.test`, `lerd env setup`/serviços PostgreSQL+Redis do lerd e `lerd test`), `.env` (não commitar `.lerd.local.yaml`), banco, frontend/ordem de build, fila/worker, testes, reprodução de falha técnica, credenciais demo, decisões, limitações. `ARQUITETURA.md`: fluxo, proteções, diagramas Mermaid. `.env.example` completo e sem segredos.
- Cada issue: rodar portões; comentar ferramentas/modelos/skills + evidências + achados; PR interno `Closes #N`; squash.
- **Sempre marcar os checkboxes da issue no GitHub** conforme conclui (`- [ ]` → `- [x]`), inclusive ao fechar: todos os itens aplicáveis marcados; itens não concluídos viram limitação comentada na issue.
- PR final: resumo, stack, decisões/trade-offs, testes reais, limitações, tempo, **Uso de IA** e rodapé abaixo.

```markdown
---
### Ferramentas e modelos utilizados
- **Ambiente:** OpenCode
- **Modelo:** DeepSeek V4.1 Flash 1214 (`deepseek-v4.1-flash`, provider `opencode-go`)
- **Processo:** 1 chat de análise e planejamento + 1 chat dedicado por issue
- **Skills:** `conventional-commit`; superpowers — [listar só as usadas]
- **Revisão de código:** OCR — OpenCodeReview [se usado]
- **Documentação:** Context7 MCP [se usado]
- **Subagentes:** [somente se usados]
- **Navegador:** [MCP de navegador e/ou E2E Pest Browser, se usados]
- **Achados:** OCR/bugs registrados nos comentários das issues (abertos = 0; limitações aceitas listadas no PR)
- **Validação:** revisão de diffs; Pest/Pint/`tsc`/build; componente/E2E; fila real (worker parado, falha simulada, reprocessamento); clone limpo seguindo o `INSTALL.md`.
```