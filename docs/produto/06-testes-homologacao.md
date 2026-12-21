# Estratégia de testes e homologação

## 1. Objetivo

Verificar os requisitos obrigatórios do [enunciado](../../README.md#6-testes-automatizados) e os [critérios de aceitação](01-historias-aceitacao.md). O documento apresenta os cenários de referência dos testes, os roteiros de demonstração e os resultados registrados durante a homologação com Pest.

## 2. Cenários de teste automatizado

### Autenticação e autorização

| ID | Cenário | Resultado esperado | Critério |
| --- | --- | --- | --- |
| CT01 | Cadastrar usuário, autenticar com credenciais válidas, tentar credenciais inválidas e efetuar logout. | Fluxo de autenticação funcional e acesso protegido antes do login e após o logout. | CA01.1–CA01.4 |
| CT02 | Criar solicitações para dois usuários, autenticar como um deles e consultar a listagem com e sem filtros. | Somente as solicitações do titular são retornadas. | CA02.1 |
| CT03 | Tentar consultar, editar, enviar, acompanhar ou reprocessar solicitação alheia, inclusive por requisição direta e identificador de despesa. | Operações rejeitadas; nenhum dado alheio é exposto ou alterado. | CA02.2–CA02.4 |

### Wizard, validação e rascunhos

| ID | Cenário | Resultado esperado | Critério |
| --- | --- | --- | --- |
| CT04 | Avançar sem cada campo obrigatório da identificação ou com CPF/e-mail inválido. | Validação no servidor e permanência na etapa. | CA03.1–CA03.3 |
| CT05 | Avançar sem despesas ou com campo obrigatório de despesa ausente. | Avanço impedido e erros de validação. | CA04.1, CA04.4, CA04.5 |
| CT06 | Enviar valores ausentes, zero, negativo, texto e valor com três casas decimais. | Validação estrutural rejeita esses valores. | CA04.4 |
| CT07 | Informar datas inválidas, como 31/02, e datas futuras válidas. | Data de calendário inválida é rejeitada; data futura válida pode ser enviada. | CA04.4, CA04.6 |
| CT08 | Criar solicitação com três despesas, editar uma, remover outra e avançar. | A solicitação mantém apenas os itens corretos e o total corresponde aos valores persistidos. | CA04.2–CA04.5, CA06.1–CA06.2 |
| CT09 | Salvar um rascunho sem todos os campos obrigatórios e sem despesas; posteriormente incluir uma despesa parcial. | Rascunho persistido, situação Rascunho e ausência de Job. | CA05.1–CA05.2, CA05.5 |
| CT10 | Preencher parcialmente o wizard, navegar entre etapas, salvar, efetuar logout e novo login. | Rascunho recuperado com dados e etapa gravados, incluindo as correções e remoções efetuadas. | CA03.4, CA05.2–CA05.5 |
| CT11 | Alterar os dados após chegar à revisão e consultar novamente a revisão. | Dados e total atualizados corretamente. | CA06.1–CA06.2 |
| CT12 | Tentar confirmar uma solicitação incompleta diretamente pela ação de envio. | Confirmação rejeitada; situação permanece Rascunho e nenhum Job é disponibilizado. | CA06.3 |
| CT13 | Confirmar solicitação com valor acima do limite, data futura e comprovante repetido, todos estruturalmente válidos. | Solicitação aceita e encaminhada para análise assíncrona. | CA04.6, CA06.4 |

### Fila, processamento e regras de negócio

| ID | Cenário | Resultado esperado | Critério |
| --- | --- | --- | --- |
| CT14 | Confirmar uma solicitação completa sem executar o worker. | Dados persistidos, situação Aguardando processamento e Job na fila. A análise não ocorre durante a requisição. | CA06.4, CA07.1–CA07.2 |
| CT15 | Consumir o Job de uma solicitação pendente. | Transição por Processando e posterior persistência integral do resultado como Processada. | CA07.3–CA07.4 |
| CT16 | Enviar despesas de R$ 0,01, R$ 499,99, R$ 500,00 e R$ 500,01, sem outras infrações. | Somente a despesa de R$ 500,01 é reprovada por valor. | CA08.1 |
| CT17 | Fixar a data da análise e avaliar despesas de ontem, hoje e amanhã. | Somente a despesa de amanhã é reprovada por data. | CA08.2 |
| CT18 | Analisar três despesas com o mesmo comprovante e outra com comprovante distinto. | As três ocorrências repetidas são reprovadas; a distinta é aprovada se atender às demais regras. | CA08.3, CA08.5 |
| CT19 | Reutilizar um comprovante em solicitações diferentes. | Cada solicitação é avaliada isoladamente pela regra de duplicidade. | CA08.3 |
| CT20 | Avaliar uma despesa com valor de R$ 500,01, data futura e comprovante repetido. | Os três motivos são registrados e seu valor é somado uma única vez ao total reprovado. | CA08.4, CA08.6–CA08.7 |
| CT21 | Executar o exemplo oficial com despesas de R$ 150, R$ 250, R$ 700 e R$ 250. | R$ 1.350,00 solicitados, R$ 650,00 aprovados, R$ 700,00 reprovados e quantidades 3 e 1. | CA08.5–CA08.7 |
| CT22 | Processar uma solicitação com todas as despesas aprovadas e outra com todas as despesas reprovadas. | Ambas terminam Processada; o grupo sem despesas possui total e quantidade zero. | CA07.4, CA08.6–CA08.7 |
| CT23 | Calcular totais com valores fracionários, incluindo R$ 0,10 e R$ 0,20. | A soma é exata em R$ 0,30; as invariantes monetárias e de quantidade são satisfeitas. | CA08.7 |

### Duplicidade, falha e reprocessamento

| ID | Cenário | Resultado esperado | Critério |
| --- | --- | --- | --- |
| CT24 | Confirmar duas vezes o mesmo rascunho. | Um único envio lógico, com os mesmos registros de solicitação e despesas. | CA06.5 |
| CT25 | Tentar editar identificação ou despesas de solicitação enviada, em cada situação posterior ao rascunho. | Toda alteração é rejeitada, inclusive na situação Falha. | CA06.6 |
| CT26 | Executar novamente o Job de uma solicitação já processada. | Resultado, totalizadores e data de conclusão permanecem consistentes e sem duplicação. | CA11.4 |
| CT27 | Simular falha técnica na análise antes de publicar resultados e permitir nova tentativa bem-sucedida. | A tentativa com erro é registrada, nenhum resultado parcial é publicado e a execução posterior conclui a solicitação. | CA11.1–CA11.3 |
| CT28 | Simular erros em todas as tentativas até atingir o limite configurado. | Solicitação em Falha, registros de tentativa preservados e registro técnico do erro. | CA11.1–CA11.3 |
| CT29 | Reprocessar manualmente uma solicitação em Falha e liberar a execução bem-sucedida. | Novo ciclo, retorno à fila, histórico mantido e resultado correto dos mesmos dados enviados. | CA11.5–CA11.6 |
| CT30 | Pedir reprocessamento várias vezes e em situações diferentes de Falha. | Apenas uma solicitação em Falha pode iniciar um novo ciclo; pedidos repetidos não criam ciclos adicionais. | CA11.5–CA11.6 |

### Consulta e filtros

| ID | Cenário | Resultado esperado | Critério |
| --- | --- | --- | --- |
| CT31 | Criar solicitações de situações e datas variadas, inclusive nas datas limite do filtro. | Listagem com campos exigidos; filtros isolados e combinados retornam os registros corretos, incluindo limites do período. | CA09.1–CA09.2 |
| CT32 | Criar quantidade superior ao tamanho de uma página e navegar mantendo situação e período selecionados. | Paginação consistente com filtros, sem exposição de registros alheios. | CA09.3, CA02.1 |
| CT33 | Aplicar filtro sem resultados e informar intervalo de datas inválido. | Estado vazio adequado ou mensagem de validação do filtro. | CA09.4 |
| CT34 | Consultar detalhes de uma solicitação processada, incluindo despesas com diversos motivos. | Identificação, totais, quantidades, data de conclusão, resultado e todos os motivos disponíveis. | CA10.1, CA10.3 |
| CT35 | Consultar a listagem e os detalhes com recargas parciais durante o processamento e após a publicação do resultado ou da falha. | Situação, totais, motivos, paginação e ações atualizados mantendo os critérios; encerramento do acompanhamento quando não houver pendências do titular. | CA10.2–CA10.5 |
| CT36 | Selecionar solicitações em Falha da página atual e confirmar o reprocessamento em lote. Enviar também seleções com protocolo duplicado, ciclo desatualizado, situação inválida ou titular diferente, e simular falha no segundo enfileiramento. | Um Job por solicitação selecionada, filtros e histórico preservados. A operação inteira é revertida quando um item é inelegível ou ocorre falha no enfileiramento. | CA02.2, CA11.5–CA11.6 |

## 3. Verificações de concorrência e recuperação

Estas verificações podem ser executadas como testes adicionais de integração ou por roteiro controlado de homologação, de acordo com a infraestrutura escolhida. A consistência exigida permanece critério obrigatório de funcionamento (RF07).

| ID | Situação reproduzida | Resultado esperado |
| --- | --- | --- |
| CI01 | Duas confirmações simultâneas do mesmo rascunho e edição concorrente com o envio. | Um envio lógico com os dados da versão confirmada. |
| CI02 | Dois workers recebem execuções concorrentes para a mesma solicitação. | Um resultado definitivo consistente, sem duplicação de motivos ou totalizadores. |
| CI03 | Interromper o worker durante processamento e reiniciá-lo após o mecanismo de recuperação da fila. | Tentativa recuperável, sem resultados parciais; conclusão possível ou Falha após o limite. |
| CI04 | Simular problema de publicação do Job durante a confirmação. | A confirmação pode ser retomada com segurança ou a publicação pendente é recuperada; a solicitação não fica esquecida na situação de espera. |
| CI05 | Enviar dois pedidos simultâneos de reprocessamento de uma solicitação em Falha. | Somente um novo ciclo de processamento é iniciado. |
| CI06 | Executar uma mensagem antiga depois do início de um ciclo de reprocessamento. | Nenhum resultado ou situação do ciclo atual é sobrescrito de forma incorreta. |

Os cenários CI01, CI02, CI03, CI05 e CI06 são exercitados em `ConcorrenciaProcessamentoTest`, com workers reais e processos HTTP independentes em uma base PostgreSQL isolada. A verificação CI01 inclui duas confirmações simultâneas e a concorrência entre a confirmação e a edição da identificação ou das despesas, testando as duas ordens das operações. CI04 é exercitado em `ConfirmacaoSolicitacaoTest`. O cenário de falha definitiva seguido de reprocessamento bem-sucedido é exercitado em `TentativasAutomaticasTest`. Os cenários CT31–CT33 e CT34 são cobertos, respectivamente, por `ListagemSolicitacoesTest` e `DetalhesSolicitacaoTest`.

## 4. Roteiro de homologação manual

### HU01 — Jornada do solicitante e fila real

1. Instalar e configurar a aplicação em ambiente local seguindo o [INSTALL.md](../../INSTALL.md).
2. Criar duas contas fictícias e autenticar-se com a primeira.
3. Criar uma solicitação parcialmente preenchida, salvá-la como rascunho, sair e efetuar novo login.
4. Retomar o rascunho, completar os dados e adicionar as despesas do exemplo oficial. Editar e remover um item temporário para verificar a atualização automática do total e a persistência das alterações.
5. Revisar a solicitação, retornar às etapas anteriores para conferir os dados e confirmar com o worker parado.
6. Verificar Aguardando processamento na listagem e nos detalhes e continuar navegando pela aplicação.
7. Iniciar o worker com o comando documentado e acompanhar a atualização automática de situação até Processada.
8. Validar total solicitado de R$ 1.350,00, total aprovado de R$ 650,00, total reprovado de R$ 700,00, três despesas aprovadas, uma reprovada e motivo relacionado ao limite de valor.
9. Aplicar os filtros por situação e período, consultar os detalhes e confirmar que as informações permanecem disponíveis após recarregar e autenticar-se novamente.
10. Autenticar-se com a segunda conta e confirmar que a solicitação da primeira conta está inacessível.

### HU02 — Falha técnica definitiva e reprocessamento

1. Preparar uma solicitação estruturalmente válida e configurar o mecanismo local e controlado de simulação de erro técnico definido na implementação.
2. Confirmar a solicitação e executar o worker.
3. Acompanhar as tentativas automáticas e verificar os registros de erro e o histórico persistido.
4. Verificar a situação Falha ao esgotar o limite, com identificação e despesas bloqueadas e sem resultados parciais.
5. Remover a condição de falha simulada e selecionar Reprocessar nos detalhes.
6. Verificar retorno à fila, nova tentativa, conclusão correta e histórico anterior preservado.

O [INSTALL.md](../../INSTALL.md#reproduzir-falhas-técnicas-e-reprocessamento-hu02) contém o comando para reproduzir HU02 em ambiente de testes, com a base PostgreSQL dedicada e o driver Database da entrega. A simulação ocorre durante as tentativas reais de processamento do Job.

### HU03 — Interface e navegação

1. Conferir as telas em desktop e tela móvel, incluindo um formulário com várias despesas.
2. Validar mensagens de erro de campo, confirmação, carregamento, estado vazio e falha técnica.
3. Verificar ações habilitadas em cada situação, bloqueio de cliques repetidos e retorno para correção antes do envio.
4. Com o worker parado, enviar uma solicitação e acompanhar a listagem ou os detalhes. Conferir a consulta automática de cinco em cinco segundos, iniciar o worker e aguardar o resultado aparecer sem recarregar a página. Durante a espera, simular o modo offline nas ferramentas de desenvolvedor do navegador, conferir o aviso de indisponibilidade e voltar ao modo online para verificar a recuperação. O `AcompanhamentoProcessamentoTest` cobre as respostas das recargas parciais, incluindo a conclusão pela fila real, falha técnica, filtros e paginação; a verificação visual da recuperação integra este roteiro.
5. Em uma listagem com situações variadas, confirmar que somente as solicitações em Falha possuem checkboxes habilitados. Selecionar algumas individualmente e pelo cabeçalho, cancelar o diálogo e confirmar a operação. Conferir o novo ciclo, a atualização automática da situação e a preservação dos filtros. Trocar de página e verificar que a seleção foi limpa.

## 5. Matriz de rastreabilidade

| Requisito | Histórias | Testes e homologação |
| --- | --- | --- |
| RF01 | US01, US02 | CT01–CT03, CT32, HU01 |
| RF02 | US03–US06 | CT04–CT14, CT24–CT25, CI01, HU01, HU03 |
| RF03 | US06, US07 | CT13–CT15, CT24, CI04, HU01 |
| RF04 | US08 | CT13, CT16–CT23, CT34, HU01 |
| RF05 | US06, US07, US08, US11 | CT14–CT15, CT22, CT27–CT30, HU01, HU02 |
| RF06 | US09, US10 | CT31–CT36, HU01, HU03 |
| RF07 | US06, US11 | CT24–CT30, CT36, CI01–CI06, HU02 |
| Requisitos técnicos e qualidade | RT01–RT10 | Revisão de arquitetura e segurança, execução dos testes, verificação da instalação e dos entregáveis |

## 6. Registro da validação final

### Revisão de cobertura do B07

A revisão de 21/12/2026 confirmou a existência de testes automatizados para os nove cenários mínimos da seção 6 do README. Foram complementadas a retomada de rascunho após logout e novo login e a validação de valor textual em uma despesa.

| Cenário obrigatório | Principais suítes que o exercitam |
| --- | --- |
| Validação dos dados da solicitação | `IdentificacaoSolicitacaoTest`, `PersistenciaDespesasTest`, `ConfirmacaoSolicitacaoTest` |
| Cadastro com múltiplas despesas | `PersistenciaDespesasTest` |
| Persistência e retomada de rascunho | `IdentificacaoSolicitacaoTest`, `PersistenciaDespesasTest` |
| Envio da solicitação para a fila | `ConfirmacaoSolicitacaoTest` |
| Regras de negócio e cálculo dos totais | `ProcessamentoReembolsoServiceTest`, `ProcessarSolicitacaoReembolsoTest` |
| Reprovação por valor, data futura e comprovante duplicado | `ProcessamentoReembolsoServiceTest`, `ProcessarSolicitacaoReembolsoTest` |
| Prevenção de processamento duplicado | `ConfirmacaoSolicitacaoTest`, `ProcessarSolicitacaoReembolsoTest`, `ConcorrenciaProcessamentoTest` |
| Restrições de acesso entre usuários | `IdentificacaoSolicitacaoTest`, `PersistenciaDespesasTest`, `ConfirmacaoSolicitacaoTest`, `ListagemSolicitacoesTest`, `DetalhesSolicitacaoTest`, `ReprocessamentoSolicitacaoTest` |
| Falha técnica e reprocessamento | `TentativasAutomaticasTest`, `ObservabilidadeProcessamentoTest`, `ReprocessamentoSolicitacaoTest`, `ConcorrenciaProcessamentoTest` |

Os testes do reprocessamento em lote também verificam o rollback de todas as alterações se uma validação ou enfileiramento falhar. As suítes `ReprocessamentoSolicitacaoTest` e `PersistenciaDespesasTest` passaram com 60 testes e 533 asserções, utilizando a base `reembolsos_teste` já preparada.

Em seguida, foram executadas as 16 suítes de domínio de reembolsos, categorias e dados fictícios, incluindo os cenários com workers e requisições concorrentes. O resultado foi **231 testes aprovados e 2.643 asserções**. A execução utilizou transações e limpeza dos registros específicos dos cenários concorrentes, com a estrutura do banco de testes previamente preparada.

### Execução integrada e CI

Em 21/12/2026, os dez arquivos de teste de autenticação, configurações e dashboard que utilizavam `RefreshDatabase` foram adequados a `DatabaseTransactions`. A estratégia permite executar a suíte completa utilizando a estrutura previamente preparada na base isolada `reembolsos_teste`. Os cenários que registram ou alteram e-mails utilizam endereços fictícios próprios do teste.

| Verificação | Comando | Resultado |
| --- | --- | --- |
| Build do frontend e Wayfinder | `npm run build` | Aprovado |
| ESLint | `npm run lint:check` | Aprovado |
| Prettier | `npm run format:check` | Aprovado |
| TypeScript | `npm run types:check` | Aprovado |
| Pint | `composer lint:check` | Aprovado no código atual do repositório |
| Suíte completa | `docker exec laravel_app php artisan test --compact` | **270 testes aprovados, 2.788 asserções, 19,67 segundos** |

O Pint identificou uma versão anterior de `bootstrap/providers.php` na imagem Docker em execução. O arquivo do repositório passou na verificação de estilo, e a diferença entre as versões consiste nos imports das mesmas classes de providers. A execução dos testes utilizou a imagem existente e os arquivos de teste montados a partir do projeto.

O último commit publicado na branch `feature/solucao-desafio` (`9410bad`) passou em todas as etapas do [GitHub Actions, execução CI #10](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50716125553). As alterações posteriores foram verificadas localmente e terão a validação remota executada após o próximo push.

### Validação funcional e responsividade

Em 21/12/2026, o responsável pelo produto confirmou que realizou verificações manuais da aplicação durante o desenvolvimento e conferiu a adequação do layout em dispositivos móveis. A homologação funcional é sustentada também pelos 270 testes automatizados aprovados, incluindo wizard, fila real, reprocessamento, autorização, filtros e respostas do acompanhamento periódico. Os roteiros HU01–HU03 permanecem disponíveis para reprodução, sem registro de uma execução manual final de cada passo, incluindo a simulação offline do polling.

### Correções e validação final do B07

Em 21/12/2026, `ConcorrenciaProcessamentoTest` passou a exercitar integralmente CI01, utilizando requisições HTTP em processos separados, bloqueios reais de linha no PostgreSQL e a fila Database. Os novos cenários verificam duas confirmações simultâneas, edição de despesas antes e depois da confirmação, e edição da identificação antes e depois da confirmação. Uma única confirmação inicia o ciclo e enfileira o Job. A edição efetivada antes do envio integra a versão confirmada, e a edição posterior é rejeitada. Os testes de despesas também consomem o Job real e conferem os resultados monetários da versão enviada. A suíte de concorrência passou com 9 testes e 167 asserções.

| Verificação final | Resultado |
| --- | --- |
| Suíte completa (`docker exec laravel_app php artisan test --compact`) | **275 testes aprovados, 2.869 asserções, 34,25 segundos** |
| Build e geração de rotas Wayfinder | Aprovado |
| ESLint, Prettier e TypeScript | Aprovados |
| Pint | Aprovado |
| CI no último commit publicado (`9410bad`) | [Execução #10 aprovada](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50716125553) |

A validação local do B07 está concluída. A suíte foi executada com a estrutura do banco de testes previamente preparada. A validação visual do layout móvel foi confirmada pelo responsável pelo produto, e os roteiros manuais detalhados continuam disponíveis para a equipe avaliadora reproduzir os cenários.

### Validação da entrega (B08)

Em 21/12/2026, o responsável pelo produto confirmou que a instalação a partir de um clone limpo do projeto, com o Compose executado em uma instância de validação e volumes separados, foi bem-sucedida.

O commit publicado `c22f601` passou em todas as etapas da [execução CI #11](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50727623055). O log do job registra 275 testes aprovados e 2.869 asserções em 21,03 segundos. Essa execução instalou as dependências dos lockfiles, preparou a base PostgreSQL descartável, compilou os assets e executou ESLint, Prettier, TypeScript, Pint e Pest. O resultado consolida a validação local e a verificação da branch publicada.
