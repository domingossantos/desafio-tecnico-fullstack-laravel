# Experiência do usuário

## 1. Estrutura de navegação

| Tela | Acesso | Finalidade |
| --- | --- | --- |
| Cadastro | Visitante | Criar conta de acesso. |
| Login | Visitante | Autenticar-se. |
| Minhas solicitações | Usuário autenticado | Listar, filtrar, iniciar, retomar e consultar solicitações. |
| Wizard | Titular de rascunho | Preencher identificação e despesas, revisar e confirmar. |
| Detalhes da solicitação | Titular | Acompanhar a situação, consultar resultados e reprocessar uma falha. |

A rota inicial (`/`) direciona o visitante diretamente para a tela de login. Após o login, o usuário é direcionado a Minhas solicitações. A navegação autenticada oferece acesso à listagem, à criação de solicitação e à saída da conta. A mesma listagem serve como ponto de entrada para rascunhos e solicitações enviadas.

As telas de login e cadastro disponibilizam um seletor de aparência no canto superior direito, com temas claro, escuro e do sistema. A preferência do visitante é preservada no navegador ao navegar entre as páginas. Nas configurações da conta, as alterações de aparência são salvas automaticamente no banco de dados. Ao entrar na conta, o sistema aplica o tema salvo pelo usuário. Ao sair, restaura a preferência do visitante. Alterar o tema na tela de login ou cadastro preserva a configuração da conta. Novos usuários utilizam inicialmente o tema do sistema.

## 2. Minhas solicitações

A tela deve apresentar a ação Nova solicitação e permitir filtrar os registros por protocolo completo, nome do solicitante, situação e período de criação. Cada solicitação exibe protocolo, nome do solicitante informado no reembolso, data de criação, valor solicitado, valor aprovado, situação, data de conclusão quando disponível e ação Ver detalhes.

Conforme a proposta DP04, os registros são ordenados do mais recente ao mais antigo, com critério estável de desempate. As datas inicial e final são inclusivas, podem ser informadas independentemente e a data final deve ser igual ou posterior à inicial quando ambas estiverem preenchidas. A paginação mantém os filtros selecionados.

- Um rascunho pode ser retomado por uma ação Continuar preenchimento, disponível na listagem ou em seus detalhes.
- Aguardando processamento e Processando oferecem acesso aos detalhes dos dados enviados e indicam claramente a situação atual.
- Processada apresenta o acesso ao resultado completo.
- Falha apresenta indicação de erro técnico e permite reprocessar tanto pela listagem quanto pelos detalhes.
- O estado vazio orienta o usuário a criar uma solicitação quando ainda não tem registros, ou a rever os filtros quando nenhuma solicitação corresponde à busca.

A interface Minhas solicitações (`dashboard.tsx`) utiliza o tipo `SolicitacaoResumo`, apresenta as cinco situações, formata valores em reais e permite retomar rascunhos. Com o incremento do B06, a consulta ao servidor recebe os filtros de protocolo, nome do solicitante, situação, data inicial e data final pela URL da página, valida os valores no `ListarSolicitacoesRequest` e consulta exclusivamente os registros do usuário autenticado. O repository aplica a ordenação por data de criação e ID decrescentes e pagina 15 registros por vez. A busca por protocolo utiliza a identificação ULID completa, aceitando maiúsculas ou minúsculas. A pesquisa por nome utiliza uma correspondência parcial sem distinção de maiúsculas e minúsculas sobre o nome originalmente informado no reembolso, também exibido na coluna Nome do solicitante. Os filtros podem ser combinados e permanecem na URL. A sessão do usuário conserva os filtros aplicados e a página da listagem ao navegar pelos detalhes, configurações, rascunhos ou reprocessamento. Se uma alteração reduzir o número de páginas, a consulta retorna à última página disponível. A ação Limpar e o início de uma nova solicitação reiniciam a consulta. Os rascunhos sem nome apresentam um travessão. Os valores solicitado e aprovado são exibidos em colunas separadas, em reais. O valor aprovado apresenta um travessão enquanto estiver pendente; quando nenhuma despesa é aprovada, o valor exibido é R$ 0,00.

Os campos de período utilizam o componente reutilizável `SeletorData`, composto pelo Calendar e Popover do shadcn/ui. O calendário apresenta datas em português, exibe o valor no formato `dd/MM/yyyy` e mantém a data civil no formato `YYYY-MM-DD` para o filtro. A seleção permite limites inclusivos e limpeza individual da data. [Documentação do Date Picker](https://ui.shadcn.com/docs/components/radix/date-picker).

## 3. Wizard

### 3.1 Identificação

O indicador de etapas apresenta Identificação, Despesas e Revisão. As etapas anteriores disponíveis são clicáveis, bem como a etapa seguinte quando os campos obrigatórios da etapa atual estiverem preenchidos. A navegação reutiliza as operações de retorno e avanço, preservando o preenchimento e respeitando a validação do servidor antes de avançar. A etapa atual é destacada e etapas indisponíveis não oferecem interação. Ao retomar um rascunho na Identificação, o indicador permite acessar diretamente a Revisão quando todas as despesas já persistidas estiverem completas e houver pelo menos uma delas. O avanço direto salva e valida a identificação, verifica novamente as despesas e recalcula o total no servidor antes de persistir a etapa Revisão. Na primeira etapa, o formulário contém os cinco campos obrigatórios definidos em [regras de negócio](02-regras-dados.md#identificação-etapa-1).

As ações são Avançar e Salvar rascunho e sair. Avançar realiza a validação da identificação e persiste o progresso. Salvar rascunho e sair permite guardar dados estruturalmente válidos ainda incompletos e retornar à listagem.

O segundo incremento do B03 habilita a ação Nova solicitação, com acesso autenticado pela rota nomeada `solicitacoes.nova` (`/solicitacoes/nova`). A interface reutiliza o layout autenticado, apresenta o indicador das três etapas e disponibiliza os cinco campos editáveis. Nome e e-mail recebem inicialmente os dados da conta. Nome e e-mail são preservados conforme os valores gravados ao retomar um rascunho. O CPF recebe máscara durante a digitação e o formulário transmite apenas os 11 dígitos. O retorno à listagem está disponível.

O backend integra a primeira etapa pela rota POST `/solicitacoes/{protocolo}/identificacao`. O protocolo ULID é gerado ao abrir a tela e a solicitação é criada somente no primeiro salvamento válido. A mesma rota permite atualizar o rascunho existente. O FormRequest valida os campos conforme a ação, incluindo os dígitos verificadores do CPF. A policy protege a edição pela titularidade e situação; uma transação e o bloqueio da linha mantêm a gravação coerente. A mesma referência de protocolo evita criar novos registros ao repetir o salvamento.

Avançar grava os dados e a etapa Despesas; a tela seguinte permite voltar à identificação ou sair para a listagem. Salvar rascunho e sair grava a etapa Identificação e retorna à listagem. As ações Voltar e Minhas solicitações na identificação também salvam as alterações antes de sair. Quando o formulário está intacto, retornam diretamente à listagem. A ação Continuar retoma a etapa persistida. A interface de edição dos itens está disponível na segunda etapa.

### 3.2 Despesas

O usuário deve conseguir administrar várias despesas na mesma etapa. Cada despesa apresenta seus campos obrigatórios, observações e ação para remoção. A interface oferece Adicionar despesa, Voltar, Avançar e Salvar rascunho e sair.

O campo Categoria apresenta todas as opções do catálogo compartilhado, incluindo as categorias iniciais do Seeder e as cadastradas pelos usuários. A ação Gestão de Categorias abre um painel lateral à direita para criar, editar e excluir categorias durante o preenchimento. Após a criação, a nova opção fica disponível para todos os usuários e selecionada na despesa em edição, preservando os demais campos do wizard. As categorias vinculadas a qualquer despesa persistida apresentam a indicação Em uso e possuem edição e exclusão bloqueadas. A exclusão de uma categoria disponível exige confirmação. Se o nome já existir, a interface informa a duplicidade e permite selecionar a categoria existente.

O total em reais é atualizado imediatamente enquanto os valores são editados. Para o cálculo visual de um rascunho, campos de valor ainda vazios contribuem com zero e valores inválidos devem ter erro indicado antes de serem persistidos. Ao avançar, o servidor valida os itens e calcula o total a partir dos valores aceitos.

Os dados de despesas adicionadas, editadas e removidas devem permanecer coerentes ao retornar à etapa e após retomar o rascunho salvo.

O incremento de frontend da etapa Despesas disponibiliza cartões editáveis com os seis campos previstos e ações para adicionar e remover itens. A data utiliza o componente `SeletorData`, admitindo datas futuras. O número do comprovante é tratado como texto, preservando zeros à esquerda. O valor aceita a representação decimal brasileira, é formatado ao sair do campo e convertido em centavos inteiros para atualizar o total. Valores vazios ou inválidos contribuem com zero. A interface indica os valores inválidos e o limite total suportado pela persistência.

O seletor consulta o catálogo real de `categorias_despesa`. O painel Gestão de Categorias realiza a criação, edição e exclusão por requisições Inertia, com atualização do catálogo retornado pelo servidor e preservação do preenchimento da etapa. Nomes existentes são reconhecidos sem distinção de caixa ou espaços nas extremidades. A operação de edição ou exclusão consulta todos os vínculos de despesas no servidor com bloqueio da categoria durante a transação. Caso uma categoria excluída esteja selecionada em um item ainda não persistido, a seleção é limpa e seus demais campos são preservados. A segunda etapa persiste os itens no PostgreSQL pela rota POST `/solicitacoes/{protocolo}/despesas`. O formulário envia os valores em centavos inteiros e o FormRequest verifica a estrutura de cada item. O service valida os identificadores das despesas e a existência das categorias, recalcula o total solicitado e atualiza a etapa na mesma transação. O repository sincroniza a lista recebida, preservando os identificadores dos itens existentes, excluindo os itens removidos e inserindo os novos. O bloqueio da solicitação impede alterações simultâneas incoerentes e a consulta das categorias é protegida contra exclusões concorrentes.

Salvar rascunho e sair e Voltar aceitam campos vazios e preservam os dados preenchidos estruturalmente válidos. Voltar registra a etapa Identificação. Salvar rascunho e sair registra a etapa Despesas. Avançar exige pelo menos uma despesa e todos os campos obrigatórios válidos, registra a etapa Revisão e abre a tela correspondente. A retomada carrega os itens e valores persistidos. A interface exibe as mensagens de validação sem perder o preenchimento.

### 3.3 Revisão e confirmação

A tela de revisão apresenta em modo de leitura os cinco campos de identificação, com CPF formatado, e todos os itens persistidos, com descrição, nome da categoria, data, valor, número do comprovante e observações quando preenchidas. O valor total é recebido da solicitação persistida pelo backend. As ações de edição direcionam às respectivas etapas, e Salvar rascunho e sair retorna à listagem. O botão Confirmar solicitação abre um diálogo com o valor total e a opção de cancelar ou confirmar o envio. A rota POST `/solicitacoes/{protocolo}/confirmar` realiza a confirmação e registra o Job de processamento na mesma transação.

Exibir os dados de identificação, a descrição completa de cada despesa e o valor total calculado pelo servidor. Oferecer ações para corrigir a identificação, corrigir as despesas, salvar o rascunho e confirmar o envio.

A confirmação informa que os dados ficarão bloqueados para alterações e serão encaminhados à análise. Enquanto a confirmação estiver sendo executada, a ação de envio indica carregamento e fica temporariamente desabilitada. A proteção contra duplicidade também é obrigatória no servidor.

Após a aceitação do envio, a interface apresenta uma mensagem de sucesso na listagem, com a solicitação na situação Aguardando processamento. Após a conclusão da análise, a ação Ver detalhes permite consultar o resultado. Em caso de erro de validação, o diálogo apresenta o motivo e permite retornar às etapas para corrigir os dados. Quando a confirmação ainda não foi aceita, os dados persistidos ficam disponíveis para nova tentativa.

### 3.4 Persistência e recuperação

A proposta DP01 prevê gravação do rascunho ao avançar, ao salvar explicitamente e ao retornar entre etapas quando houver alterações estruturalmente válidas. Se houver dados inválidos cuja persistência seja impossível, o usuário deve receber uma mensagem e poder corrigi-los antes de sair ou avançar. Os campos obrigatórios podem permanecer incompletos no salvamento de rascunho. A retomada abre a última etapa gravada, respeitando os pré-requisitos para acessar a revisão.

## 4. Detalhes e acompanhamento do processamento

A tela apresenta os dados da solicitação, despesas, situação e total solicitado. Antes da conclusão da análise, uma mensagem informa a espera na fila, o processamento em andamento ou a falha técnica. Os totais aprovados e reprovados, os resultados individuais e os motivos de reprovação ficam disponíveis após a publicação da análise.

Quando o processamento for concluído, apresentar os seguintes elementos.

- Valor total solicitado, valor total aprovado e valor total reprovado.
- Quantidades de despesas aprovadas e reprovadas.
- Resultado de cada despesa com seus motivos de reprovação, quando existirem.
- Data de conclusão.

Na situação Falha, a listagem disponibiliza a ação Reprocessar, que abre um diálogo com o protocolo e a informação de que será iniciado um novo ciclo com até três tentativas. Ao confirmar o reprocessamento, a listagem apresenta a aceitação do novo envio e a situação atualizada. Caso o ciclo ou a situação tenham mudado, a interface apresenta a mensagem de validação do servidor. Os detalhes internos das exceções ficam disponíveis no registro técnico apropriado. A mesma ação está disponível na tela de detalhes de uma solicitação em Falha. Ao reprocessar pelos detalhes, o usuário permanece na solicitação com a situação atualizada e o novo ciclo. A listagem conserva os filtros ao retornar.

O reprocessamento em lote utiliza os checkboxes das solicitações em Falha da página atual. As demais situações possuem seleção desabilitada. O checkbox do cabeçalho seleciona todas as solicitações elegíveis da página. O botão Reprocessar selecionadas exibe a quantidade e abre um diálogo de confirmação. A requisição inclui os protocolos e os respectivos ciclos esperados. O servidor verifica a titularidade, a situação e o ciclo de cada item em uma transação, enfileirando um Job por solicitação. Uma solicitação inelegível ou uma falha de publicação impede a confirmação do lote inteiro. A seleção é limpa ao consultar outra página, aplicar filtros ou concluir o reprocessamento, e o acompanhamento periódico reconsidera a elegibilidade conforme os dados atualizados.

A rota `GET /solicitacoes/{solicitacao}/detalhes` disponibiliza a tela de uma solicitação enviada, nas situações Aguardando processamento, Processando, Processada ou Falha, identificada pelo protocolo ULID. O service autoriza a operação por meio da policy e os repositories recuperam os dados persistidos, incluindo os motivos de cada despesa, sem reexecutar as regras de análise. A consulta por usuários diferentes do titular retorna 404. Os rascunhos permanecem acessíveis pelo wizard. A consulta aos dados de uma solicitação pendente recupera as despesas enviadas sem expor resultados antes da publicação definitiva.

O acompanhamento automático (DP05) utiliza o `usePoll` do Inertia, com intervalo de cinco segundos e recargas parciais dos dados da listagem ou dos detalhes. A listagem acompanha as solicitações em andamento do titular, inclusive aquelas que podem passar a atender aos filtros atuais. Nos detalhes, a consulta ocorre enquanto a solicitação estiver aguardando processamento ou processando. Quando houver transição para Processada ou Falha, a interface apresenta automaticamente os dados e ações correspondentes. As consultas são sequenciais, preservam os filtros e a paginação e são pausadas durante ações manuais. A indisponibilidade temporária é comunicada e as consultas continuam até a recuperação da conexão. O Inertia reduz a frequência das consultas quando a aba está em segundo plano.

## 5. Diretrizes de qualidade da interface

- Interface responsiva em telas móveis e desktop, com formulários e informações legíveis.
- Campos identificados por rótulos claros, erros associados ao campo correspondente e navegação acessível por teclado.
- Situações de processamento e resultados de despesas expressos por texto, com cores usadas como auxílio visual.
- Valores monetários formatados em reais, datas legíveis e estados de carregamento para operações assíncronas.
- Mensagens de validação, confirmação e erro em português, com indicação de como continuar o fluxo.
- Em falha temporária do acompanhamento automático, preservar os últimos dados disponíveis e comunicar a indisponibilidade até a atualização ser recuperada.
