# Regras de negócio e dados

## 1. Validação do preenchimento

As validações de estrutura são executadas no servidor antes de avançar cada etapa e, integralmente, na confirmação do envio. A interface pode executar validações complementares para orientar o preenchimento.

### Identificação (etapa 1)

| Campo | Obrigatório | Validação proposta |
| --- | --- | --- |
| Nome do solicitante | Sim | Texto não vazio após remoção de espaços nas extremidades. |
| CPF | Sim | CPF com 11 dígitos, aceitando apresentação com ou sem máscara e verificando os dígitos verificadores (DP02). |
| E-mail | Sim | Endereço com formato válido. |
| Departamento | Sim | Texto não vazio (DP03). |
| Justificativa | Sim | Texto não vazio. |

### Despesas (etapa 2)

| Campo | Obrigatório | Validação proposta |
| --- | --- | --- |
| Categoria | Sim | Identificador de uma categoria existente no catálogo compartilhado (DP03). |
| Descrição | Sim | Texto não vazio. |
| Data da despesa | Sim | Data de calendário válida. |
| Valor | Sim | Decimal estritamente positivo, com até duas casas decimais, dentro da capacidade de armazenamento adotada. |
| Número do comprovante | Sim | Texto não vazio, preservando zeros à esquerda. |
| Observações | Não | Texto opcional. |

**RN01 — Conteúdo mínimo.** Para concluir a etapa 2 e submeter a solicitação, deve existir pelo menos uma despesa e todas as despesas devem estar estruturalmente válidas.

**RN02 — Rascunhos.** O usuário pode salvar etapas incompletas. Os campos ainda não preenchidos podem permanecer nulos ou vazios, inclusive em despesas parciais, desde que a persistência não viole a integridade do banco. Campos preenchidos devem respeitar o formato estrutural aplicável. A validação de obrigatoriedade torna-se integral no envio (DP01).

**RN03 — Titularidade e imutabilidade.** A solicitação pertence ao usuário autenticado que a criou. Identificação e despesas podem mudar somente enquanto ela estiver em Rascunho. Após confirmar o envio, a análise e o reprocessamento utilizam os dados persistidos na confirmação.

**RN04 — Limites da validação síncrona.** Valor acima de R$ 500,00, data futura e repetição de número de comprovante são condições aceitas no envio quando a estrutura dos dados for válida. A decisão de reprovação pertence ao worker.

## 2. Análise assíncrona das despesas

Cada despesa é avaliada individualmente contra as três regras. A prevalência de uma regra não elimina a avaliação das demais, permitindo registrar todos os motivos que se aplicam à despesa.

| Regra | Condição de reprovação | Mensagem sugerida |
| --- | --- | --- |
| RN05 | Valor da despesa maior que R$ 500,00. | Valor superior ao limite de R$ 500,00. |
| RN06 | Data da despesa posterior à data efetiva do processamento. | Data da despesa posterior à data do processamento. |
| RN07 | Número do comprovante presente mais de uma vez na mesma solicitação. | Número do comprovante repetido nesta solicitação. |

- O valor exato de R$ 500,00 e a data igual ao dia do processamento respeitam suas respectivas regras de aprovação.
- A data de referência é determinada no início de cada tentativa de análise, usando o fuso horário configurado para o produto (DP06). Isso evita resultados divergentes entre despesas se a execução atravessar a meia-noite.
- A duplicidade é avaliada no conjunto completo de despesas da mesma solicitação. Todas as ocorrências do comprovante repetido são reprovadas. A proposta DP07 define normalização e comparação.
- Uma despesa sem motivos de reprovação recebe o resultado Aprovada. Uma despesa com um ou mais motivos recebe o resultado Reprovada exatamente uma vez.
- Enquanto a análise não for concluída com sucesso técnico, o resultado final de cada despesa permanece indisponível.

As regras RN05, RN06 e RN07 estão implementadas no `ProcessamentoReembolsoService`. A análise consulta as despesas persistidas da solicitação por meio do repository existente e utiliza a data de referência fornecida pelo DTO. Os valores são comparados em centavos inteiros. Os comprovantes são normalizados com a remoção de espaços nas extremidades e contabilizados em uma primeira passagem, permitindo avaliar todas as ocorrências na segunda passagem. Cada resultado contém o ID e o valor da despesa, o enum de aprovação ou reprovação e a lista de motivos, cujos códigos e mensagens estão definidos em `CodigoMotivoReprovacao`. Dados necessários à análise ausentes geram uma exceção técnica. O Job executa a análise e o service coordena a gravação atômica dos resultados.

## 3. Consolidação do resultado

**RN08 — Totais e quantidades.** Após uma análise tecnicamente bem-sucedida, armazenar os cinco valores consolidados.

| Indicador | Cálculo |
| --- | --- |
| Total solicitado | Soma dos valores de todas as despesas. |
| Total aprovado | Soma dos valores das despesas aprovadas. |
| Total reprovado | Soma dos valores das despesas reprovadas. |
| Quantidade aprovada | Número de despesas aprovadas. |
| Quantidade reprovada | Número de despesas reprovadas. |

As seguintes invariantes devem valer em toda solicitação Processada.

- Total solicitado = total aprovado + total reprovado.
- Quantidade de despesas = quantidade aprovada + quantidade reprovada.
- Cada despesa participa de somente uma das duas somas de resultado, mesmo quando possui vários motivos de reprovação.
- Totais e quantidades de grupos vazios são zero.

O valor solicitado deve estar disponível antes do processamento. O backend recalcula o valor a partir das despesas persistidas. Valores monetários são tratados com precisão decimal ou centavos inteiros, sem arredondamento binário de ponto flutuante. A interface apresenta valores em reais com duas casas decimais.

### Exemplo do enunciado

Considerando datas válidas e comprovantes distintos.

| Despesa | Valor | Resultado |
| --- | ---: | --- |
| Alimentação | R$ 150,00 | Aprovada |
| Transporte | R$ 250,00 | Aprovada |
| Hospedagem | R$ 700,00 | Reprovada (RN05) |
| Material de escritório | R$ 250,00 | Aprovada |

O resultado deve ser R$ 1.350,00 solicitados, R$ 650,00 aprovados, R$ 700,00 reprovados, três despesas aprovadas e uma reprovada.

### Exemplo com regras simultâneas

Considerando processamento em 19/12/2026 e comprovantes comparados de acordo com a proposta DP07.

| Comprovante | Data | Valor | Resultado |
| --- | --- | ---: | --- |
| A01 | 19/12/2026 | R$ 500,01 | Reprovada (RN05 e RN07) |
| A01 | 20/12/2026 | R$ 80,00 | Reprovada (RN06 e RN07) |
| B02 | 19/12/2026 | R$ 500,00 | Aprovada |

O resultado deve ser R$ 1.080,01 solicitados, R$ 500,00 aprovados, R$ 580,01 reprovados, uma despesa aprovada e duas reprovadas.

## 4. Ciclo de vida da solicitação

**RN09 — Transições.** A situação representa a etapa do processamento técnico da solicitação. As decisões de negócio ficam armazenadas individualmente nas despesas.

```mermaid
stateDiagram-v2
    state "Rascunho" as Rascunho
    state "Aguardando processamento" as Aguardando
    state "Processando" as Processando
    state "Processada" as Processada
    state "Falha" as Falha
    [*] --> Rascunho
    Rascunho --> Aguardando: Confirmar envio válido
    Aguardando --> Processando: Worker inicia tentativa
    Processando --> Processada: Resultado persistido
    Processando --> Aguardando: Nova tentativa automática
    Processando --> Falha: Tentativas esgotadas
    Aguardando --> Falha: Falha técnica definitiva antes da análise
    Falha --> Aguardando: Reprocessamento manual
```

| Situação | Significado | Ações do titular |
| --- | --- | --- |
| Rascunho | Preenchimento iniciado e ainda não confirmado. | Consultar, editar, salvar, avançar e enviar quando válido. |
| Aguardando processamento | Envio confirmado, com execução pendente na fila. | Consultar e acompanhar. |
| Processando | Uma tentativa de análise está em execução. | Consultar e acompanhar. |
| Processada | Resultado integral persistido, incluindo despesas eventualmente reprovadas. | Consultar o resultado. |
| Falha | Erro técnico definitivo após as tentativas previstas. | Consultar e solicitar reprocessamento. |

Durante a espera de 10 ou 30 segundos após uma exceção recuperável, a solicitação volta à situação Aguardando processamento. O Job e o controle transacional das tentativas limitam cada ciclo a três execuções. A terceira falha transita para Falha, e o callback de falha definitiva também encerra tentativas interrompidas quando a fila esgota suas reservas. Falhas de entrega do Job à fila também devem ter tratamento recuperável. A conclusão dos resultados, totais e situação Processada ocorre de forma atômica. A data de conclusão do processamento bem-sucedido é registrada nesse momento; a data de uma falha técnica fica no histórico da tentativa.

**RN10 — Reprocessamento.** Apenas uma solicitação em Falha pode iniciar um novo ciclo manual. Esse ciclo preserva identificação, despesas, protocolo, total solicitado, data de envio inicial e histórico anterior. A análise usa uma nova data de referência e aplica as mesmas regras. Uma solicitação Processada permanece disponível para consulta e Jobs repetidos não alteram seu resultado publicado. A confirmação do reprocessamento informa o ciclo exibido na listagem. O service compara esse ciclo com o vigente e a situação da solicitação sob bloqueio da linha. O incremento do ciclo e a publicação do Job ocorrem na mesma transação, de modo que pedidos repetidos ou obsoletos sejam rejeitados. Cada novo ciclo possui seu próprio limite de três tentativas.

## 5. Modelo lógico de informações

O modelo abaixo é conceitual. As tabelas, tipos, restrições adicionais e estratégia de persistência estão detalhados na [modelagem física implementada](09-modelagem-persistencia.md).

```mermaid
erDiagram
    USUARIO ||--o{ SOLICITACAO : possui
    SOLICITACAO ||--o{ DESPESA : contem
    CATEGORIA |o--o{ DESPESA : classifica
    SOLICITACAO ||--o{ TENTATIVA : registra
    DESPESA ||--o{ MOTIVO_REPROVACAO : recebe
```

| Entidade | Informações necessárias |
| --- | --- |
| Usuário | Identificador único, dados de autenticação e identificação da conta. |
| Categoria | Identificador e nome único no catálogo compartilhado. |
| Solicitação | Identificador/protocolo, usuário titular, identificação do solicitante, justificativa, situação, etapa registrada do wizard, total solicitado, totais e quantidades do resultado, data de criação, atualização, envio e conclusão. |
| Despesa | Identificador, solicitação à qual pertence, categoria, descrição, data, valor, comprovante, observações, resultado da análise e motivos de reprovação. |
| Tentativa | Identificador, solicitação, identificação do ciclo de processamento, número da tentativa, início, fim, resultado técnico e referência ou descrição segura do erro, quando aplicável. |
| Motivo de reprovação | Identificador, despesa associada, código da regra infringida e mensagem. A combinação de despesa e código é única. |

### Restrições de integridade

- O protocolo é único e estável para cada solicitação.
- As relações entre usuário, solicitação, despesas e tentativas possuem integridade referencial.
- Campos de preenchimento podem ser incompletos em registros de rascunho. Dados submetidos devem estar completos e válidos.
- Valores e quantidades consolidados devem corresponder ao conjunto persistido de despesas, com resultados definitivos disponíveis somente na situação Processada.
- A duplicidade de comprovante precisa ser representável no banco para que a regra RN07 consiga reprová-la posteriormente.
- O histórico identifica cada execução real e o ciclo a que pertence. Uma tentativa mal sucedida não é sobrescrita por um reprocessamento posterior.
