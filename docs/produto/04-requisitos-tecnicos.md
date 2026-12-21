# Requisitos técnicos e de qualidade

Este documento estabelece condições de entrega e restrições técnicas a partir das seções 3, 5, 6 e 7 do [README oficial](../../README.md). As tecnologias escolhidas, versões e arquitetura implementada estão registradas na [documentação técnica](08-stack-tecnologica.md).

## 1. Tecnologias permitidas

| Componente | Requisito |
| --- | --- |
| Linguagem | PHP 8.3 ou superior. |
| Framework | Laravel 12. |
| Banco de dados | PostgreSQL ou MySQL. |
| Interface | Blade, Livewire, Vue.js ou React. |
| Fila | Laravel Queues, com Database ou Redis. |
| Testes | PHPUnit ou Pest. |
| Versionamento | Git e GitHub. |

É permitido utilizar starter kit de autenticação. A escolha da arquitetura, das bibliotecas e das versões complementares deve considerar o tempo disponível e ser justificada na documentação final.

## 2. Backend e persistência

| ID | Critério técnico |
| --- | --- |
| RT01 | Organizar a aplicação com responsabilidades claras entre controllers, regras de negócio e persistência. |
| RT02 | Utilizar Eloquent ORM, migrations reproduzíveis e seeders com dados fictícios. |
| RT03 | Validar os dados no servidor e aplicar autorização em todas as operações protegidas, inclusive acompanhamento e reprocessamento. |
| RT04 | Empregar transações nas operações que precisam compartilhar uma unidade de consistência, especialmente confirmação e publicação dos resultados. |
| RT05 | Implementar Jobs com Laravel Queues e uma fila efetivamente assíncrona. A configuração `sync` é inadequada para o fluxo de processamento exigido. |
| RT06 | Tratar exceções, registrar erros técnicos em logs e manter histórico persistido de tentativas. |
| RT07 | Modelar integridade referencial, tipos e restrições adequados, incluindo a persistência de dados parciais de rascunhos. |
| RT08 | Criar índices compatíveis com consultas por titular, situação e período, relacionamentos e paginação. |
| RT09 | Armazenar e calcular valores monetários com precisão. Definir limites técnicos coerentes entre validação e capacidade de armazenamento. |
| RT10 | Proteger o envio e o processamento contra repetições, concorrência e interrupções. |

## 3. Confiabilidade do processamento

### Confirmação e publicação na fila (RF03)

- A confirmação deve validar a solicitação completa e verificar a titularidade e a situação de Rascunho dentro de uma operação protegida contra alterações concorrentes.
- A solicitação, suas despesas e o registro de envio devem permanecer consistentes com o Job disponibilizado à fila. O worker precisa acessar a versão definitivamente persistida dos dados.
- A aplicação deve lidar com falhas entre a persistência e a publicação na fila. Uma confirmação considerada aceita precisa ter um Job disponível ou um mecanismo de recuperação de sua publicação. Uma confirmação que não puder ser aceita deve preservar um caminho seguro para o usuário tentar novamente.
- Com o worker parado e a fila disponível, o envio é aceito normalmente. A aplicação continua utilizável e o Job permanece pendente para consumo posterior.

### Execução e publicação do resultado (RF04, RF05, RF07)

- Cada tentativa real registra seu início e a associação com a solicitação e o ciclo de processamento. As tentativas finalizadas registram o desfecho, inclusive erros técnicos.
- O Job usa os dados persistidos no momento do envio. Resultados, motivos, totais, quantidades, situação Processada e data de conclusão são publicados atomicamente.
- O mecanismo de exclusão ou controle de concorrência deve impedir que duas execuções concorram pela publicação do mesmo resultado. Uma tentativa antiga não pode sobrescrever o resultado de uma tentativa ou ciclo posterior.
- O consumo repetido da mesma mensagem após uma conclusão bem-sucedida mantém o resultado já publicado.
- Uma interrupção abrupta deve deixar os dados recuperáveis, com histórico suficiente para identificar a tentativa interrompida e permitir retomada pela fila ou transição para Falha ao esgotar as tentativas.

### Tentativas e reprocessamento (RF07)

- Configurar limite de tentativas, espera entre tentativas e timeout do Job, compatíveis com as configurações da fila e do worker. Os valores iniciais propostos estão em DP08.
- A situação Falha é reservada a erros técnicos após o esgotamento do limite. Reprovações de despesas geram resultado de negócio com a situação Processada.
- O reprocessamento manual exige autorização e verificação atômica da situação Falha. Deve iniciar novo ciclo de tentativas, preservar o histórico e controlar pedidos simultâneos de reprocessamento.
- Registrar eventos técnicos com identificador da solicitação, identificação da tentativa, horário e informação de erro suficiente para investigação.

## 4. Segurança e privacidade

- Exigir autenticação para as funcionalidades do produto e verificar a titularidade no servidor em todas as consultas e mutações.
- Utilizar os mecanismos de segurança do Laravel para credenciais, sessões e proteção de requisições contra CSRF quando aplicável.
- Restringir os campos modificáveis pelo cliente. Titularidade, situação, resultados, totais calculados e dados de tentativa são controlados pelo servidor.
- Validar identificadores de despesas e solicitações e garantir que seus relacionamentos correspondem ao registro autorizado.
- Exibir dados fornecidos pelo usuário de maneira segura, evitando a execução de conteúdo inserido em campos de texto.
- Exibir mensagens de erro compreensíveis ao usuário e manter detalhes técnicos nos logs; evitar registrar senhas, tokens e dados pessoais desnecessários.
- Utilizar somente dados fictícios em exemplos e seeders. Excluir do Git arquivos `.env`, credenciais reais, chaves privadas e dados pessoais reais. Fornecer `.env.example` sem segredos.

## 5. Frontend e experiência

O frontend deve atender às condições de [experiência do usuário](03-experiencia-usuario.md), incluindo interface responsiva, navegação entre etapas, gerenciamento dinâmico das despesas, atualização automática do total, mensagens de validação, confirmação e erro, carregamento e acompanhamento automático do processamento.

O total visual auxilia o preenchimento. O cálculo, a validação, a autorização e as transições de situação válidos para a persistência são responsabilidade do backend.

## 6. Testabilidade e documentação

Todos os cenários mínimos do enunciado devem estar cobertos por testes automatizados. A [estratégia de testes](06-testes-homologacao.md) lista verificações de fronteira, integração, falha técnica e concorrência.

O arquivo [INSTALL.md](../../INSTALL.md) reúne os pré-requisitos, versões utilizadas, instalação de dependências, inicialização do banco de dados, execução do backend e do frontend, configuração da fila e comandos de testes. Também inclui o procedimento reproduzível de falha técnica e as credenciais fictícias de demonstração.

Documentar, na entrega, as principais decisões de arquitetura e respectivas justificativas, as limitações conhecidas e os requisitos eventualmente não concluídos. A instalação e a execução devem ser verificadas a partir das instruções fornecidas.
