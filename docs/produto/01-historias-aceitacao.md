# Histórias de usuário e critérios de aceitação

As histórias abaixo decompõem os requisitos do [README oficial](../../README.md#4-requisitos-funcionais). Todas pertencem ao MVP. Os detalhes complementares seguem as propostas identificadas em [decisões de produto](07-decisoes.md).

## US01 — Criar conta e acessar o sistema (RF01)

**Como** visitante, **quero** criar uma conta, autenticar-me e sair do sistema, **para** acessar minhas solicitações com segurança.

- CA01.1 — Um visitante consegue se cadastrar com dados válidos e credenciais próprias.
- CA01.2 — Um usuário cadastrado consegue entrar com credenciais válidas. Credenciais inválidas geram mensagem de erro e mantêm o acesso restrito.
- CA01.3 — Ao sair da aplicação, o usuário encerra sua sessão e precisa se autenticar novamente para acessar funcionalidades protegidas.
- CA01.4 — Páginas e operações do produto exigem autenticação, incluindo requisições diretas de leitura e escrita.

## US02 — Acessar exclusivamente as próprias solicitações (RF01)

**Como** solicitante, **quero** que apenas minhas solicitações estejam acessíveis na minha conta, **para** proteger meus dados e despesas.

- CA02.1 — A listagem retorna somente solicitações cujo titular é o usuário autenticado, independentemente dos filtros utilizados.
- CA02.2 — A tentativa de consultar, editar, enviar, acompanhar ou reprocessar uma solicitação de outro usuário é rejeitada no servidor e não revela seus dados.
- CA02.3 — Despesas e tentativas de processamento obedecem à autorização da solicitação à qual pertencem.
- CA02.4 — A titularidade é definida a partir da sessão autenticada. Alterar identificadores no formulário ou na requisição não transfere a propriedade de um registro.

## US03 — Preencher a identificação (RF02)

**Como** solicitante, **quero** registrar a identificação e a justificativa da solicitação, **para** contextualizar as despesas.

- CA03.1 — A primeira etapa apresenta nome do solicitante, CPF, e-mail, departamento e justificativa.
- CA03.2 — Todos esses campos são obrigatórios para avançar. Os dados são validados no servidor conforme as [regras de validação](02-regras-dados.md#1-validação-do-preenchimento).
- CA03.3 — Dados inválidos mantêm o usuário na etapa atual, com mensagens associadas aos campos e preservação do preenchimento.
- CA03.4 — Ao retornar à etapa de identificação, o usuário encontra os dados previamente informados.

## US04 — Gerenciar despesas (RF02)

**Como** solicitante, **quero** adicionar, editar e remover despesas, **para** registrar todo o valor a ser analisado.

- CA04.1 — Cada despesa possui categoria, descrição, data, valor, número do comprovante e observações opcionais.
- CA04.2 — O usuário pode incluir múltiplas despesas e corrigir ou excluir cada item durante o estado de rascunho.
- CA04.3 — O total exibido é recalculado automaticamente quando uma despesa é adicionada, alterada ou removida.
- CA04.4 — Valores nulos, iguais a zero, negativos ou com mais de duas casas decimais, bem como outros campos obrigatórios ausentes ou estruturalmente inválidos, impedem o avanço.
- CA04.5 — A etapa de despesas exige pelo menos um item completo para avançar à revisão.
- CA04.6 — Despesas acima de R$ 500,00, com data futura ou com comprovante repetido são aceitas no preenchimento quando estruturalmente válidas. O resultado de aprovação ou reprovação é determinado no processamento.
- CA04.7 — O usuário autenticado pode selecionar qualquer categoria do catálogo compartilhado ou cadastrar uma nova durante o preenchimento. A categoria recém-criada fica disponível para todos os usuários. Nomes já cadastrados são rejeitados, inclusive quando diferem apenas no uso de maiúsculas, minúsculas ou espaços nas extremidades.
- CA04.8 — A gestão de categorias permite criar, editar e excluir categorias do catálogo compartilhado. A edição e a exclusão ficam bloqueadas quando qualquer despesa persistida utiliza a categoria, independentemente do usuário ou da situação da solicitação.

## US05 — Salvar e retomar um rascunho (RF02)

**Como** solicitante, **quero** salvar uma solicitação incompleta e retomá-la posteriormente, **para** preencher as informações de acordo com minha disponibilidade.

- CA05.1 — O usuário pode salvar dados parciais, mesmo quando ainda faltam campos obrigatórios ou despesas, e a solicitação permanece em Rascunho.
- CA05.2 — O sistema persiste a identificação, as despesas e a etapa de edição no banco de dados conforme a proposta DP01.
- CA05.3 — Ao retornar de outra etapa, os dados editados continuam disponíveis, incluindo as despesas adicionadas, alteradas ou removidas.
- CA05.4 — Após logout e novo login, o usuário encontra o rascunho na listagem e pode retomar o preenchimento.
- CA05.5 — Salvar ou retomar um rascunho não inicia o processamento.

## US06 — Revisar e confirmar o envio (RF02, RF03, RF05)

**Como** solicitante, **quero** conferir os dados e confirmar a solicitação, **para** enviar uma versão completa e correta para análise.

- CA06.1 — A revisão apresenta todos os campos da identificação, todas as despesas e o valor total solicitado.
- CA06.2 — O usuário pode retornar às etapas anteriores e corrigir dados antes da confirmação; a revisão reflete essas alterações.
- CA06.3 — Ao confirmar, o servidor valida novamente a solicitação inteira, incluindo a existência de pelo menos uma despesa, mesmo em caso de acesso direto à ação de envio.
- CA06.4 — Uma confirmação bem-sucedida persiste todos os dados, atualiza a situação para Aguardando processamento e encaminha o Job à fila real.
- CA06.5 — Confirmações repetidas ou concorrentes da mesma solicitação produzem um único envio lógico e não duplicam solicitações, despesas ou resultados.
- CA06.6 — A identificação e as despesas tornam-se imutáveis após o envio, inclusive quando o processamento termina em Falha. Requisições concorrentes de edição e envio preservam a versão efetivamente confirmada.

## US07 — Processar em segundo plano (RF03, RF05)

**Como** solicitante, **quero** continuar usando a aplicação após confirmar uma solicitação, **para** evitar esperar pela conclusão da análise.

- CA07.1 — A requisição de confirmação retorna assim que o envio é aceito; a análise ocorre em um worker independente.
- CA07.2 — Com o worker parado, o envio permanece persistido e a solicitação fica Aguardando processamento, podendo ser consultada e acompanhada.
- CA07.3 — Após o início do worker, o Job pendente é consumido e a situação muda para Processando durante a análise.
- CA07.4 — Ao concluir a análise com sucesso técnico, os resultados persistidos ficam disponíveis e a situação muda para Processada, qualquer que seja a proporção de despesas aprovadas.

## US08 — Analisar despesas e consolidar o resultado (RF04, RF05)

**Como** solicitante, **quero** conhecer o resultado individual das minhas despesas e os valores consolidados, **para** entender quais valores foram aprovados e por quê.

- CA08.1 — Uma despesa com valor superior a R$ 500,00 é reprovada. O valor exato de R$ 500,00 é aceito por essa regra.
- CA08.2 — Uma despesa com data posterior ao dia do processamento é reprovada. A data do próprio dia é aceita por essa regra.
- CA08.3 — Se um número de comprovante aparece mais de uma vez na mesma solicitação, todas as despesas desse grupo são reprovadas por duplicidade. Comprovantes de outras solicitações não participam dessa análise.
- CA08.4 — Quando mais de uma regra de reprovação se aplica a uma despesa, todos os motivos são registrados.
- CA08.5 — Despesas que não infringem nenhuma das três regras são aprovadas.
- CA08.6 — São persistidos o resultado de cada despesa, os motivos de reprovação, os totais solicitado, aprovado e reprovado e as quantidades de despesas aprovadas e reprovadas.
- CA08.7 — A consolidação atende às igualdades monetárias e de quantidade definidas em [regras de negócio](02-regras-dados.md#3-consolidação-do-resultado), inclusive para solicitações integralmente aprovadas ou reprovadas.

## US09 — Listar e filtrar solicitações (RF06)

**Como** solicitante, **quero** listar e filtrar minhas solicitações, **para** localizar uma solicitação e acompanhar seu histórico.

- CA09.1 — Cada linha apresenta protocolo, data de criação, valor total, situação atual, data de conclusão quando disponível e ação de detalhes.
- CA09.2 — O usuário consegue filtrar por período e por qualquer uma das cinco situações. Os filtros podem ser combinados.
- CA09.3 — A listagem é paginada, preservando os filtros ao mudar de página segundo a proposta DP04.
- CA09.4 — A consulta sem resultados exibe um estado vazio compreensível. Os parâmetros inválidos são tratados e comunicados ao usuário.
- CA09.5 — Para um rascunho, o usuário consegue acessar a edição; para uma solicitação enviada, consegue consultar seus detalhes.

## US10 — Consultar detalhes e acompanhar a análise (RF06)

**Como** solicitante, **quero** acompanhar o processamento e consultar o resultado final, **para** entender a situação atual sem atualizar manualmente a página.

- CA10.1 — Os detalhes apresentam protocolo, situação, identificação, despesas, valor solicitado e, quando disponível, data de conclusão.
- CA10.2 — Enquanto a situação for Aguardando processamento ou Processando, listagem e detalhes atualizam automaticamente as informações de situação conforme a proposta DP05.
- CA10.3 — Após a conclusão, os detalhes apresentam totais, quantidades, resultado individual e motivos de cada reprovação.
- CA10.4 — Uma falha técnica definitiva é indicada de forma compreensível e a ação de reprocessar fica disponível para o titular.
- CA10.5 — A indisponibilidade temporária da consulta de situação é comunicada e a interface pode recuperar a atualização automática quando o serviço retornar.

## US11 — Recuperar falhas técnicas (RF05, RF07)

**Como** solicitante, **quero** que o sistema recupere falhas técnicas e permita nova tentativa de processamento, **para** obter o resultado da solicitação enviada.

- CA11.1 — Cada tentativa real de processamento possui registro persistido. Erros técnicos são registrados em logs correlacionáveis à solicitação.
- CA11.2 — Falhas recuperáveis acionam tentativas automáticas até o limite configurado. A situação Falha é registrada após esgotar as tentativas previstas.
- CA11.3 — Uma tentativa interrompida ou malsucedida não deixa resultados parcialmente publicados nem totais inconsistentes.
- CA11.4 — A reexecução ou execução concorrente de um Job mantém um único resultado coerente para cada despesa e para a solicitação.
- CA11.5 — O titular pode solicitar reprocessamento manual apenas quando a situação for Falha. O novo ciclo retorna à fila e preserva o histórico das tentativas anteriores.
- CA11.6 — O reprocessamento repete a análise dos mesmos dados enviados, respeita o limite de novas tentativas e não duplica despesas, resultados ou ciclos perante confirmações repetidas.
