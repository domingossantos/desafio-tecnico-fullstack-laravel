# Backlog e plano de entrega

## 1. Priorização

Os requisitos RF01 a RF07 e os requisitos técnicos, testes e entregáveis do [enunciado oficial](../../README.md) são obrigatórios. O backlog está ordenado pelas dependências para construir uma solução demonstrável de ponta a ponta. As estimativas abaixo são uma proposta de organização para a janela de 6 a 8 horas informada no desafio e podem ser revisadas conforme a implementação.

| Ordem | Item | Escopo | Referências | Dependências | Estimativa |
| ---: | --- | --- | --- | --- | --- | ---: |
| 1 | B01 — Fundação | Inicializar a [stack escolhida](08-stack-tecnologica.md), preparar ambiente, autenticação, configuração inicial do banco e da fila. | US01, RT01–RT06 | — | 45 min |
| 2 | B02 — Persistência e acesso | [Modelagem física](09-modelagem-persistencia.md), migrations, modelos Eloquent, relações, protocolo, situações, histórico de tentativas, titularidade e testes de persistência. | US02, RT02–RT04, RT07–RT09 | B01 | 45 min |
| 3 | B03 — Wizard e rascunhos | Três etapas, validação no servidor, gerenciamento de despesas, total em tempo real, persistência parcial, retomada e revisão, com repositories e Policies correspondentes. | US02–US06 | B01, B02 | 100 min |
| 4 | B04 — Envio e análise | Confirmação atômica, fila real, regras individuais, motivos, consolidação monetária e publicação do resultado. | US06–US08, RT04–RT10 | B02, B03 | 60 min |
| 5 | B05 — Falhas e reprocessamento | Tentativas limitadas, logs, recuperação, consistência e proteção contra execução duplicada ou concorrente. | US11, RT06, RT10 | B04 | 50 min |
| 6 | B06 — Consulta e acompanhamento | Listagem, filtros, paginação, detalhes, atualização automática da situação e ação de reprocessamento. | US09, US10, US11 | B02, B04, B05 | 55 min |
| 7 | B07 — Homologação e ajustes | Completar testes automatizados, executar cenários de ponta a ponta e corrigir problemas identificados. | [Cenários de teste](06-testes-homologacao.md) | B01–B06 | 60 min |
| 8 | B08 — Entrega | Seeders, `.env.example`, `INSTALL.md`, decisões técnicas, validação da instalação e preparação do PR. | Seções 7, 9 e 10 do enunciado | B01–B07 | 35 min |
| | | **Total estimado** | | | **450 min (7h30)** |

Os testes específicos de cada funcionalidade devem ser desenvolvidos durante os respectivos itens. B07 concentra a revisão da cobertura e a execução integrada. A atenção a falhas, precisão monetária e concorrência começa desde a modelagem e acompanha o desenvolvimento.

Repositories e Policies serão implementados de forma incremental, junto aos controllers e services que utilizam cada operação. Os casos de uso de B03 a B06 que expõem solicitações e seus dados aos usuários incluirão consultas restritas à titularidade, autorização das ações protegidas e os testes correspondentes de acesso entre usuários.

## 2. Checklist de desenvolvimento

- [x] B01 — Ambiente funcional e usuário capaz de cadastrar-se, entrar e sair da aplicação. Validação registrada na [documentação da stack](08-stack-tecnologica.md#8-histórico-de-validação-da-fundação-b01).
- [x] B02 — Persistência, integridade referencial, relacionamentos e titularidade dos registros verificadas. Aprovação da suíte confirmada pelo responsável pelo produto em 20/12/2026.
- [x] B03 — Wizard funcional nas três etapas, capaz de salvar e recuperar um rascunho, com autorização e testes de acesso entre usuários. A confirmação do envio integra o B04.
- [x] B04 — Solicitação aceita com worker parado e posteriormente analisada com resultados coerentes.
- [x] B05 — Falha técnica recuperável, esgotamento das tentativas, reprocessamento e consistência diante de Jobs repetidos.
- [x] B06 — Consulta responsiva com filtros, paginação, detalhes e acompanhamento automático.
- [x] B07 — Testes automatizados, verificações locais do CI e homologação funcional concluídos, com aprovação também do CI da branch publicada.
- [ ] B08 — Instalação documentada, entregáveis completos e PR preparado.

### Sequência de desenvolvimento do B03

1. Ponto de entrada para nova solicitação e recuperação de rascunhos existentes do usuário autenticado, com criação do protocolo, situação inicial e autorização.
2. Primeira etapa do wizard, com formulário de identificação, validação, salvamento parcial e avanço para despesas.
3. Segunda etapa, com catálogo compartilhado, criação de categorias, despesas dinâmicas, validação e cálculo preciso do total.
4. Terceira etapa, com revisão, retorno para correções e preservação dos dados. A operação de confirmação e envio à fila será integrada no B04.

Os quatro incrementos estão implementados, com identificação, gestão de categorias, edição e persistência de múltiplas despesas, cálculo do total em centavos, retomada da etapa gravada e revisão completa dos dados, com retorno para correções. A confirmação e o envio para processamento foram integrados no B04.

Cada incremento inclui os repositories, Form Requests, DTOs, services, controllers, Policies e testes necessários ao fluxo implementado.

### Sequência de desenvolvimento do B04

- [x] Confirmação transacional da solicitação. Revalidar os dados persistidos, verificar titularidade e etapa de revisão, recalcular o total, registrar o primeiro ciclo e bloquear novas alterações e confirmações duplicadas. Operação de service validada por testes de integração.
- [x] Enfileiramento e ativação da confirmação na interface. Registrar o Job na fila Database dentro da mesma transação da confirmação e disponibilizar a rota e o diálogo de confirmação.
- [x] Implementação das três regras de análise individual das despesas, com resultados e motivos retornados em DTOs e testes sobre as despesas persistidas.
- [x] Publicação e consolidação dos resultados, totais, quantidades e situação final.

A confirmação pública registra o Job `ProcessarSolicitacaoReembolso` na fila `reembolsos` com o identificador da solicitação e o ciclo de processamento. O service utiliza `Bus::dispatch` dentro da transação PostgreSQL e o Job configura `beforeCommit()` para que os dois registros sejam confirmados ou revertidos juntos. Os testes verificam a fila real, a duplicidade de envio, a autorização e o rollback em caso de falha.

O `ProcessamentoReembolsoService` recebe um `AnalisarSolicitacaoDTO` com o identificador da solicitação e a data civil de referência. Consulta as despesas pelo `DespesaRepository`, contabiliza os comprovantes normalizados e retorna um `ResultadoAnaliseDespesaDTO` por despesa, com valor em centavos, resultado e todos os códigos de reprovação aplicáveis. As mensagens dos motivos estão definidas no enum `CodigoMotivoReprovacao`. A suíte de análise cobre os limites monetários e de data, a igualdade textual e o escopo dos comprovantes, regras simultâneas e dados incompletos.

O Job injeta o service no método `handle` e encaminha um `ProcessarSolicitacaoDTO` com o ID da solicitação e o ciclo. A primeira transação bloqueia a solicitação pelo ciclo, registra a tentativa com a data civil de início e torna a situação Processando visível após o commit. A segunda transação bloqueia novamente a solicitação, verifica se a tentativa continua em andamento, executa a análise e publica os resultados, motivos, totais, quantidades, data de conclusão e situação Processada. O registro de sucesso da tentativa integra essa transação. Jobs de ciclos antigos, solicitações excluídas ou já concluídas encerram a execução sem alterações.

Uma falha técnica durante a publicação reverte seus resultados e encerra a tentativa com falha. Uma tentativa que ficou em andamento é encerrada como interrompida quando outra tentativa do mesmo ciclo é iniciada. A suíte de publicação consome um Job real por meio do worker do Laravel na base de testes, verifica os totais do exemplo do README e cobre motivos múltiplos, grupos vazios, centavos exatos, Jobs obsoletos e rollback.

### Sequência de desenvolvimento do B05

- [x] Tentativas automáticas com limite de três execuções por ciclo, intervalos de 10 e 30 segundos e transição para Falha após o esgotamento.
- [x] Registro detalhado de erros técnicos e acompanhamento de interrupções do processamento.
- [x] Reprocessamento manual autorizado de uma solicitação em Falha, registrando novo ciclo e enfileirando o Job atomicamente.
- [x] Testes de integração e concorrência do fluxo de falhas e reprocessamento completo.

O `ProcessarSolicitacaoReembolso` declara o limite de tentativas, backoff e timeout. A configuração do worker também fornece o limite e o backoff para mensagens enfileiradas antes dessa alteração. O `ProcessamentoReembolsoService` consulta o número da última tentativa do ciclo sob o bloqueio da solicitação antes de iniciar uma nova execução. A primeira e a segunda falhas técnicas deixam a solicitação aguardando outra tentativa e a terceira transita para Falha na mesma transação que encerra a tentativa. O callback `failed()` encaminha um `FalhaDefinitivaProcessamentoDTO` ao service e permite encerrar uma tentativa interrompida quando o worker esgota suas reservas. A solicitação e o ciclo são revalidados antes do encerramento.

Os testes com a fila Database verificam os tempos de disponibilização após as falhas, incluindo payloads anteriores à configuração do Job, conclusão após uma falha recuperável, esgotamento, reserva expirada e bloqueio de uma quarta execução. O histórico de tentativas e os resultados já publicados são preservados.

Os Jobs e os logs de processamento incluem as tags `solicitacao:{id}` e `ciclo:{id}:{ciclo}` para pesquisa no Telescope. O contexto dos logs contém o identificador da solicitação, o ciclo, o UUID do Job, a reserva da fila, o identificador e o número da tentativa e sua data de referência. Os eventos de início e conclusão usam nível INFO, as interrupções usam WARNING e as falhas técnicas usam ERROR. O contexto registra a classe, o código e a origem da exceção, evitando incluir o conteúdo da identificação ou das despesas. O Laravel continua registrando a exceção no seu mecanismo padrão. Uma falha antes da criação da tentativa também é registrada com os identificadores disponíveis.

Após expirar a reserva do Job interrompido, a fila entrega-o novamente e o service registra a tentativa anterior como Interrompida antes de iniciar a próxima. Uma primeira entrega repetida durante uma tentativa em andamento é ignorada, e callbacks de reservas anteriores ou ciclos obsoletos preservam as execuções mais recentes. Os testes verificam a retomada de uma reserva expirada por meio do worker real, a correlação dos logs e o encerramento técnico definitivo. O worker de desenvolvimento acompanha os arquivos PHP e de configuração montados a partir do projeto, sendo reiniciado para carregar as alterações de código.

O reprocessamento manual está disponível na listagem para solicitações em Falha, mediante confirmação. A rota POST `/solicitacoes/{protocolo}/reprocessar` recebe o ciclo exibido ao usuário, validado pelo `ReprocessarSolicitacaoRequest` e transportado em `ReprocessarSolicitacaoDTO`. A policy verifica a titularidade e o service valida a situação e o ciclo esperado sob bloqueio da solicitação. O repository incrementa o ciclo, limpa eventuais resultados residuais e registra Aguardando processamento. O novo Job é inserido na fila Database dentro da mesma transação. O protocolo, os dados enviados, o total solicitado, a data do envio inicial e o histórico das tentativas anteriores são preservados.

Os testes verificam a conclusão do novo ciclo pela fila real, a rejeição de pedidos de ciclos anteriores mesmo quando uma análise posterior falha, a autorização, a validação e o rollback da operação em caso de erro no enfileiramento. Os testes de concorrência executam workers e requisições independentes, utilizando bloqueios reais do PostgreSQL. Verificam a publicação única de resultados, a interrupção do worker na primeira e na terceira tentativa, a proteção contra reprocessamentos concorrentes e mensagens de ciclos anteriores. A recuperação após três falhas automáticas e o reprocessamento manual também foram exercitados na fila Database. As duas suítes passaram com 13 testes e 165 asserções.

### Sequência de desenvolvimento do B06

- [x] Filtros por situação e período de criação e paginação no servidor, com o nome do solicitante na listagem.
- [x] Visualização da solicitação Processada, com dados de identificação, valores consolidados, quantidades, resultado por despesa e motivos de reprovação.
- [x] Acompanhar solicitações aguardando processamento, processando ou em falha e disponibilizar o reprocessamento nos detalhes.
- [x] Atualizar automaticamente a situação na listagem e nos detalhes com recargas parciais do Inertia a cada cinco segundos, conforme DP05.
- [x] Reprocessamento em lote das solicitações em Falha selecionadas na página atual, com confirmação, limite de quinze registros e validação transacional de titularidade, situação e ciclo de processamento.

### Sequência de homologação do B07

- [x] Revisar a cobertura dos nove cenários mínimos da seção 6 do enunciado e completar os casos de retomada após novo login e rejeição de valores textuais nas despesas.
- [x] Executar a suíte completa e as verificações locais do CI, conferindo o último pipeline publicado.
- [x] Confirmar a execução do CI após publicar as alterações finais do B07. A execução [CI #11](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50727623055) passou com 275 testes e 2.869 asserções.
- [x] Validar a jornada de reembolso, a fila e a recuperação de falhas por meio dos testes funcionais realizados durante o desenvolvimento e das suítes automatizadas.
- [x] Conferir a interface e a responsividade em dispositivos móveis, conforme validação do responsável pelo produto.
- [x] Completar os cenários de confirmação e edição concorrentes, executar novamente as verificações locais e registrar o resultado final no [roteiro de homologação](06-testes-homologacao.md).

### Sequência de entrega do B08

- [x] Revisar os entregáveis obrigatórios da seção 7 do enunciado, conferir o versionamento e a presença das configurações de instalação.
- [x] Validar a instalação a partir de um clone limpo seguindo o `INSTALL.md`, com confirmação do responsável pelo produto em 21/12/2026.
- [x] Consolidar as justificativas de arquitetura, os resultados dos testes e as limitações conhecidas no `INSTALL.md` e na documentação técnica.
- [x] Incluir a documentação no Git e confirmar o CI da branch publicada.
- [ ] Preparar e abrir o Pull Request de entrega.

## 3. Definição de pronto (DoD)

Um item obrigatório pode ser considerado concluído quando atender aos seguintes critérios aplicáveis.

- Os critérios de aceitação das histórias relacionadas foram satisfeitos.
- A funcionalidade opera pelo fluxo normal da aplicação e protege o acesso e a integridade dos dados no servidor.
- Estados de carregamento, validação, confirmação e erro estão representados adequadamente na interface, quando pertinente.
- Os testes aplicáveis estão implementados e executados com resultado registrado.
- As decisões técnicas e configurações relevantes estão refletidas na documentação.
- O código está revisado e versionado em commits com mensagens representativas.

A entrega final requer, adicionalmente, a verificação do roteiro de instalação e da lista de entregáveis.

## 4. Diferenciais opcionais

| Item | Benefício | Prioridade |
| --- | --- | --- |
| Docker Compose para toda a aplicação | Iniciar aplicação, PostgreSQL e worker a partir do clone usando um único comando, conforme a decisão de infraestrutura da fundação. | Incorporado ao B01 |
| GitHub Actions | Executar verificações automatizadas continuamente. | Incorporado após o B02 |
| Observabilidade das filas | Facilitar a investigação de latência, falhas e Jobs pendentes. | Implementado com Telescope e logs de processamento no B05 |
| Diagrama técnico de arquitetura ou modelo físico | Comunicar as decisões de implementação efetivamente adotadas. | Documentado em arquitetura e modelagem |
| Testes adicionais de concorrência e recuperação | Aumentar a confiança em situações de execução anormal. | Implementados no B05 e ampliados no B07 |

## 5. Checklist de entrega do repositório

- [x] Código-fonte completo do backend e frontend, incluindo os lockfiles de dependências, versionado.
- [x] Migrations, factories e seeders com dados fictícios versionados.
- [x] Testes automatizados com os cenários mínimos do desafio, incluindo os 275 testes aprovados no B07.
- [x] `.env.example` versionado com a configuração local de aplicação, PostgreSQL e fila Database, chave de aplicação vazia e credenciais fictícias.
- [x] `INSTALL.md` versionado, com instruções de instalação, execução, dados fictícios, testes e reprodução de falha técnica.
- [x] Documentação das decisões de arquitetura, resultados da homologação e limitações conhecidas consolidada e versionada em `docs/produto/`.
- [x] Instalação verificada a partir de um clone limpo em um ambiente Docker com volumes independentes, conforme confirmação do responsável pelo produto.
- [x] README original preservado desde a revisão do enunciado anterior à implementação.
- [x] Arquivos `.env`, chaves armazenadas em `storage/` e caches ignorados. A revisão dos caminhos rastreados, do histórico de nomes de arquivos e de padrões comuns de credenciais no código versionado não identificou arquivos de ambiente particulares ou chaves reais.

A revisão de 21/12/2026 também confirmou a validade das configurações Compose de avaliação e desenvolvimento com `docker compose config --quiet` e `docker compose -f compose.yaml -f compose.dev.yaml config --quiet`. Os arquivos temporários `storage/framework/lsp-*.php` estão excluídos do Git e do contexto de build. Após a revisão, o responsável pelo produto confirmou a instalação bem-sucedida a partir do clone de validação. O commit publicado `c22f601`, com a documentação e o `INSTALL.md`, passou em todas as etapas do CI #11.

## 6. Procedimento de submissão

O processo de entrega oficial está descrito na [seção 9 do enunciado](../../README.md#9-como-entregar-o-desafio).

1. Trabalhar no fork individual, na branch `feature/solucao-desafio`.
2. Manter commits ao longo do desenvolvimento, com mensagens claras.
3. Enviar a branch ao fork e abrir um Pull Request direcionado à branch padrão do repositório original do desafio (`domingossantos/desafio-tecnico-fullstack-laravel`).
4. Usar o título `Desafio Full Stack Laravel — SEU NOME`.
5. Preencher a descrição com resumo da implementação, tecnologias utilizadas, decisões técnicas, resultado dos testes, funcionalidades não concluídas, tempo aproximado dedicado e ferramentas de IA utilizadas, incluindo como os resultados foram validados, se aplicável.
6. Manter o PR aberto para avaliação da equipe e encaminhar seu link pelo canal informado no convite.

## 7. Critérios de revisão final

A revisão da solução deve considerar os critérios oficiais de avaliação, incluindo atendimento funcional, organização da arquitetura, modelagem e integridade, processamento assíncrono efetivo, tratamento de falhas e concorrência, experiência do wizard, segurança, testes, facilidade de instalação, histórico de commits e capacidade de justificar as decisões técnicas durante a entrevista.
