# Instalação e execução com Docker

O projeto oferece dois modos de execução.

| Modo | Configuração | Finalidade |
| --- | --- | --- |
| Avaliação local com assets compilados | `compose.yaml` | Executar o Laravel, o frontend React compilado, o banco e o worker a partir de um clone. Inclui a conta fictícia de demonstração. |
| Desenvolvimento | `compose.yaml` + `compose.dev.yaml` | Editar o código localmente com Hot Module Replacement (HMR) do Vite e controlar as migrations manualmente. |

## Pré-requisitos

Instale Git para obter o código e Docker Engine ou Docker Desktop, com Docker Compose e o plugin Buildx disponíveis. O ambiente de desenvolvimento utilizado possui Docker 29.8.0, Compose 5.5.1 e Buildx 0.37.0. A construção da imagem fornece PHP 8.4, Composer 2, Node.js 24 e as dependências definidas em `composer.lock` e `package-lock.json`. O PostgreSQL utiliza a imagem oficial 17. As ferramentas e dependências da aplicação são instaladas nos estágios do Dockerfile.

## Execução para avaliação (assets compilados)

Obtenha a branch da solução a partir do fork publicado, se ainda não possuir um clone.

```bash
git clone --branch feature/solucao-desafio https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel.git
cd desafio-tecnico-fullstack-laravel
```

A configuração padrão já permite a instalação com o ambiente local do Compose. Execute na raiz do projeto.

```bash
docker compose up --build -d
```

A primeira construção baixa as imagens oficiais, instala as dependências PHP e JavaScript, gera os tipos de rotas com Wayfinder e compila o React com Vite. Quando o volume PostgreSQL é novo, a inicialização cria os bancos `reembolsos` e `reembolsos_teste`. O serviço `init` gera a chave do Laravel e executa automaticamente as migrations e os seeders do banco da aplicação para preparar a avaliação. A aplicação e o worker iniciam após a conclusão dessa tarefa. A estrutura da base de testes é preparada pelo comando específico da seção [Executar os testes e verificações](#executar-os-testes-e-verificações).

Acompanhe a inicialização.

```bash
docker compose ps -a
docker compose logs init
```

O serviço `init` é uma tarefa de inicialização que termina com código 0 depois de preparar a aplicação. Os serviços `app`, `postgres` e `worker` permanecem em execução.

Acesse [http://127.0.0.1:8000](http://127.0.0.1:8000) e utilize a conta fictícia de demonstração.

| Campo | Valor fictício |
| --- | --- |
| E-mail | `demo@example.com` |
| Senha | `demo-password-123` |

## Dados fictícios para demonstração

A carga inicial de seeders inclui 150 solicitações da conta `demo@example.com`, distribuídas pelos últimos 120 dias, com categorias compartilhadas, identificação e despesas fictícias geradas pelas factories do projeto.

| Situação | Quantidade | Cenários |
| --- | ---: | --- |
| Rascunho | 30 | Dez em cada etapa do wizard, incluindo identificação e despesas incompletas. |
| Aguardando processamento | 20 | Envios em espera, incluindo casos após uma tentativa recuperável. |
| Processando | 10 | Tentativas em andamento. |
| Falha | 20 | Três tentativas com falha técnica fictícia, habilitando o reprocessamento manual. |
| Processada | 70 | Vinte com todas as despesas aprovadas, vinte com todas reprovadas e trinta com resultados mistos. |

Os resultados das solicitações processadas são calculados pelo `ProcessamentoReembolsoService`, incluindo valor exatamente igual ao limite, valor acima do limite, data futura, comprovantes duplicados, motivos acumulados, o exemplo do README e históricos de novas tentativas ou ciclos. As solicitações em espera e em processamento representam estados preparados para validar a interface e permanecem nessas situações durante a demonstração. Para acompanhar uma execução real da fila, envie uma nova solicitação pelo wizard ou reprocese uma das solicitações em Falha.

### Semear o banco pela linha de comando

Com os containers em execução e as migrations previamente aplicadas ao banco local, execute na raiz do projeto:

```bash
docker exec -it laravel_app php artisan db:seed --class=SolicitacaoReembolsoSeeder
```

Esse comando cria ou reutiliza a conta `demo@example.com` (senha inicial `demo-password-123`) e vincula as 150 solicitações a ela. Para a carga padrão completa, também é possível executar `docker exec -it laravel_app php artisan db:seed`. O seeder utiliza protocolos ULID estáveis para identificar seus registros e preserva as solicitações, categorias e credenciais já existentes. A execução repetida cria apenas os registros fictícios ausentes. Uma solicitação de demonstração modificada pelo usuário conserva os dados editados.

### Gerar dados para a própria conta pela interface

O avaliador também pode criar uma conta ou utilizar sua própria conta já cadastrada e gerar os mesmos exemplos pela interface, sem executar comandos Artisan.

1. Autentique-se na aplicação e abra **Configurações** no menu do usuário.
2. Selecione **Dados de demonstração** no menu de configurações.
3. Clique em **Gerar dados fictícios** e confirme a geração.
4. Aguarde a conclusão. A aplicação direciona para **Minhas solicitações**, com uma mensagem informando a quantidade de registros criados.

A carga utiliza a identidade do usuário autenticado e disponibiliza até 150 solicitações fictícias por conta. A mesma lógica de geração é utilizada pelo comando do seeder e pela interface, com proteção contra duplicação inclusive em solicitações simultâneas. Os pedidos existentes são preservados e os dados de outros usuários permanecem isolados. A opção está disponível nos ambientes `local` e `testing`; a configuração Docker deste desafio utiliza `APP_ENV=local` também no modo de avaliação com assets compilados.

### Verificar a titularidade das solicitações

1. Execute o comando de seed pela linha de comando e entre com a conta `demo@example.com`.
2. Abra **Minhas solicitações**, aplique o filtro **Processada** e abra os detalhes de uma solicitação. Copie a URL ou anote seu protocolo; o protocolo completo e o nome do solicitante também podem ser pesquisados na listagem.
3. Saia da conta e cadastre ou autentique-se com um segundo usuário. A listagem deve apresentar apenas as solicitações desse usuário. Se a conta for nova, a listagem estará vazia.
4. Na segunda conta, gere a própria carga pela opção **Configurações → Dados de demonstração** e aplique o mesmo filtro. Os protocolos apresentados devem pertencer à segunda conta. A busca pelo protocolo anotado na primeira conta deve retornar uma listagem vazia.
5. Tente abrir a URL dos detalhes copiada na primeira conta. O servidor deve responder com HTTP 404. Ao retornar à primeira conta, seus próprios registros permanecem disponíveis.

## Configuração local

O Compose possui valores suficientes para a execução inicial. Para personalizar configurações, copie `.env.example` para `.env` caso ainda não tenha esse arquivo. O Compose lê as variáveis utilizadas em `compose.yaml` e `compose.dev.yaml` e as repassa aos containers. A publicação da aplicação utiliza `APP_PORT` (8000 por padrão), vinculada a `127.0.0.1`. O PostgreSQL é acessado pelos serviços na rede interna do Compose, através do hostname `postgres` e da porta 5432.

| Configuração | Padrão e finalidade |
| --- | --- |
| `APP_NAME`, `APP_PORT`, `APP_DEBUG` | Nome da aplicação, porta HTTP local e exibição de erros detalhados. Por padrão, `Reembolsos`, `8000` e `false`. |
| `APP_KEY` | Vazia no exemplo, gerada na primeira inicialização pelo serviço `init`. |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Banco `reembolsos`, usuário `reembolsos` e senha fictícia `local_password`. |
| `TELESCOPE_ENABLED`, `TELESCOPE_PATH`, `TELESCOPE_DRIVER`, `TELESCOPE_LOG_LEVEL` | Ativação, caminho, armazenamento e nível de logs do Telescope. |
| `DEV_UID`, `DEV_GID`, `VITE_USE_POLLING` | Permissões do container Vite e detecção de alterações em desenvolvimento, com padrões `1000`, `1000` e `true`. |

A chave do Laravel é gerada na primeira execução ou aproveita `APP_KEY` do ambiente local, se informado. É armazenada no volume `app_storage` e utilizada pela aplicação e pelo worker. O volume `postgres_data` mantém os dados, incluindo as tabelas da fila. A chave persistida e as credenciais iniciais do PostgreSQL são definidas na primeira inicialização dos respectivos volumes. A configuração Docker deste desafio utiliza `APP_ENV=local`, fila `reembolsos` no driver Database e mailer `log`. As credenciais padrão são fictícias e destinadas à execução local.

## Acessar os containers

Os serviços possuem nomes fixos de container para facilitar os comandos diretos do Docker.

| Serviço | Container |
| --- | --- |
| Aplicação | `laravel_app` |
| PostgreSQL | `laravel_postgres` |
| Inicialização | `laravel_init` |
| Worker | `laravel_worker` |
| Vite (desenvolvimento) | `laravel_vite` |

Para abrir um terminal na aplicação com o mesmo usuário utilizado pelo PHP, execute o comando abaixo.

```bash
docker exec -it --user www-data laravel_app bash
```

Também é possível executar o Artisan diretamente.

```bash
docker exec -it --user www-data laravel_app php artisan list
```

Os comandos `docker compose exec --user www-data app` também continuam disponíveis pelo nome do serviço. A comunicação entre os serviços utiliza o hostname `postgres` na rede interna do Compose. Os nomes fixos foram escolhidos para uma instância local do desafio, pois cada nome deve ser único no Docker.

## Acompanhar e controlar o worker

O worker consome a fila Database chamada `reembolsos`, em um container independente. Cada ciclo admite até três tentativas, com intervalos de 10 e 30 segundos após falhas recuperáveis. O timeout é de 60 segundos e a reserva da fila expira após 90 segundos. Acompanhe sua execução.

```bash
docker compose logs -f worker
```

Para demonstrar uma interrupção planejada do processamento, pare apenas o worker.

```bash
docker compose stop worker
```

Para retomar o consumo.

```bash
docker compose up -d --no-deps --no-build worker
```

No ambiente de desenvolvimento, utilize a configuração complementar para criar o worker com o código PHP e a configuração do projeto montados.

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --no-deps --no-build worker
```

Após alterações nos Jobs, Services ou Repositories, reinicie o worker para que o processo Laravel de longa duração carregue o código atualizado.

```bash
docker compose -f compose.yaml -f compose.dev.yaml restart worker
```

### Demonstrar a atualização automática da situação

1. Com a aplicação em execução, pare apenas o worker (`docker compose stop worker`).
2. Crie e envie uma solicitação ou reprocese uma solicitação em Falha. Mantenha a listagem ou a tela de detalhes aberta na situação Aguardando processamento.
3. Retome o worker com `docker compose up -d --no-deps --no-build worker` ou, em desenvolvimento, `docker compose -f compose.yaml -f compose.dev.yaml up -d --no-deps --no-build worker`.
4. Aguarde a atualização automática para Processada ou Falha. A interface consulta o servidor a cada cinco segundos enquanto houver processamento em andamento e atualiza os dados sem recarregar a página.

Para conferir a recuperação de uma indisponibilidade temporária, durante a espera selecione o modo offline na aba Network das ferramentas de desenvolvedor do navegador. Após aparecer a mensagem de indisponibilidade, volte ao modo online. As consultas periódicas serão retomadas automaticamente. Os registros fictícios semeados na situação Aguardando processamento ou Processando representam estados de demonstração. Utilize um envio ou reprocessamento real para verificar a transição de situação.

Para conferir o exemplo de cálculo do enunciado, adicione quatro despesas com valores de R$ 150,00, R$ 250,00, R$ 700,00 e R$ 250,00, datas válidas até o dia da análise e números de comprovante distintos. Ao concluir o processamento, o resultado esperado é R$ 1.350,00 solicitados, R$ 650,00 aprovados, R$ 700,00 reprovados, três despesas aprovadas e uma reprovada por valor superior ao limite.

O Telescope está disponível no ambiente local pela rota `/telescope`, com sua migration aplicada. O `.env.example` define `TELESCOPE_ENABLED=true`, `TELESCOPE_PATH=telescope`, `TELESCOPE_DRIVER=database` e `TELESCOPE_LOG_LEVEL=info`. O Compose repassa essas opções à aplicação e ao worker, e o Telescope utiliza a mesma conexão PostgreSQL e a fila padrão da aplicação. Para desabilitar o Telescope, defina `TELESCOPE_ENABLED=false` no `.env` e recrie os containers da aplicação e do worker com `--no-deps`.

Nas seções Jobs e Logs, filtre pela tag `solicitacao:123`, substituindo 123 pelo identificador interno da solicitação. O log informa o ciclo, o número e ID da tentativa, o UUID do Job e o desfecho. O roteiro de falha técnica e reprocessamento pode ser reproduzido pelo teste descrito na seção a seguir.

Para testar o reprocessamento em lote, filtre por Falha na listagem, selecione até quinze solicitações elegíveis da página e clique em **Reprocessar selecionadas**. Após confirmar, cada solicitação terá um novo ciclo registrado na fila. Os dados e o histórico permanecem disponíveis nos detalhes, e os filtros aplicados são preservados.

## Executar os testes e verificações

Com os serviços em execução, aplique manualmente as migrations da base de testes dedicada.

```bash
docker exec -it --user www-data -e APP_ENV=testing -e DB_DATABASE=reembolsos_teste -e DB_URL= laravel_app php artisan migrate
```

Execute a suíte completa dentro do container da aplicação.

```bash
docker compose exec --user www-data app php artisan test
docker compose exec --user www-data app vendor/bin/pint --test
```

O `phpunit.xml` direciona a suíte ao banco PostgreSQL dedicado `reembolsos_teste`, criado na primeira inicialização do volume. As migrations da base de testes são aplicadas previamente pelo comando acima. Os testes que persistem dados utilizam `DatabaseTransactions` para reverter as alterações ao terminar cada cenário. Os testes de concorrência utilizam registros próprios, confirmados no banco para permitir o acesso de processos independentes, e efetuam a limpeza desses registros ao terminar. A configuração de testes prevalece também sobre as variáveis fornecidas pelo Compose, e a classe base dos testes verifica o ambiente e a base selecionada antes de permitir as operações de teste. A imagem inclui as dependências PHP de desenvolvimento necessárias ao Pest e ao Pint para facilitar a avaliação. O build dos assets é realizado pelo Dockerfile durante a construção da imagem.

Para validar especificamente a persistência do B02, execute a suíte `PersistenciaReembolsoTest` após preparar a base de testes.

```bash
docker exec -it --user www-data laravel_app php artisan test --filter=PersistenciaReembolsoTest
```

### Reproduzir falhas técnicas e reprocessamento (HU02)

Com as migrations da base de testes previamente aplicadas, execute o cenário controlado.

```bash
docker exec -it laravel_app php artisan test tests/Feature/TentativasAutomaticasTest.php --filter='reprocessa manualmente e conclui'
```

O teste utiliza o driver Database e simula uma exceção durante a publicação do resultado nas três tentativas automáticas. O relógio do teste avança pelos intervalos de 10 e 30 segundos, exercitando o worker do Laravel até a solicitação chegar à situação Falha. A falha simulada é então desativada, o endpoint de reprocessamento é acionado pelo titular e o worker conclui o novo ciclo. As asserções verificam a ausência de resultados parciais e a preservação do histórico anterior.

Para verificar concorrência e interrupção do worker, execute também:

```bash
docker exec -it laravel_app php artisan test tests/Feature/ConcorrenciaProcessamentoTest.php
```

Essa suíte cria registros temporários na base `reembolsos_teste`, executa processos independentes de worker e de requisição HTTP, utiliza filas exclusivas por cenário e interrompe um dos processos de teste durante a publicação. Também verifica duas confirmações simultâneas do mesmo rascunho e as disputas entre a confirmação e a edição da identificação ou das despesas, preservando a versão efetivamente enviada. Os registros temporários são removidos ao finalizar cada cenário. Os testes de consulta do B06 podem ser executados com:

```bash
docker exec -it laravel_app php artisan test tests/Feature/ListagemSolicitacoesTest.php tests/Feature/DetalhesSolicitacaoTest.php
```

### Integração contínua (GitHub Actions)

O workflow [`.github/workflows/ci.yml`](.github/workflows/ci.yml) executa a cada push de branch, pull request ou acionamento manual. O runner utiliza PHP 8.4, Composer 2, Node.js 24 e um container PostgreSQL 17 com a base descartável `reembolsos_teste`. A pipeline instala as dependências dos lockfiles, gera a chave da aplicação, aplica as migrations na base efêmera do CI, compila os assets e executa `composer ci:check`, que reúne ESLint, Prettier, TypeScript, Pint e Pest. As migrations no ambiente local de desenvolvimento permanecem manuais. [Serviço PostgreSQL no GitHub Actions](https://docs.github.com/en/actions/tutorials/use-containerized-services/create-postgresql-service-containers).

## Execução em desenvolvimento (hot reload)

Com a chave da aplicação já inicializada, inicie o PostgreSQL e aguarde seu healthcheck. Em seguida, utilize a configuração de desenvolvimento.

```bash
docker compose -f compose.yaml -f compose.dev.yaml up -d --no-deps --wait postgres
docker compose -f compose.yaml -f compose.dev.yaml up -d --build --no-deps app vite worker
```

O PostgreSQL precisa estar em execução para que o hostname `postgres` seja resolvido na rede Docker. A primeira instrução inicia somente o banco. A segunda inicia a aplicação, o Vite e o worker. O serviço `init` fica fora desse fluxo de desenvolvimento, que utiliza a chave e os volumes previamente preparados na inicialização.

O serviço `vite` executa o servidor de desenvolvimento na porta 5173. A aplicação continua disponível em `http://127.0.0.1:8000`. Os arquivos React e CSS são compartilhados com o container, e o Vite aplica as alterações por Hot Module Replacement (HMR) ou recarregamento automático. As alterações nos diretórios PHP montados são lidas pela aplicação nas próximas requisições.

Os arquivos de `tests/` e `phpunit.xml` também são montados no container da aplicação. Novos testes e alterações na configuração ficam disponíveis nas próximas execuções do Pest, sem reconstruir a imagem. Para conferir os testes encontrados pelo filtro sem executá-los, use `docker exec laravel_app php artisan test --filter=Aparencia --list-tests`.

Os valores `DEV_UID` e `DEV_GID` podem ser configurados no `.env` para corresponder ao usuário local (1000 por padrão). A opção `VITE_USE_POLLING` controla a detecção periódica de alterações, habilitada por padrão para o ambiente Docker. Mudanças nas dependências ou no Dockerfile exigem uma nova construção.

O parâmetro `--no-deps` evita a execução do serviço `init`. As migrations permanecem sob controle manual durante o desenvolvimento. Para acompanhar a execução do Vite, use `docker compose -f compose.yaml -f compose.dev.yaml logs -f vite`.

Quando houver uma nova migration, aplique-a manualmente ao banco de desenvolvimento com `docker exec -it --user www-data laravel_app php artisan migrate`. Os arquivos de código montados são lidos pelo servidor nas próximas requisições, e alterações de dependências ou da imagem exigem um novo build.

As verificações do frontend também podem ser executadas no container Vite.

```bash
docker compose -f compose.yaml -f compose.dev.yaml exec vite npm run types:check
docker compose -f compose.yaml -f compose.dev.yaml exec vite npm run lint:check
docker compose -f compose.yaml -f compose.dev.yaml exec vite npm run format:check
```

## Voltar ao ambiente com assets compilados

Após alterações no código, reconstrua a imagem e atualize os serviços de aplicação e processamento para utilizar os assets compilados. O Dockerfile copia o código para a imagem durante o build, portanto os containers precisam ser recriados para receber a nova versão.

```bash
docker compose -f compose.yaml -f compose.dev.yaml stop vite
docker compose build app
docker compose up -d --no-deps --no-build app worker
```

Para consultar atualizações de segurança das imagens base e reconstruir a aplicação com as versões disponíveis, execute os seguintes comandos.

```bash
docker compose build --pull app
docker compose up -d --no-deps --no-build app worker
```

As dependências são instaladas a partir de `composer.lock` e `package-lock.json`. Os estágios de construção usam Composer e Node.js, enquanto a imagem de execução contém o Laravel, o vendor PHP e os assets compilados.

Os comandos Artisan também podem ser executados no container. Por exemplo, para consultar as migrations aplicadas.

```bash
docker compose exec --user www-data app php artisan migrate:status
```

## Parar o ambiente

No modo de avaliação, execute o comando padrão.

```bash
docker compose down
```

No modo de desenvolvimento, inclua a configuração que adiciona o serviço Vite.

```bash
docker compose -f compose.yaml -f compose.dev.yaml down
```

Os volumes mantêm o banco e a chave da aplicação para a próxima inicialização.

## Estado atual da implementação

A aplicação disponibiliza cadastro e autenticação de usuários, wizard com persistência de rascunhos, gerenciamento de despesas e categorias, análise assíncrona das despesas, consulta paginada, filtros, atualização automática da situação e reprocessamento individual ou em lote de solicitações em Falha. A geração de dados fictícios para avaliação está disponível pela interface e pela linha de comando.

A arquitetura utiliza Form Requests para validação, DTOs tipados para transferir dados, controllers para coordenar requisições, services para executar regras de negócio e repositories para centralizar a persistência Eloquent. A autorização é reforçada por Policies e consultas limitadas ao titular. Valores monetários são representados em centavos inteiros, e a confirmação e o despacho do Job utilizam a mesma transação PostgreSQL. O acompanhamento do processamento utiliza recargas parciais do Inertia a cada cinco segundos.

A [documentação de arquitetura e stack](docs/produto/08-stack-tecnologica.md) detalha essas escolhas e suas justificativas, a [modelagem](docs/produto/09-modelagem-persistencia.md) explica as tabelas e restrições, e o [roteiro de homologação](docs/produto/06-testes-homologacao.md) registra a cobertura e os resultados dos testes. O [backlog](docs/produto/05-backlog-entrega.md) acompanha a situação da entrega.

## Resultados da validação e limitações conhecidas

A última execução completa local registrada em 21/12/2026 aprovou **275 testes e 2.869 asserções**. Build, ESLint, Prettier, TypeScript e Pint também passaram. Os testes cobrem os nove cenários mínimos do desafio, incluindo falha técnica, concorrência e reprocessamento individual e em lote. O mesmo resultado foi confirmado na [execução CI #11](https://github.com/SamuelMBote/desafio-tecnico-fullstack-laravel/actions/runs/50727623055), referente ao commit `c22f601`. A instalação a partir de um clone limpo utilizando volumes Docker separados foi confirmada pelo responsável pelo produto na mesma data.

- A configuração Docker foi projetada para avaliação local com uma instância por máquina e dados fictícios. O Telescope está disponível nesse contexto.
- As mensagens de recuperação de senha utilizam o mailer `log` por padrão e podem ser consultadas em `docker compose logs app`. A configuração de envio de e-mail externo pode ser ajustada para outro ambiente.
- As solicitações fictícias em espera e processamento permitem demonstrar essas situações na interface. O envio de uma solicitação real ou o reprocessamento de uma falha demonstra a execução do worker.
- A seleção em lote abrange as solicitações em Falha da página atual, com limite de quinze itens.
- A utilização do sistema durante o desenvolvimento e o layout móvel foram conferidos pelo responsável pelo produto. Os cenários manuais detalhados continuam disponíveis no roteiro de homologação para reprodução, incluindo a recuperação offline do polling.
