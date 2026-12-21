# B02 — Persistência e acesso

Esta documentação detalha o modelo lógico de [regras de negócio e dados](02-regras-dados.md#5-modelo-lógico-de-informações) e atende à US02 e aos requisitos técnicos de persistência do desafio. As migrations, models, enums e Seeder correspondentes a `solicitacoes_reembolso`, `categorias_despesa`, `despesas`, `motivos_reprovacao` e `tentativas_processamento` foram criados conforme as definições aprovadas. Os relacionamentos Eloquent foram configurados nos dois sentidos para cada chave estrangeira do domínio.

## 1. Entidades e relacionamentos

```mermaid
erDiagram
    USERS ||--o{ SOLICITACOES_REEMBOLSO : possui
    SOLICITACOES_REEMBOLSO ||--o{ DESPESAS : contem
    CATEGORIAS_DESPESA |o--o{ DESPESAS : classifica
    DESPESAS ||--o{ MOTIVOS_REPROVACAO : possui
    SOLICITACOES_REEMBOLSO ||--o{ TENTATIVAS_PROCESSAMENTO : registra
```

| Tabela | Model Eloquent | Finalidade |
| --- | --- | --- |
| `users` | `User` | Titular autenticado, já implementado na B01. |
| `solicitacoes_reembolso` | `SolicitacaoReembolso` | Identificação, situação, etapa do wizard e valores consolidados. |
| `categorias_despesa` | `CategoriaDespesa` | Catálogo compartilhado de categorias de despesa. |
| `despesas` | `Despesa` | Informações e resultado individual de cada despesa. |
| `motivos_reprovacao` | `MotivoReprovacao` | Regras infringidas por uma despesa e respectivas mensagens. |
| `tentativas_processamento` | `TentativaProcessamento` | Histórico de execuções técnicas e ciclos de processamento. |

Cada solicitação pertence a um usuário e pode conter várias despesas e tentativas. Uma despesa ou tentativa pertence a uma única solicitação. Cada despesa pode possuir vários motivos de reprovação em uma tabela relacional própria.

| Relacionamento `HasMany` | Relacionamento inverso `BelongsTo` | Chave estrangeira |
| --- | --- | --- |
| `User::solicitacoesReembolso()` | `SolicitacaoReembolso::usuario()` | `usuario_id` |
| `SolicitacaoReembolso::despesas()` | `Despesa::solicitacaoReembolso()` | `solicitacao_reembolso_id` |
| `CategoriaDespesa::despesas()` | `Despesa::categoria()` | `categoria_id` |
| `Despesa::motivosReprovacao()` | `MotivoReprovacao::despesa()` | `despesa_id` |
| `SolicitacaoReembolso::tentativasProcessamento()` | `TentativaProcessamento::solicitacaoReembolso()` | `solicitacao_reembolso_id` |

Os relacionamentos declaram explicitamente suas chaves estrangeiras em português e utilizam `id` como chave de referência. A categoria da despesa pode ser nula durante o rascunho, conforme a migration.

## 2. Tabela `solicitacoes_reembolso`

| Coluna | Tipo PostgreSQL | Aceita nulo? | Valor inicial | Finalidade |
| --- | --- | --- | --- | --- |
| `id` | bigint | Não | Autoincremento | Chave primária. |
| `usuario_id` | bigint | Não | Usuário autenticado | Chave estrangeira para `users.id`. |
| `protocolo` | varchar(26) | Não | ULID | Identificador único gerado na criação do rascunho. |
| `nome_solicitante` | varchar(255) | Sim | `NULL` | Nome informado na primeira etapa. |
| `cpf` | varchar(11) | Sim | `NULL` | CPF normalizado com 11 dígitos. |
| `email` | varchar(255) | Sim | `NULL` | E-mail informado na solicitação. |
| `departamento` | varchar(255) | Sim | `NULL` | Departamento informado pelo solicitante. |
| `justificativa` | text | Sim | `NULL` | Justificativa da solicitação. |
| `situacao` | varchar(32) | Não | `rascunho` | Situação no ciclo de vida da solicitação. |
| `etapa_atual` | smallint | Não | `1` | Etapa de retomada do wizard, representada pelo enum `EtapaSolicitacao`. |
| `ciclo_processamento` | integer | Não | `0` | Incrementado ao confirmar o primeiro envio e ao iniciar um reprocessamento manual. |
| `total_solicitado_centavos` | bigint | Não | `0` | Soma das despesas com valores preenchidos. |
| `total_aprovado_centavos` | bigint | Sim | `NULL` | Valor aprovado pela análise. |
| `total_reprovado_centavos` | bigint | Sim | `NULL` | Valor reprovado pela análise. |
| `quantidade_aprovada` | integer | Sim | `NULL` | Quantidade de despesas aprovadas. |
| `quantidade_reprovada` | integer | Sim | `NULL` | Quantidade de despesas reprovadas. |
| `enviada_em` | timestamp | Sim | `NULL` | Data e hora da confirmação do envio inicial. |
| `concluida_em` | timestamp | Sim | `NULL` | Data e hora da conclusão bem-sucedida da análise. |
| `created_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data de criação. |
| `updated_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data da última atualização. |

O protocolo identifica a solicitação desde o primeiro rascunho e permanece o mesmo nos reprocessamentos. A identificação do solicitante é independente do cadastro da conta, enquanto a titularidade é determinada por `usuario_id`. A possibilidade de gravar campos nulos permite recuperar rascunhos em qualquer etapa do wizard.

Os cinco campos de identificação tornam-se obrigatórios na validação da primeira etapa e na confirmação do envio. Os resultados consolidados permanecem nulos enquanto a análise está pendente. Após a publicação, zero representa um total ou uma quantidade efetivamente calculados para um grupo vazio. As datas `created_at` e `updated_at` seguem a convenção de timestamps do Laravel. A migration inclui a unicidade do protocolo, a chave estrangeira para o usuário, as restrições de situação, etapa, ciclo e totais e os índices de listagem por titularidade descritos na seção 5.

O enum PHP `EtapaSolicitacao` tem tipo base `int` e os casos `IDENTIFICACAO = 1`, `DESPESAS = 2` e `REVISAO = 3`. O cast Eloquent de `etapa_atual` utiliza esse enum, enquanto a coluna é `smallint`, com valor inicial `1` e restrição `CHECK` para aceitar apenas os três valores válidos. O service coordenará as transições a partir da validação de cada etapa.

A migration `2026_12_20_000000_create_solicitacoes_reembolso_table.php` contém a definição aprovada, incluindo a chave estrangeira e as restrições do PostgreSQL. O model `SolicitacaoReembolso` utiliza `HasUlids` com `uniqueIds()` configurado especificamente para a coluna `protocolo`, mantendo a chave primária numérica. Os casts convertem situação e etapa nos enums correspondentes, e valores monetários e quantidades em inteiros. Os campos de identificação podem ser preenchidos em massa, e os dados de controle são atribuídos explicitamente pelo backend. A execução da migration permanece manual.

## 3. Tabela `despesas`

| Coluna | Tipo PostgreSQL | Aceita nulo? | Valor inicial | Finalidade |
| --- | --- | --- | --- | --- |
| `id` | bigint | Não | Autoincremento | Chave primária. |
| `solicitacao_reembolso_id` | bigint | Não | Solicitação autorizada | Chave estrangeira para `solicitacoes_reembolso.id`. |
| `categoria_id` | bigint | Sim | `NULL` | Chave estrangeira para `categorias_despesa.id`. |
| `descricao` | text | Sim | `NULL` | Descrição da despesa. |
| `data_despesa` | date | Sim | `NULL` | Data civil informada pelo usuário. |
| `valor_centavos` | bigint | Sim | `NULL` | Valor em centavos inteiros, estritamente positivo quando informado. |
| `numero_comprovante` | varchar(255) | Sim | `NULL` | Número textual do comprovante, preservando zeros à esquerda e permitindo repetições. |
| `observacoes` | text | Sim | `NULL` | Informações complementares opcionais. |
| `resultado` | varchar(16) | Sim | `NULL` | Resultado individual representado pelo enum `ResultadoDespesa`. |
| `created_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data de criação. |
| `updated_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data da última atualização. |

Valores são armazenados em centavos inteiros. R$ 500,00 corresponde a 50000 centavos. O limite técnico é de 999999999999 centavos para cada despesa e para a soma da solicitação, preservando a representação inteira exata no PHP, PostgreSQL e TypeScript. A regra de negócio de R$ 500,00 é aplicada pelo worker após o envio.

O enum PHP `ResultadoDespesa` tem tipo base `string` e os casos `APROVADA = 'aprovada'` e `REPROVADA = 'reprovada'`. Durante o rascunho e enquanto a análise estiver pendente, `resultado` permanece nulo. A migration contém uma restrição `CHECK` para os valores previstos e o model utiliza o cast para o enum.

Uma despesa reprovada possui ao menos um registro associado na tabela `motivos_reprovacao`. Despesas pendentes ou aprovadas possuem zero motivos associados. O `DespesaRepository` publica os resultados individuais e substitui os motivos associados usando a relação Eloquent. A gravação integra a transação de conclusão coordenada pelo `ProcessamentoReembolsoService`.

Os campos obrigatórios de uma despesa são exigidos ao avançar para a revisão e na confirmação do envio. A data da despesa pode ser futura e o comprovante pode aparecer em outras despesas da mesma solicitação, conforme as regras da análise assíncrona. A chave estrangeira prevê exclusão em cascata e o índice composto de `solicitacao_reembolso_id` e `numero_comprovante` permite localizar todos os comprovantes da solicitação.

A migration `2026_12_20_000002_create_despesas_table.php` implementa essa definição. O model `Despesa` converte a data da despesa em data Eloquent, o valor em inteiro e o resultado em `ResultadoDespesa`. Os atributos de controle da solicitação e da análise são atribuídos explicitamente pelo backend.

O `DespesaService` sincroniza a lista de despesas recebida em `SalvarDespesasDTO`. O `DespesaRepository` realiza as inserções, atualizações e exclusões restringindo a operação à solicitação do titular. A transação bloqueia a solicitação, verifica a Policy, protege os identificadores das categorias referenciadas e persiste o total em centavos e a etapa atual. Uma repetição do mesmo conteúdo mantém a quantidade e os valores dos itens, sem acrescentar duplicatas. Os itens com identificador existente preservam sua chave primária.

A operação `SolicitacaoReembolsoService::confirmar` verifica a titularidade e a etapa de revisão dentro de uma transação com bloqueio pessimista da solicitação. As regras de validação de identificação e despesas são compartilhadas pelos FormRequests e pela validação dos dados persistidos na confirmação. Com os dados completos, o repository registra `AGUARDANDO_PROCESSAMENTO`, `enviada_em`, o ciclo inicial `1` e o total recalculado em centavos. Uma nova chamada sobre uma solicitação já enviada preserva a data, o protocolo e o ciclo originais. A rota de confirmação registra o Job na fila Database dentro da mesma transação, conforme a estratégia de [processamento assíncrono](08-stack-tecnologica.md#4-processamento-assíncrono-e-concorrência).

### 3.1. Catálogo `categorias_despesa`

Conforme a decisão DP03, o catálogo é compartilhado por todos os usuários, incluindo as categorias iniciais e as cadastradas durante o wizard.

| Coluna | Tipo PostgreSQL | Aceita nulo? | Valor inicial | Finalidade |
| --- | --- | --- | --- | --- |
| `id` | bigint | Não | Autoincremento | Chave primária. |
| `nome` | varchar(100) | Não | Nome informado | Nome único no catálogo e apresentado no seletor. |
| `created_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data de criação. |
| `updated_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data da última atualização. |

O `CategoriaDespesaSeeder` disponibiliza Alimentação, Transporte, Hospedagem, Material de escritório e Outros utilizando `insertOrIgnore`, que permite executar a carga novamente sem duplicar as categorias existentes. O usuário autenticado pode cadastrar novas categorias no mesmo catálogo e editar ou excluir categorias sem despesas vinculadas. O nome é obrigatório e normalizado pela remoção dos espaços nas extremidades, preservando a grafia apresentada ao usuário. A migration `2026_12_20_000001_create_categorias_despesa_table.php` contém um índice único do PostgreSQL sobre `lower(btrim(nome))` e uma restrição de nome preenchido sem espaços nas extremidades, garantindo a unicidade global inclusive quando dois cadastros simultâneos utilizarem diferenças de caixa ou espaços nas extremidades. A validação e o tratamento da restrição de unicidade informam a duplicidade na interface.

O seletor do wizard consulta o catálogo compartilhado. Uma despesa pode ter a categoria nula durante o rascunho e deve possuir uma categoria existente antes do avanço para a revisão. A chave estrangeira preserva as categorias referenciadas pelas despesas. O catálogo é criado antes da tabela `despesas`. As operações de gestão foram integradas ao B03 com uma policy para bloquear alterações e exclusões de categorias referenciadas. Na atualização e na exclusão, os FormRequests validam o identificador da categoria recebido na rota e o nome informado quando aplicável. O controller encaminha um DTO ao service, que realiza a busca e a gravação ou exclusão pelo repository. O service executa a autorização e a persistência dentro de uma transação com bloqueio pessimista da categoria. O índice único trata duplicidades, inclusive sob concorrência, e a chave estrangeira mantém a integridade referencial.

### 3.2. Tabela `motivos_reprovacao`

| Coluna | Tipo PostgreSQL | Aceita nulo? | Finalidade |
| --- | --- | --- | --- |
| `id` | bigint | Não | Chave primária autoincrementável. |
| `despesa_id` | bigint | Não | Chave estrangeira para `despesas.id`. |
| `codigo` | varchar(50) | Não | Identificador estável da regra infringida. |
| `mensagem` | text | Não | Mensagem do motivo apresentado ao usuário. |
| `created_at` | timestamp | Sim | Data de criação gerenciada pelo Eloquent. |
| `updated_at` | timestamp | Sim | Data da última atualização gerenciada pelo Eloquent. |

Os códigos de análise são `valor_acima_limite`, `data_futura` e `comprovante_duplicado`. A combinação `(despesa_id, codigo)` é única, garantindo um registro por regra infringida em cada despesa, inclusive em execuções repetidas. A chave estrangeira utiliza exclusão em cascata. A gravação do resultado e da totalidade dos motivos ocorre na mesma transação de publicação da análise.

A decisão de usar uma tabela relacional substitui a proposta anterior de JSONB. Como a migration de despesas ainda não havia sido executada, sua definição inicial foi ajustada diretamente e a migration `2026_12_20_000003_create_motivos_reprovacao_table.php` foi criada para a nova tabela, com o model `MotivoReprovacao`.

## 4. Tabela `tentativas_processamento`

| Coluna | Tipo PostgreSQL | Aceita nulo? | Valor inicial | Finalidade |
| --- | --- | --- | --- | --- |
| `id` | bigint | Não | Autoincremento | Chave primária. |
| `solicitacao_reembolso_id` | bigint | Não | Solicitação processada | Chave estrangeira para `solicitacoes_reembolso.id`. |
| `ciclo` | integer | Não | Ciclo atual da solicitação | Identifica o ciclo de processamento, com valor maior que zero. |
| `numero_tentativa` | smallint | Não | Número da tentativa | Sequência dentro do ciclo, iniciada em 1. |
| `situacao` | varchar(16) | Não | `em_andamento` | Situação técnica da execução, representada pelo enum `SituacaoTentativa`. |
| `data_referencia` | date | Não | Data civil do início da tentativa | Data usada pelas regras de análise durante toda a execução. |
| `iniciada_em` | timestamp | Não | Data e hora de início | Momento em que a execução é iniciada pelo worker. |
| `finalizada_em` | timestamp | Sim | `NULL` | Momento em que o desfecho da tentativa é registrado. |
| `erro` | text | Sim | `NULL` | Resumo técnico do erro ou da interrupção, quando aplicável. |
| `created_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data de criação. |
| `updated_at` | timestamp | Sim | Gerenciado pelo Eloquent | Data da última atualização. |

A combinação de solicitação, ciclo e número da tentativa é única. A chave estrangeira utiliza exclusão em cascata e as restrições `CHECK` exigem ciclo e número da tentativa maiores que zero, uma situação válida, término nulo enquanto a execução estiver em andamento e término igual ou posterior ao início nas situações finais.

O enum `SituacaoTentativa` tem tipo base `string` e os casos `EM_ANDAMENTO = 'em_andamento'`, `SUCESSO = 'sucesso'`, `FALHA = 'falha'` e `INTERROMPIDA = 'interrompida'`. A situação de sucesso indica publicação bem-sucedida do resultado da análise, incluindo solicitações com despesas reprovadas. O `TentativaProcessamentoRepository` encerra tentativas ainda em andamento do mesmo ciclo ao registrar uma nova tentativa, mantendo o histórico anterior.

As tentativas automáticas preservam o ciclo e incrementam `numero_tentativa`. O reprocessamento manual incrementa `ciclo_processamento` na solicitação, inicia uma tentativa de número 1 no novo ciclo e preserva o histórico anterior. Por exemplo, um ciclo com três falhas contém os registros `(1, 1)`, `(1, 2)` e `(1, 3)`; o primeiro processamento após reenvio manual recebe `(2, 1)`. A data de referência é calculada no início de cada tentativa no fuso `America/Sao_Paulo`, para que as regras utilizem uma data consistente durante a execução.

A migration `2026_12_20_000004_create_tentativas_processamento_table.php` implementa essa definição, e o model `TentativaProcessamento` configura os casts de inteiros, situação, data de referência e horários de execução. A situação inicial é `em_andamento` no banco e no model. A execução da migration permanece manual.

A tentativa é criada na mesma transação em que a solicitação passa para Processando. Durante a publicação, o service bloqueia a solicitação pelo ID e ciclo e verifica a tentativa em andamento antes de gravar os resultados. O `ResultadoConsolidadoDTO` transporta os valores e as quantidades para o `SolicitacaoReembolsoRepository`, que registra a situação Processada e a data de conclusão. O término da tentativa como Sucesso é gravado na mesma transação. Em caso de exceção, a publicação sofre rollback, a tentativa recebe o desfecho Falha com um resumo técnico e a solicitação aguarda uma nova tentativa até o limite definido. No reprocessamento manual, o service verifica a situação Falha e o ciclo esperado, incrementa o ciclo atual, remove apenas resultados residuais das despesas e encaminha um novo Job na mesma transação. O histórico das tentativas anteriores permanece associado à solicitação.

## 5. Restrições e índices

- Chaves estrangeiras garantem a integridade entre usuários, solicitações, despesas, categorias e tentativas. A exclusão em cascata de solicitações e seus registros dependentes mantém o comportamento de exclusão completa da conta já existente na B01. Categorias do catálogo permanecem disponíveis após a exclusão de uma conta, e a remoção de uma categoria referenciada é restringida. Jobs associados a solicitações removidas encerram a execução de forma segura.
- O nome da categoria possui índice único sobre `lower(btrim(nome))`, para evitar duplicidades globais.
- O protocolo possui índice único. A combinação de solicitação, ciclo e número da tentativa também possui índice único.
- As consultas paginadas utilizam índices em `(usuario_id, created_at, id)` e `(usuario_id, situacao, created_at, id)`.
- As despesas possuem índice em `(solicitacao_reembolso_id, numero_comprovante)` para apoiar a recuperação dos itens e a verificação de duplicidade, permitindo comprovantes repetidos.
- Restrições `CHECK` limitam situações, resultados, etapas, ciclos, quantidades e valores monetários a domínios válidos. Os campos nulos necessários ao rascunho são aceitos. A validação integral ocorre na confirmação do envio.

## 6. Implementação do backend

| Ordem | Entrega | Objetivo |
| ---: | --- | --- |
| 1 | Migrations de solicitações, categorias, despesas, motivos e tentativas | Criar as tabelas na ordem de dependência, com chaves estrangeiras, tipos, restrições e índices. |
| 2 | Enums PHP e models Eloquent | Definir `SituacaoSolicitacao`, `EtapaSolicitacao`, `ResultadoDespesa` e `SituacaoTentativa`, configurar casts e relacionamentos, incluindo `User::solicitacoesReembolso()`. |
| 3 | Factories e testes Pest | Criar dados fictícios para os cenários de persistência, integridade referencial e relacionamentos. |
| 4 | Repositories, Policies e testes de cada caso de uso (B03 a B06) | Centralizar as consultas e a persistência exigidas pelos services e autorizar as operações à medida que os controllers forem implementados. |

As situações de uma solicitação são representadas pelo enum `SituacaoSolicitacao`, com os valores `rascunho`, `aguardando_processamento`, `processando`, `processada` e `falha`. Os repositories concentram as operações de acesso a dados utilizadas pelos services. A `SolicitacaoReembolsoPolicy` protege os fluxos de edição, envio, consulta e reprocessamento. As consultas de solicitações realizadas pelo usuário são filtradas pelo identificador do usuário autenticado. A política de autorização protege cada operação sobre a solicitação, e despesas e tentativas são acessadas a partir da respectiva solicitação autorizada. Os testes automatizados verificam as fronteiras de autorização.

As cinco Factories do domínio foram criadas em `database/factories/`, com dados fictícios e vínculos Eloquent. A suíte `tests/Feature/PersistenciaReembolsoTest.php` utiliza a sintaxe nativa do Pest e cobre rascunhos, relacionamentos, casts, duplicidade de comprovantes, restrições de integridade, unicidade do catálogo, motivos e tentativas, Seeder e exclusão em cascata. O trait `DatabaseTransactions` permite executar esses testes com rollback dos dados utilizados, a partir de uma estrutura previamente migrada na base isolada `reembolsos_teste`. A preparação das migrations continua manual, conforme as instruções em [INSTALL.md](../../INSTALL.md).

As Factories foram verificadas com atributos fictícios em memória, o Pint passou e o Pest localizou 18 cenários de teste no container. Após a preparação manual da base de testes, o responsável pelo produto confirmou a aprovação da suíte de persistência em 20/12/2026.

## 7. Critérios de conclusão do B02

- [x] Modelagem revisada e migrations criadas com integridade referencial e índices.
- [x] Solicitação em rascunho pode existir com campos incompletos e sem despesas.
- [x] Relacionamentos Eloquent recuperam despesas e tentativas associadas à solicitação.
- [x] Comprovantes repetidos podem ser persistidos para análise posterior.
- [x] Valores monetários e estados utilizam casts e restrições coerentes.
- [x] Testes de persistência verificam o vínculo obrigatório entre solicitação e usuário titular.
- [x] Migrations da B02 registradas como executadas no banco de desenvolvimento, conforme consulta de `php artisan migrate:status`.
- [x] Factories dos cinco models criadas e suíte de persistência implementada com Pest.
- [x] Testes de integração validados na base dedicada, conforme confirmação do responsável pelo produto.

O B02 prepara a estrutura de persistência e titularidade. O preenchimento e a retomada dos rascunhos são entregues na B03; envio, execução assíncrona e publicação dos resultados na B04; tratamento de falhas e reprocessamento na B05. Cada entrega inclui seus repositories, Policies e testes de autorização conforme os casos de uso.

O `SolicitacaoReembolsoSeeder` integra a carga inicial da conta de demonstração e reutiliza as factories para criar 150 solicitações distribuídas pelas cinco situações. Os resultados concluídos são publicados pelo service real de processamento, com totais consolidados, motivos de reprovação e histórico de tentativas. Protocolos estáveis tornam a carga repetível e preservam alterações do usuário. A distribuição e o comando de execução estão descritos em [INSTALL.md](../../INSTALL.md#dados-fictícios-para-demonstração). A suíte `SolicitacaoReembolsoSeederTest` verifica a distribuição por situação, a coerência dos resultados e a repetição da carga sem registros duplicados.
