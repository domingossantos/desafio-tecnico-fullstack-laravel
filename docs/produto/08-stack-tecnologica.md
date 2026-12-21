# Arquitetura e stack tecnológica

A solução é um monólito Laravel com frontend React integrado via Inertia, persistência PostgreSQL e processamento assíncrono em um worker independente. As decisões priorizam o atendimento aos requisitos do [enunciado oficial](../../README.md), a consistência dos dados, a manutenção do código e a reprodução do ambiente pela equipe avaliadora.

O [INSTALL.md](../../INSTALL.md) apresenta os procedimentos de instalação, execução, demonstração e testes. A [modelagem física](09-modelagem-persistencia.md) detalha as tabelas, índices e restrições, e o [roteiro de homologação](06-testes-homologacao.md) registra os resultados das verificações.

## 1. Stack escolhida

| Camada | Tecnologia e versão |
| --- | --- |
| Backend | PHP 8.4, Laravel 12.77.0, Apache |
| Autenticação | Laravel Fortify 1.45.0, sessões do Laravel |
| Frontend | React 19.3.1, TypeScript 5.9.3 |
| Integração | Inertia Laravel 2.0.28, Inertia React 2.3.29 |
| Interface | Tailwind CSS 4.3.5, componentes shadcn/ui |
| Rotas tipadas e build | Laravel Wayfinder 0.1.23, Vite 7.3.8 |
| Persistência | PostgreSQL 17, Eloquent ORM |
| Processamento assíncrono | Laravel Queues, driver Database |
| Observabilidade | Laravel Telescope 5.29.0 |
| Testes | Pest 4.7.8, plugin Laravel 4.1.0 |
| Qualidade | Pint 1.33.0, ESLint 9.39.5, Prettier 3.10.3, TypeScript |
| Dependências | Composer 2, Node.js 24, npm 11 |
| Infraestrutura | Docker Engine, Docker Compose e Buildx |
| Integração contínua | GitHub Actions |

As versões de bibliotecas foram conferidas em `composer.lock` e `package-lock.json`. A aplicação partiu da [revisão d6145cb do starter kit React oficial](https://github.com/laravel/react-starter-kit/tree/d6145cb9171238182041cac4479f7056d81458fd), compatível com Laravel 12. Os lockfiles tornam reproduzível a instalação das dependências PHP e JavaScript.

## 2. Justificativas das escolhas

| Decisão | Justificativa |
| --- | --- |
| Monólito com Inertia | Mantém as rotas, autenticação, validação e respostas no Laravel, com páginas React tipadas e navegação integrada. |
| React, TypeScript e Tailwind | Facilitam os formulários dinâmicos do wizard, o cálculo visual de valores e a construção de componentes reutilizáveis e responsivos. |
| Wayfinder | Gera funções TypeScript a partir das rotas Laravel, reduzindo divergências entre URLs do frontend e do backend. |
| Fortify | Reutiliza os recursos de cadastro, autenticação por sessão, recuperação de senha e gerenciamento de conta do Laravel. |
| PostgreSQL | Oferece consistência transacional, restrições relacionais, índices e bloqueios pessimistas para os fluxos concorrentes. |
| Laravel Queues com Database | Permite persistir o Job e a confirmação na mesma transação PostgreSQL e utilizar um worker separado com a infraestrutura existente. |
| Form Requests, DTOs, services e repositories | Explicitam os contratos de entrada, isolam regras de negócio, concentram operações de banco e facilitam os testes e a manutenção. |
| Docker Compose | Unifica a instalação para desenvolvimento e avaliação, incluindo PHP, frontend, banco e worker. |
| Pest e GitHub Actions | Permitem verificar os requisitos funcionais, falhas, concorrência e qualidade do código continuamente. |
| Telescope | Facilita observar Jobs, exceções e logs durante a demonstração local. |

A autenticação de dois fatores do starter kit foi removida para manter o escopo de cadastro, login e logout previsto no RF01. O domínio utiliza nomes em português, como `SolicitacaoReembolsoService`, `DespesaRepository` e `SituacaoSolicitacao::AGUARDANDO_PROCESSAMENTO`. Contratos do framework e nomes técnicos consolidados permanecem em inglês.

## 3. Arquitetura da aplicação

```mermaid
flowchart LR
    U["Navegador · React + TypeScript"]
    subgraph Docker["Docker Compose"]
        A["app · Apache + Laravel + Inertia"]
        subgraph PG["PostgreSQL 17"]
            D[("Dados de negócio")]
            J[("Tabela jobs")]
        end
        W["worker · Laravel Queues"]
        I["init · chave, migrations e seeders"]
        V["vite · desenvolvimento"]
        A --> D
        A --> J
        W --> J
        W --> D
        I --> D
        I -->|Inicialização concluída| A
        I -->|Inicialização concluída| W
    end
    U <-->|HTTP / Inertia| A
    V -.->|HMR em desenvolvimento| U
```

### Responsabilidades das camadas

| Camada | Responsabilidade |
| --- | --- |
| `routes/` | Rotas web e de configurações, com middleware de autenticação. |
| `app/Http/Requests/` | Validação e normalização das entradas HTTP. |
| `app/Http/Controllers/` | Recepção das requisições, criação de DTOs e respostas HTTP/Inertia. |
| `app/DTOs/` | Contratos tipados e imutáveis para transferência de dados entre as camadas. |
| `app/Services/` | Regras de negócio, autorização das operações e coordenação das transações. |
| `app/Repositories/` | Consultas Eloquent, persistência, paginação, filtros e bloqueios de registros. |
| `app/Policies/` | Autorização por titularidade, situação da solicitação e uso das categorias. |
| `app/Models/` e `app/Enums/` | Entidades, relacionamentos, casts e representação dos estados do domínio. |
| `app/Jobs/` | Execução assíncrona pela fila do Laravel. |
| `resources/js/` | Páginas, componentes, formulários, navegação e acompanhamento de processamento. |

O fluxo de escrita é `FormRequest → Controller → DTO → Service → Repository → Eloquent`. Os services recebem os repositories pelo construtor, e os controllers recebem os services pelo construtor. São utilizados repositories concretos resolvidos pelo container do Laravel. Os limites das transações ficam nos services, com os bloqueios e operações de banco encapsulados pelos repositories.

O Job `ProcessarSolicitacaoReembolso` recebe o identificador da solicitação e seu ciclo no construtor, pois esses dados compõem a mensagem serializada na fila. O Laravel resolve o `ProcessamentoReembolsoService` no método `handle`, durante a execução pelo worker. O callback `failed` encaminha o encerramento técnico definitivo ao mesmo service.

### Persistência e precisão monetária

A solicitação possui chave primária interna numérica e protocolo público ULID único de 26 caracteres. O protocolo permite identificar e retomar rascunhos a partir das rotas, enquanto o vínculo com `usuario_id` e as Policies determinam a autorização. As despesas utilizam chaves numéricas, validadas no contexto da solicitação à qual pertencem.

Os valores monetários são convertidos de reais para centavos inteiros no frontend, validados pelo servidor e armazenados como `bigint` no PostgreSQL. O limite técnico é de 999.999.999.999 centavos (R$ 9.999.999.999,99) para os valores e totalizadores. O backend recalcula o total ao persistir as despesas e ao confirmar o envio.

O catálogo de categorias é compartilhado e possui índice único sobre o nome normalizado. Chaves estrangeiras e bloqueios impedem alteração ou exclusão de categorias referenciadas por despesas. Os motivos de reprovação são registros relacionais associados à despesa, com unicidade por código de motivo. O histórico de processamento é armazenado por solicitação, ciclo e número de tentativa.

### Wizard e autorização

O wizard possui três etapas e salva os dados ao avançar, voltar com alterações válidas ou selecionar a ação de salvar rascunho. Campos incompletos são admitidos em rascunhos e a revisão exige identificação completa e pelo menos uma despesa completa. A confirmação aplica novamente as regras de validação sobre os dados persistidos e bloqueia a edição após o envio.

A conta autenticada determina a titularidade. As consultas são limitadas ao usuário e as Policies protegem as ações sobre cada solicitação. Uma consulta ou mutação direcionada a uma solicitação de outro usuário recebe HTTP 404. O acesso a uma despesa também é validado pela associação à solicitação autorizada.

A listagem apresenta 15 registros por página e permite combinar filtros de protocolo, nome do solicitante, situação e data de criação. Os filtros e a página são conservados durante a navegação entre listagem e detalhes. A interface atualiza os resultados por recargas parciais do Inertia a cada cinco segundos enquanto houver solicitações acompanhadas em andamento. A consulta cessa quando os registros acompanhados chegam a situações estáveis e é pausada durante visitas manuais.

## 4. Processamento assíncrono e concorrência

### Confirmação transacional

`SolicitacaoReembolsoService::confirmar` abre uma transação e adquire um bloqueio pessimista da solicitação (`SELECT FOR UPDATE`). Após verificar titularidade, situação e etapa, valida os dados completos, recalcula o total, registra o envio com ciclo inicial 1 e altera a situação para Aguardando processamento.

O Job é despachado para a fila Database com `beforeCommit()` na mesma conexão PostgreSQL. O commit disponibiliza a solicitação enviada e a mensagem conjuntamente. Se a publicação falhar, o rollback reverte a confirmação. A situação é revalidada sob bloqueio, de modo que confirmações repetidas preservem o primeiro envio.

### Análise e publicação do resultado

O worker reserva a mensagem e inicia uma tentativa em uma transação protegida pelo bloqueio da solicitação. Registra a situação Processando e uma data de referência no fuso `America/Sao_Paulo`. Em outra transação, revalida o ciclo e a tentativa ativa, analisa as despesas e publica todos os resultados de maneira atômica.

As regras de reprovação são as seguintes.

- Valor superior a R$ 500,00.
- Data da despesa posterior à data de referência da tentativa.
- Número de comprovante repetido na mesma solicitação, após remoção de espaços nas extremidades. Todos os itens com esse comprovante são reprovados, preservando zeros à esquerda e distinção de maiúsculas e minúsculas.

Uma despesa pode acumular vários motivos. Seu valor entra uma única vez no total reprovado. Resultados por despesa, motivos, totais, quantidades, data de conclusão e situação Processada são gravados na mesma transação que finaliza a tentativa bem-sucedida. Uma solicitação com todas as despesas reprovadas também termina Processada.

### Tentativas, recuperação e reprocessamento

| Parâmetro | Valor |
| --- | --- |
| Conexão da fila | `database`, persistida na conexão `pgsql` |
| Nome da fila | `reembolsos` |
| Tentativas por ciclo | 3 |
| Intervalos após falhas recuperáveis | 10 e 30 segundos |
| Timeout do Job | 60 segundos |
| Reserva da mensagem (`retry_after`) | 90 segundos |

Os bloqueios pessimistas, o ciclo da solicitação, o número da tentativa e a reserva da mensagem protegem contra execução duplicada e publicação de resultados obsoletos. Após uma falha recuperável, a solicitação retorna à situação Aguardando processamento. O Laravel disponibiliza a mensagem para nova tentativa após o backoff configurado. Quando uma reserva expira por interrupção de um worker, a tentativa anterior é marcada como Interrompida antes da retomada. Ao esgotar o limite, a situação muda para Falha.

Uma solicitação em Falha pode iniciar novo ciclo mediante confirmação do usuário. O protocolo, os dados enviados e o histórico anterior são preservados. O endpoint valida a situação e o ciclo esperado dentro da transação. O reprocessamento em lote admite até 15 solicitações em Falha selecionadas na página atual. Os bloqueios são adquiridos em ordem de protocolo e a operação enfileira um Job por solicitação, com rollback do lote inteiro quando algum item for inelegível ou houver falha na publicação.

## 5. Ambiente containerizado

O Dockerfile utiliza quatro estágios.

| Estágio | Responsabilidade |
| --- | --- |
| `php-base` | PHP 8.4 com Apache e extensões PostgreSQL, internacionalização, ZIP, pcntl e bcmath. |
| `development` | Instalação com Composer e npm e preparação do ambiente Vite. |
| `build` | Geração de rotas Wayfinder e compilação dos assets do frontend. |
| `runtime` | Código, dependências PHP e assets compilados. Mantém Pest e Pint para avaliação e remove ferramentas de compilação. |

O Compose inicia o PostgreSQL, aguarda seu healthcheck e executa o serviço `init`, que compartilha a chave do Laravel, aplica migrations e executa seeders na instalação de avaliação. Após a conclusão, inicia `app` e `worker`. O PostgreSQL e a chave utilizam volumes persistentes. A aplicação é publicada no loopback local, na porta 8000 por padrão.

No desenvolvimento, `compose.dev.yaml` monta os diretórios de código e testes e adiciona o Vite na porta 5173. O worker recebe os arquivos PHP montados e deve ser reiniciado após mudanças nas regras de processamento. Os comandos com `--no-deps` mantêm as migrations sob controle manual. A imagem de avaliação pode ser reconstruída a partir dos lockfiles e fornece uma instalação local com assets compilados.

O Telescope é registrado somente no ambiente local. As opções `TELESCOPE_ENABLED`, `TELESCOPE_PATH`, `TELESCOPE_DRIVER` e `TELESCOPE_LOG_LEVEL` estão no `.env.example` e são repassadas pelo Compose. Jobs e logs possuem tags de solicitação e ciclo. O histórico funcional das tentativas permanece na tabela `tentativas_processamento`, e os logs do processamento são enviados ao stderr do container.

### Imagem base e análise de vulnerabilidades

A imagem base utiliza PHP 8.4 com Apache e Debian Trixie. O Dockerfile atualiza os pacotes do sistema durante a construção e remove compiladores e cabeçalhos do estágio de execução. A estratégia reduz dependências de desenvolvimento na imagem entregue.

A análise histórica com Trivy 0.77.0 de 19/12/2026 registrou os seguintes resultados para os pacotes do sistema operacional.

| Imagem analisada | Ocorrências críticas | Ocorrências altas | Críticas e altas com versão corrigida disponível |
| --- | ---: | ---: | ---: |
| Debian 12, com dependências de compilação | 5 | 191 | 5 |
| Debian 13, com remoção de ferramentas de compilação | 1 | 73 | 0 |

A ocorrência crítica remanescente naquela verificação estava associada ao pacote `libxml2` ([CVE-2026-6653](https://security-tracker.debian.org/tracker/CVE-2026-6653)). As contagens representam o estado das imagens e da base de vulnerabilidades naquela data. O comando `docker compose build --pull app` permite obter as imagens e atualizações disponíveis para uma nova construção.

## 6. Testes e integração contínua

O Pest executa testes de validação HTTP, persistência, autorização, regras de negócio e processamento com uma fila Database real. A base dedicada `reembolsos_teste` é protegida por uma verificação de ambiente e conexão em `tests/TestCase.php`.

Os testes utilizam `DatabaseTransactions` sobre a estrutura previamente migrada. Os cenários de concorrência criam registros próprios, executam processos HTTP e workers independentes e removem os registros dos cenários ao terminar. O ambiente local mantém a preparação do banco de testes sob controle manual. O CI prepara automaticamente sua base PostgreSQL descartável.

O workflow `.github/workflows/ci.yml` instala as dependências pelos lockfiles, prepara o banco de testes, compila o frontend e executa `composer ci:check`, que inclui ESLint, Prettier, verificação de tipos, Pint e Pest.

**Resultado da última execução completa local (21/12/2026)**

- 275 testes aprovados e 2.869 asserções.
- Build Vite, geração Wayfinder, ESLint, Prettier, TypeScript e Pint aprovados.
- Verificação de confirmações e edições concorrentes, interrupções do worker e reprocessamento.

O commit publicado `c22f601` passou em todas as etapas do [CI #11](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50727623055), com 275 testes e 2.869 asserções em 21,03 segundos. A instalação a partir de um clone limpo também foi confirmada pelo responsável pelo produto em 21/12/2026.

## 7. Escopo e limitações conhecidas

- A aplicação fornece um ambiente Docker de avaliação local com uma instância por máquina, nomes fixos de containers e dados fictícios. O acesso ao Telescope é destinado à investigação local.
- A recuperação de senha utiliza o mailer `log` na configuração Docker. O envio de e-mail por um serviço externo exige configuração adicional.
- Os registros fictícios em espera e em processamento são estados preparados para demonstração. A execução real é demonstrada pelo envio de uma nova solicitação ou pelo reprocessamento de uma falha.
- O reprocessamento em lote abrange a página selecionada, com até 15 solicitações.
- Os cenários obrigatórios possuem cobertura automatizada. A interface foi conferida manualmente pelo responsável pelo produto durante o desenvolvimento, incluindo o layout móvel. A execução visual de cada passo do roteiro final, como recuperação offline do polling, permanece disponível para reprodução.

O escopo funcional é o ciclo de solicitação, análise automática e consulta de reembolsos definido pelo enunciado. A documentação de produto mantém o detalhamento dos critérios de aceite e dos limites do escopo.

## 8. Histórico de validação da fundação (B01)

A fundação foi validada em 19/12/2026. A configuração Docker foi executada com volumes vazios, gerando a chave, criando as bases e preparando a estrutura inicial. Os fluxos de autenticação, a persistência da chave e a interrupção e retomada de um worker foram verificados. Naquela etapa, 41 testes e 132 asserções passaram. A validação completa atual está registrada na seção 6 e em [testes e homologação](06-testes-homologacao.md).
