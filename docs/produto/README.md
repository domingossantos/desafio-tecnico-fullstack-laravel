# Especificação de produto — Sistema de Reembolsos

## 1. Objetivo

Permitir que um usuário registre despesas, envie uma solicitação de reembolso para análise em segundo plano e acompanhe o resultado de cada despesa até a conclusão. A aplicação deve preservar os dados informados durante o preenchimento e manter o resultado disponível para consulta.

Esta especificação detalha o [enunciado oficial do desafio](../../README.md) e registra as decisões, a arquitetura e a validação da solução implementada. Para instalar e executar o projeto, consulte o [INSTALL.md](../../INSTALL.md). As decisões complementares estão registradas em [decisões de produto](07-decisoes.md), e a implementação técnica está detalhada em [arquitetura e stack tecnológica](08-stack-tecnologica.md). Em caso de divergência, prevalece o enunciado oficial.

## 2. Usuário e necessidades

| Perfil | Necessidade |
| --- | --- |
| Solicitante autenticado | Cadastrar, retomar, enviar e consultar suas solicitações de reembolso. |
| Visitante | Criar conta ou autenticar-se para acessar o sistema. |
| Equipe avaliadora | Instalar a solução a partir do repositório, reproduzir os fluxos e verificar o cumprimento dos requisitos. |

A análise é automatizada pelo sistema. Os dados de identificação fazem parte da solicitação, enquanto a conta autenticada determina a titularidade e a autorização de acesso.

## 3. Escopo da entrega obrigatória (MVP)

| Requisito oficial | Resultado esperado |
| --- | --- |
| RF01 | Cadastro, login, logout e isolamento das solicitações por usuário. |
| RF02 | Wizard com identificação, despesas dinâmicas, revisão, rascunhos persistentes e confirmação protegida. |
| RF03 | Envio a uma fila real e análise em worker independente da requisição HTTP. |
| RF04 | Avaliação individual, persistência dos motivos e consolidação precisa dos valores e quantidades. |
| RF05 | Ciclo de vida da solicitação com cinco situações definidas. |
| RF06 | Listagem paginada, filtros, detalhes e acompanhamento automático de situação. |
| RF07 | Histórico de tentativas, recuperação de falhas, reprocessamento e proteção contra duplicidade. |

O MVP também inclui os requisitos técnicos, testes e entregáveis do enunciado. Os diferenciais têm prioridade posterior à conclusão das funcionalidades obrigatórias.

## 4. Limites do produto

Upload de comprovantes e integrações externas são dispensados pelo enunciado. O escopo implementado contempla o ciclo de solicitação e análise de despesas. Fluxos de aprovação humana, pagamentos, estornos, administração de usuários, notificações externas e relatórios financeiros adicionais ficam fora do MVP.

## 5. Jornada principal

1. O usuário cria uma conta ou faz login.
2. Inicia uma solicitação ou retoma um rascunho existente.
3. Informa a identificação e adiciona as despesas, podendo corrigir os dados e acompanhar o valor total.
4. Revisa todos os dados, confirma o envio e recebe a indicação de que a solicitação está aguardando processamento.
5. Continua navegando enquanto o worker executa a análise.
6. Consulta o resultado consolidado e a situação de cada despesa, incluindo os motivos de reprovação.
7. Se houver falha técnica definitiva, pode solicitar o reprocessamento.

## 6. Critérios de sucesso

- Um rascunho pode ser recuperado após o encerramento da sessão.
- Uma solicitação válida pode ser enviada mesmo com o worker parado e será analisada quando ele voltar a executar.
- Uma solicitação processada apresenta resultados corretos e persistidos, inclusive quando todas as despesas são reprovadas.
- Os dados de um usuário são inacessíveis a outro usuário, inclusive por requisições diretas.
- Repetições e concorrência preservam a consistência dos dados e dos resultados.
- O estado apresentado na interface é atualizado automaticamente durante o processamento.
- A equipe avaliadora consegue instalar, executar, testar e demonstrar a aplicação seguindo a documentação do repositório.

## 7. Documentação de trabalho

| Documento | Conteúdo |
| --- | --- |
| [01 — Histórias e critérios de aceitação](01-historias-aceitacao.md) | Histórias de usuário, requisitos funcionais detalhados e condições de aceite. |
| [02 — Regras de negócio e dados](02-regras-dados.md) | Validações, análise das despesas, estados, valores monetários e modelo lógico. |
| [03 — Experiência do usuário](03-experiencia-usuario.md) | Telas, navegação, comportamento do wizard e acompanhamento. |
| [04 — Requisitos técnicos e qualidade](04-requisitos-tecnicos.md) | Restrições tecnológicas, segurança, processamento, recuperação e persistência. |
| [05 — Backlog e plano de entrega](05-backlog-entrega.md) | Sequência de desenvolvimento, dependências, prioridade e definição de pronto. |
| [06 — Estratégia de testes e homologação](06-testes-homologacao.md) | Cenários verificáveis, rastreabilidade e roteiro de demonstração. |
| [07 — Decisões de produto](07-decisoes.md) | Decisões de produto e requisitos complementares implementados. |
| [08 — Arquitetura e stack tecnológica](08-stack-tecnologica.md) | Tecnologias, versões, responsabilidades das camadas, processamento, concorrência, justificativas, testes e limitações. |
| [09 — Modelagem e persistência](09-modelagem-persistencia.md) | Modelagem física implementada, restrições, relacionamentos e critérios de conclusão do B02. |

## 8. Restrições de execução

O desafio estima de 6 a 8 horas de dedicação. O prazo final é o indicado no convite do processo seletivo. A documentação registra o escopo e as decisões adotadas durante o desenvolvimento, e o backlog acompanha a conclusão da entrega.
