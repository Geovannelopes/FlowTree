# FlowTree — Kanban com sprints

Monorepo: **API REST (Laravel 12)** + **front SPA (Vue 3 + TypeScript)**, com tempo real
(Laravel Reverb), MySQL e Redis, tudo no Docker. Inspirado no
[FlowTree](https://github.com/Geovannelopes/FlowTree) e estruturado como o Gestão IC.

```
project.geovane/
├── api/    # Backend Laravel 12 (JWT, Reverb, módulos, Kanban) — Controller → Service → Repository (DTO)
├── app/    # Frontend Vue 3 + Vite + TS (Router, Pinia, Tailwind v4, vuedraggable, Echo)
├── PRD.md  # Contrato da API, modelo de dados, eventos e convenções
├── docker-compose.yml
└── deploy.sh
```

## Rodando com Docker (recomendado)

```bash
cp .env.example .env          # preencha REVERB_APP_ID/KEY/SECRET (ver comentários no arquivo)
(cd api && composer install --ignore-platform-req=ext-sodium)   # vendor fica no host, montado no container
docker compose up --build     # use -d para rodar em segundo plano
```

Abra **http://localhost:9050** e entre com `admin@flowtree.test` / `password` (o formulário já vem
preenchido enquanto `DEMO_LOGIN=1` no `.env` da raiz).

O seed de demonstração (`api/database/seeders/DemoSeeder.php`, nunca roda em produção) cria uma equipe
de 8 pessoas (`dev@`, `ana@`, `bruno@`, `carla@`, `diego@`, `elisa@`, `felipe@`, `gabi@` — todas
`@flowtree.test`, senha `password`, com módulos diferentes), 7 flags e 5 projetos (FlowTree Demo, App
Mobile, Site Institucional, API de Pagamentos, Painel Administrativo), cada um com sprint concluída,
ativa e planejada, ~20 cards com descrição, prazo, flags, histórico de movimentações, comentários,
anexos reais e notificações. É determinístico: recriar do zero gera o mesmo cenário.

```bash
docker exec flowtree-api php artisan migrate:fresh --seed --force   # recria e semeia tudo
```

Pela interface, um administrador também pode resetar o banco em **Configurações → Banco de dados**
(`POST /api/maintenance/reset`, com modal de confirmação): **Restaurar demonstração** recria o cenário acima
e **Limpar tudo** deixa apenas a própria conta de admin. Os arquivos enviados são apagados junto.

Tudo sai por uma **URL única** — `http://localhost:9050` — porque o nginx do `app` serve a SPA
e faz proxy do restante para o `api`. É essa a porta para apontar o proxy/domínio externo.

| Caminho na URL única | O que responde       | Container    |
|----------------------|----------------------|--------------|
| `/`                  | SPA Vue              | flowtree-app |
| `/api`               | API Laravel          | flowtree-api |
| `/docs`              | Swagger              | flowtree-api |
| `/storage`           | Uploads (disco público) | flowtree-api |
| `/app/{key}`         | WebSocket do Reverb  | flowtree-api |

### Atrás de um proxy externo (domínio próprio)

O ambiente `develop` usa dois subdomínios, ambos com TLS terminado no proxy:

| Domínio                                | Aponta para | Serve                                |
|----------------------------------------|-------------|--------------------------------------|
| `app.flowtree.develop.ictech.dev`      | porta 9050  | front + `/api` + `/docs` + `/storage` |
| `reverb.flowtree.develop.ictech.dev`   | porta 6100  | WebSocket do Reverb (`/app/{key}`)   |

Configuração no **`.env` da raiz**:

```dotenv
APP_URL=https://app.flowtree.develop.ictech.dev
REVERB_PUBLIC_HOST=reverb.flowtree.develop.ictech.dev
REVERB_PUBLIC_PORT=443
REVERB_PUBLIC_SCHEME=https
REVERB_BIND=127.0.0.1:   # vazio se o proxy externo não roda nesta máquina
```

`APP_URL` vai para o `api` (links de e-mail e redirects) e `REVERB_PUBLIC_*` é **embutido no
bundle** do front no build — trocar qualquer um exige `docker compose up -d --build app`.
Deixando os `REVERB_PUBLIC_*` vazios, o WebSocket volta a sair pela mesma origem do front
(`/app`), que é o padrão local.

O proxy do Reverb precisa encaminhar o `Upgrade`/`Connection` do WebSocket.

Os valores prontos do `develop` ficam em dois arquivos (fora do git, contêm segredos):

```bash
cp .env.develop     .env         # lido pelo docker compose
cp api/.env.develop api/.env     # lido pelo Laravel (api/ é montado por volume)
./deploy.sh
```

O front **não tem** `.env` próprio no servidor: ele é um bundle estático e toda a
configuração (`VITE_*`) é embutida no build a partir dos `build.args` do compose, que
saem do `.env` da raiz. Por isso qualquer mudança de domínio ou chave exige rebuild.

A API também fica aberta em porta própria, para testar direto (Postman, curl):

| Serviço | URL / porta                        | Container       |
|---------|------------------------------------|-----------------|
| API     | http://localhost:5100/api          | flowtree-api    |
| Swagger | http://localhost:5100/docs         | flowtree-api    |
| MySQL   | sem porta publicada (rede interna) | flowtree-mysql  |
| Redis   | sem porta publicada (rede interna) | flowtree-redis  |

- O **api** roda `migrate` sempre e `seed` **apenas na primeira vez** (banco vazio); gera
  `APP_KEY`/`JWT_SECRET` se estiverem vazios; sobe **cron**, **fila (Redis)** e **Reverb** via
  supervisor. Código montado por volume: editar reflete na hora.
- O **app** é compilado na imagem (`npm run build`) e servido por **nginx**, que faz o proxy de
  `/api`, `/docs`, `/storage` e `/app` (WebSocket) para o container `api` — mesma origem, sem CORS.
  Mudança no front entra com `docker compose up -d --build app`.
- **HMR em dev:** `docker compose --profile dev up app-dev` → http://localhost:5173
  (Vite com proxy para o `api`). Ou rode `cd app && npm run dev` no host (proxy para `localhost:5100`).
- As chaves do Reverb ficam **só no `.env` da raiz**: o compose entrega o mesmo valor ao `api`
  (variável de ambiente, que vence o `api/.env`) e ao build do `app` (`VITE_REVERB_APP_KEY`).

Parar: `docker compose down` (dados persistem nos volumes `mysql-data`/`redis-data`).

## Rodando sem Docker

```bash
cd api && composer install --ignore-platform-req=ext-sodium && php artisan migrate --seed && php artisan serve   # :8000
cd app && npm install && npm run dev   # :5173 (ajuste VITE_API_PROXY_TARGET=http://localhost:8000)
```

## Funcionalidades

- **Projetos** (boards) com cor/logo, membros, arquivamento e colunas padrão do FlowTree
  (Backlog, Pendente, Em front-end, Em back-end, Em teste, Concluído).
- **Colunas** com cor de acento, limite de WIP, marcação "concluído" e reordenação por drag.
- **Cards** com prioridade (troca rápida no card), prazo, responsável, flags, comentários, anexos,
  histórico de movimentações; drag entre colunas com posição persistida.
- **Sprints**: criar/editar, **ativar** (uma por projeto), **concluir** (escolhendo o destino dos
  cards abertos), reabrir, **atribuir todo o backlog**, **exportar CSV**, reordenar.
- **Board em raias** (como no Gestão IC): cabeçalho de colunas fixo no topo e uma raia por sprint
  (ativa/planejadas), depois o Backlog e, recolhida, a seção de sprints concluídas. Cada raia mostra
  progresso (concluídos/total) e ações rápidas; arrastar um card para outra raia muda a sprint dele,
  para outra célula muda a coluna. Raias recolhidas são lembradas por projeto.
- **Métricas**: throughput, tempo de ciclo e lead time médios, atrasados, por coluna, prioridade,
  responsável e concluídos por dia.
- **Tempo real** (Reverb): mudanças de card/coluna/sprint/comentário/anexo atualizam o board de
  todo mundo; presença mostra quem está no board; notificações (atribuição e comentários) chegam
  no sininho na hora.
- **Acesso por módulo**: `tasks`, `users`, `settings` (admin passa em tudo); modo escuro.

## Backend (`api/`)

- Fluxo: `routes/api.php` → `Http/Controllers/{Domínio}` (FormRequest) → `Services/{Domínio}` →
  `Repositories/{Domínio}` com `DTOs/{Domínio}`. Ver `PRD.md` e `.claude/skills/backend`.
- Testes: em `api/`, execute `php vendor/bin/phpunit tests/Feature` (SQLite em memória); no contêiner da API, use o mesmo comando no diretório da aplicação.
- Swagger: `api/docs/swagger/api.yaml` (YAML único). Requisições de exemplo: `api/requests/*.http`.

## Frontend (`app/`)

### FlowTree 2.0 — fase 3 (`Flow-2.0`)

- **Minhas tarefas** reúne as tarefas atribuídas à conta conectada em projetos não arquivados. Há filtros por projeto, prioridade e busca, categorias Em aberto, Atrasadas, Hoje, Próximas, Sem prazo e Concluídas, e paginação de 25 itens. As categorias usam a data do servidor (`APP_TIMEZONE`, padrão `America/Sao_Paulo`). A tela atualiza ao recuperar foco e periodicamente enquanto visível.
- **Menções nos comentários:** digite `@`, selecione uma pessoa e publique o comentário. A pessoa recebe uma notificação específica; mencionar também o responsável/criador não gera avisos duplicados. Editar o texto sem adicionar pessoas não repete a notificação. Somente contas ativas com acesso ao módulo Tarefas (ou administradores) aparecem nas sugestões. O editor mostra nomes; o armazenamento usa UUIDs para identificar corretamente pessoas com nomes iguais.
- **Checklists:** a aba Checklist do painel de uma tarefa salva imediatamente cada etapa, sua conclusão e ordem. O progresso aparece na tabela, no Kanban e em Minhas tarefas. Etapas não são cards e não alteram WIP, throughput ou totais de tarefas; concluir o checklist não conclui a tarefa automaticamente. A duplicação de tarefa começa com checklist vazio.

O modelo de acesso existente continua baseado no módulo `tasks`: o vínculo de membro de um projeto não é uma restrição adicional de leitura. A consulta Minhas tarefas sempre usa o responsável autenticado, sem aceitar outro usuário como parâmetro.

A migration incremental `2026_12_01_000001_create_task_collaboration_tables.php` adiciona checklists, vínculos de menções e um índice para a consulta pessoal. Atualize com `php artisan migrate --force`, preservando o banco e os volumes. Contratos completos estão no Swagger e nos exemplos em `api/requests/`.

### FlowTree 2.0 — fase 2 (`Flow-2.0`)

- Selecione tarefas na tabela (individualmente, por grupo ou todas as filtradas) e use **Editar selecionadas** para alterar responsável, status e prioridade. Cada lote aceita até 100 tarefas e é atômico: se houver erro, inclusive limite WIP, nenhuma tarefa do lote é alterada.
- Agrupe a tabela por sprint, responsável, status ou prioridade. A seleção é limpa ao mudar filtros, agrupamento ou aba; a ordem persistida do Kanban é preservada.
- Em **Visualizações**, salve filtros, sprint, ordenação, agrupamento, colunas e aba Tabela/Kanban. As visualizações são privadas, por usuário e projeto, persistidas no servidor. No celular, esses controles ficam em **Filtros**.
- Duplique uma tarefa pelo ícone na tabela ou pelo painel de detalhes. A cópia usa os dados salvos, sem comentários, anexos ou histórico anterior. Tarefas concluídas retornam à primeira coluna; sprints concluídas vão para o Backlog.

Esta fase adiciona a migration incremental `2026_11_30_000001_create_board_views_table.php`; execute `php artisan migrate --force` no ambiente da API antes de usar visualizações salvas. O entrypoint Docker já executa migrations ao iniciar. Preserve os volumes e não use `migrate:fresh` para atualizar um banco existente.

Contratos e exemplos: `api/docs/swagger/api.yaml` e `api/requests/10-board-productivity.http`. Testes do frontend: `cd app`, `npm test` e `npm run build`; API: em `api`, `php vendor/bin/phpunit tests/Feature` com o ambiente de testes em SQLite.

### FlowTree 2.0 — primeira entrega (`Flow-2.0`)

- Layout claro com navegação por projetos, favoritos locais por usuário e tema escuro.
- Abas Tabela, Kanban e Métricas no mesmo projeto; filtros compartilhados e escopo por sprint.
- Tabela agrupada por sprint/backlog com edição de título, responsável, status, prioridade, prazo e etiquetas usando a API existente.
- Ordenação visual e escolha de campos da tabela. Visualização, ordenação e campos visíveis são lembrados por usuário/projeto neste navegador.
- Painel lateral de tarefa com detalhes, comentários, anexos e atividade; a navegação entre projetos por notificação recarrega o quadro correto.
- No celular, filtros adicionais ficam no botão **Filtros**. No Kanban, arrastar fica desativado enquanto há filtros de cards ou ordenação diferente da ordem do quadro.

Não são necessárias novas migrations para esta entrega. O status da tabela corresponde à coluna do Kanban.

Verificação do frontend (Node 22.18+): `cd app`, `npm ci`, `npm test` e `npm run build`.
Os testes verificam busca, combinação de filtros, ordenação sem mutar o quadro e destinos de navegação por permissão.

| Caminho                | Papel                                                         |
|------------------------|---------------------------------------------------------------|
| `lib/api.ts`           | axios + Bearer JWT + refresh automático + `X-Socket-ID`       |
| `lib/echo.ts`          | Echo/Reverb (mesma origem, `/app`) com auth via `/broadcasting/auth` |
| `stores/`              | Pinia: auth, meta (flags/prioridades), notifications, toast   |
| `router/index.ts`      | Rotas + guard de auth e de módulo                             |
| `config/navigation.ts` | Menu lateral por módulo (fonte única)                         |
| `views/`               | Login, Projetos, Board, Usuários, Configurações, Perfil       |
| `components/`          | Layout, CardCard, CardModal, SprintManagerModal, MetricsModal…|

Build de produção: `cd app && npm run build` (roda `vue-tsc` + `vite build`).

## Deploy

`deploy.sh` (usado pelo workflow `.github/workflows/production.yml` no push para `production`):
instala vendor no host, `docker compose up -d --build`, migra e otimiza.

O seed roda sozinho na primeira subida (banco sem usuários). Para forçar:

```bash
./deploy.sh --seed    # db:seed de novo (idempotente: não duplica dados)
./deploy.sh --fresh   # APAGA o banco e recria tudo (migrate:fresh --seed)
```
