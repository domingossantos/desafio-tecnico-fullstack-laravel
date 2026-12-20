# Design System — Reembolsos

Padrão visual da aplicação **Solicitação e Processamento de Reembolsos**. Stack: Laravel 12 + Inertia 2 + React 19 + TypeScript + Tailwind CSS 4 (CSS-first) + shadcn/ui (`new-york`, base `neutral`) + lucide-react. Este documento é a referência versionada; a spec local `.design/DESIGN_SYSTEM_SPEC.md` (não versionada) e o conceito `.design/concept.html` serviram de contrato visual durante a implementação.

> **Tema padrão: dark.** A aplicação inicia em `dark` quando não há preferência salva, independentemente de `prefers-color-scheme`. O usuário pode alternar em **Settings → Appearance** entre `Light`, `Dark` e `System` (opção secundária). O cookie `appearance` é a fonte prioritária compartilhada com o Blade pelo middleware `HandleAppearance` e com o Inertia (`appearance` via `HandleInertiaRequests` → `setServerAppearance`); `localStorage` atua como fallback quando o cookie está ausente/inválido e para sincronização entre abas pelo evento `storage`. O snapshot SSR é determinístico e independente de `window` (`system`→`dark` no servidor/hidratação).

## 1. Tokens

Arquivo: `resources/css/app.css`. Os valores de cor usam **oklch**; hex existem apenas em comentários de referência. Os tokens do shadcn foram preservados e complementados.

### Light (`:root`) e dark (`.dark`)

| Papel | Tokens |
| --- | --- |
| Superfícies | `--background`, `--foreground`, `--card`, `--card-foreground`, `--popover`, `--popover-foreground` |
| Ação/identidade | `--primary`, `--primary-hover`, `--primary-foreground`, `--primary-soft`, `--primary-soft-foreground` |
| Neutros | `--secondary`, `--secondary-foreground`, `--muted`, `--muted-foreground`, `--accent`, `--accent-foreground`, `--border`, `--input`, `--ring`, `--dot-draft` |
| Erro/reprovação | `--destructive`, `--destructive-hover`, `--destructive-foreground`, `--destructive-soft`, `--destructive-soft-foreground`, `--destructive-border` |
| Sucesso | `--success`, `--success-foreground`, `--success-soft`, `--success-soft-foreground`, `--success-border` |
| Atenção | `--warning`, `--warning-foreground`, `--warning-soft`, `--warning-soft-foreground`, `--warning-border` |
| Informação | `--info`, `--info-foreground`, `--info-soft`, `--info-soft-foreground`, `--info-border` |
| Gráficos | `--chart-1` … `--chart-5` |
| Sidebar (sempre petróleo escura no light) | `--sidebar`, `--sidebar-foreground`, `--sidebar-muted`, `--sidebar-primary`, `--sidebar-primary-foreground`, `--sidebar-accent`, `--sidebar-accent-foreground`, `--sidebar-border`, `--sidebar-ring` |
| Forma | `--radius: 0.875rem` |

### Tokens extras no `@theme`

Mapeiam os tokens acima para classes Tailwind: `--color-primary-hover`, `--color-primary-soft`, `--color-primary-soft-foreground`, `--color-destructive-hover`, `--color-destructive-soft`, `--color-destructive-soft-foreground`, `--color-destructive-border`, `--color-success*`, `--color-warning*`, `--color-info*`, `--color-sidebar-muted`, raios `--radius-sm/md/lg/xl` (10/12/14/16 px) e sombras `--shadow-card` (cards/painéis) e `--shadow-pop` (popovers/diálogos/sheets).

```tsx
// superfícies e ação
<div className="rounded-xl border border-border bg-card text-card-foreground shadow-card" />
<Button>Salvar</Button> {/* bg-primary hover:bg-primary-hover */}

// estados semânticos (sempre com texto/ícone, nunca só cor)
<span className="border-success-border bg-success-soft text-success-soft-foreground">Aprovada</span>
<div className="rounded-xl border border-warning-border bg-warning-soft p-3 text-warning-soft-foreground">...</div>
```

Regra: **não usar hex, `bg-white`, `text-black` ou escalas `neutral-*`/`red-*`/`green-*` fixas em componentes**. Use tokens semânticos; quando faltar um papel, crie o token em `:root`/`.dark` e mapeie no `@theme` no mesmo commit. A única exceção visual é o fundo branco do QR code do 2FA (com filtro de inversão no dark) e o `welcome.tsx` do starter kit, mantido como limitação.

### Tema e `color-scheme`

- `resources/views/app.blade.php` aplica `class="dark"` por padrão (`$appearance ?? 'dark'`), define `<meta name="color-scheme">` e background inline para evitar flash.
- `resources/js/hooks/use-appearance.tsx` usa `dark` como fallback/inicial, prioriza o cookie `appearance` válido (fonte compartilhada com o servidor) e usa `localStorage` como fallback quando o cookie está ausente/inválido (ignorando cookie malformado sem lançar erro; a escrita em localStorage e o evento `storage` continuam para sincronização entre abas), sincroniza `document.documentElement.style.colorScheme` e o `<meta name="color-scheme">` existente (`light`/`dark`/`light dark` para `system`) a cada `applyTheme`, inclusive no toggle client-side, e escuta `change` do `prefers-color-scheme`; `handleSystemThemeChange` só aplica/notifica quando o tema é `system`. O snapshot SSR é determinístico e não depende de `window`/`matchMedia` (`createServerSnapshot`: `light`→`light`, `dark`/`system`→`dark`), atualizado por `setServerAppearance(value)` (valida com `parseAppearance`, fallback `dark`) a partir da prop `appearance` compartilhada por `HandleInertiaRequests`; em `app.tsx` é definido antes do render e em `ssr.tsx` imediatamente antes do `renderToString` síncrono para evitar corrida entre requisições. Os listeners são limpos a cada inicialização/reset (sem vazamento entre execuções de teste).
- `resources/css/app.css` define `color-scheme` em `html`/`html.dark`; o painel de marca do auth usa a utility `auth-brand-panel` com gradiente radial via `color-mix(in oklab, var(--sidebar), ...)` em `background-image` (sem hex) e `background-color: var(--sidebar)` como fallback real para navegadores sem `color-mix()`.
- `resources/views/app.blade.php` normaliza `$appearance` no topo (`light|dark|system`, lendo o cookie `appearance` quando não compartilhado e caindo em `dark`) e usa a mesma variável no `<html>`, no meta `color-scheme` e no script inline, evitando FOUC/divergência no primeiro paint inclusive na página de erro.
- Limitação conhecida de SSR: com tema `system`, `resolvedAppearance` resolve deterministicamente como `dark` no servidor/hidratação (o servidor não conhece `prefers-color-scheme`); o cliente aplica o valor real após hidratar e o HTML/CSS inicial continua usando o script inline do Blade. O impacto fica restrito a componentes SSR que dependam de `resolvedAppearance`.

## 2. Tipografia e números

- Família: **Instrument Sans** 400/500/600 (carregada no Blade); não usar 700+. Títulos com tracking negativo; eyebrows em caixa alta com tracking positivo.
- Títulos: `PageHeader` h1 24 px mobile / 28 px desktop; `SectionCard`/`CardTitle` 15.5–16 px; `Heading` default `text-xl` no mobile e `md:text-2xl` no desktop, variante `small` `text-base leading-snug`, descrição `text-sm`; corpo 14 px; small 12.5–13 px; helper 11.5–12 px; eyebrow 11 px.
- Valores monetários: use sempre `MoneyText` (valida centavos inteiros com `Number.isInteger` → `Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' })`; valores fracionários ou não finitos como `NaN`/`±Infinity` renderizam `—`), com `tabular-nums` e `whitespace-nowrap`. Nunca use `float` nem formate moeda manualmente.

## 3. Componentes reutilizáveis (`resources/js/components/`)

Todos são primitives visuais, sem API, Inertia de negócio ou regras de domínio.

| Componente | Props principais | Variantes / estados |
| --- | --- | --- |
| `BrandMark` (`brand-mark.tsx`) | `size?: 'sm' \| 'md' \| 'lg'`, `tone?: 'default' \| 'mint' \| 'inverse'`, `label?`, `className?` (e `HTMLAttributes<HTMLSpanElement>` sem `children`/`aria-label`/`aria-hidden`) | Receipt + check SVG inline; raios por token (`sm`→`rounded-sm`, `md`→`rounded-md`, `lg`→`rounded-lg`); tons `default`/`mint`/`inverse` (`inverse` usa `bg-primary-foreground text-primary` para contraste real nos dois temas); `aria-hidden` sem `label`; `ReceiptCheckIcon` exportado para ilustração com `aria-hidden="true"`/`focusable="false"` fixos e não sobrescrevíveis (props omite `aria-hidden`/`focusable`/`viewBox`/`fill`/`stroke`/`xmlns` e é espalhada antes dos atributos fixos; `className` e `strokeWidth` seguem personalizáveis). Consumidores usam `label` para nome acessível, sem sobrescrever `aria-label`/`aria-hidden`. `AppLogo`/`AppLogoIcon` usam a marca e o wordmark “Reembolsos”; `AppLogo` passa `label="Reembolsos"` (marca com `role="img"`/`aria-label`, wordmark com `aria-hidden="true"` para evitar duplicação) e, no estado `collapsible="icon"` da sidebar, oculta o wordmark e reduz a marca para 32 px (`size-8!`). |
| `PageHeader` (`page-header.tsx`) | `eyebrow?`, `title`, `description?`, `actions?`, `back?: { href, label }`, `meta?` | Empilha no mobile; `<h1>` único da página; `back` com seta. |
| `SectionCard` (`section-card.tsx`) | `title?`, `description?`, `icon?`, `action?`, `footer?`, `contentClassName?` | Card 16 px com cabeçalho `h2`, corpo e rodapé separados por borda. |
| `StatCard` (`stat-card.tsx`) | `label`, `value`, `hint?`, `icon`, `tone?`, `valueTone?` | Tons `neutral/primary/success/warning/info/destructive`; valor 25 px tabular. |
| `StatusBadge` (`status-badge.tsx`) | `status: RequestStatus`, `label?` | RF05: `draft`→Rascunho, `pending`→Aguardando processamento, `processing`→Processando (dot pulsante, respeita reduced motion), `processed`→Processada, `failed`→Falha. Valor inesperado em runtime cai no fallback `draft`. Pill 26 px com dot 6 px + texto. |
| `ExpenseVerdictBadge` (`status-badge.tsx`) | `result: 'approved' \| 'rejected'`, `label?` | Aprovada (CircleCheck, tokens success) / Reprovada (CircleX, tokens destructive); valor inesperado em runtime cai no fallback `rejected`; pill 24 px. |
| `EmptyState` (`empty-state.tsx`) | `icon`, `title`, `description?`, `action?`, `secondaryAction?`, `tone?`, `headingLevel?: 'h2' \| 'h3'` | Tile 48 px `primary-soft`/`muted`; centralizado; ações empilham no mobile. |
| `StepIndicator` (`step-indicator.tsx`) | `steps: { label, description? }[]`, `current` (1-based), `variant?: 'horizontal' \| 'compact'` | `<nav aria-label="Etapas">` + `<ol role="list">`; `aria-current="step"`; concluído com check, atual com anel; compacto com barras + “Etapa X de Y” e apenas o rótulo da etapa atual em `<span aria-current="step">`; `current` é arredondado para inteiro (`Math.round`) antes do clamp e valor não finito (`NaN`) cai no primeiro passo. |
| `MoneyText` (`money-text.tsx`) | `valueCents: number`, `size?: 'sm' \| 'md' \| 'lg' \| 'xl' \| 'display'`, `tone?`, `as?` | BRL pt-BR, tabular, nowrap; valida centavos inteiros (`Number.isInteger`) e renderiza `—` para valores fracionários ou não finitos (`NaN`/`±Infinity`); `xl` 25 px, `display` 32–36 px. |
| `PollingIndicator` (`polling-indicator.tsx`) | `active?`, `label?`, `updatedLabel?` | Dot pulsante 7 px + texto discreto; inativo retorna `null` ou mostra `updatedLabel`. `updatedLabel` é uma região `role="status"`/`aria-live="polite"` (`aria-atomic`). |
| `ErrorPage` (`error-page.tsx`) | `code: 403\|404\|419\|500\|503`, `title`, `description`, `icon?`, `tone?`, `primaryAction?`, `secondaryAction?`, `footnote?` | Layout cheio com marca, pill `Erro NNN`, tile tonalizado, código 60 px, ações responsivas; inclui skip link “Pular para o conteúdo principal” como primeiro elemento focável (`href="#main-content"`) e `<main id="main-content" tabIndex={-1}>`. Ação é união mutuamente exclusiva: `{ href, icon? }` ou `{ onClick, icon? }`. |

## 4. Primitives shadcn (`resources/js/components/ui/`)

Ajustes visuais principais: `button` (40/36/44 px, raio 12, variantes `default/destructive/outline/secondary/soft/ghost/link`, foco ring 3 px, alturas 44 px em mobile inclusive `size="sm"` e nav de Settings), `input`/`select`/`textarea` (42 px desktop, 44 px mobile, foco 3 px, estados `aria-invalid`/`disabled`), `label` (13 px 600), `card` (`rounded-xl`, `shadow-card`), `badge` (pill + variantes `success/warning/info`), `alert` (`default/info/warning/success/destructive` com fundo soft e descrição herdando `text-current`; `role="alert"` por padrão em qualquer variante, aceitando `role` explícito como `role="status"` para mensagens passivas; gutter horizontal `has-[>svg]:gap-x-2.5` só quando há ícone), `skeleton` (`bg-muted`, pulse desativado em reduced motion, `aria-hidden`), `dialog`/`sheet`/`dropdown-menu`/`select` (`shadow-pop`, `rounded-xl`, overlay `bg-foreground/40 dark:bg-black/60`; botões de fechar com alvo de 44 px no mobile — `size-11 md:size-8` no dialog e `size-11 md:size-9` no sheet; itens de menu/select destacam com `focus` e `data-[highlighted]` usando tokens `accent`/`accent-foreground`), `sidebar` (tokens, itens `h-10`/`h-9` no desktop e `max-sm:h-11` — 44 px — no mobile, ativo com barra interna mint e `aria-current="page"`; no modo `collapsible="icon"` os labels, nome/e-mail e chevron ficam ocultos com ícone/avatar 32 px centralizados e tooltips), `spinner` (LoaderCircle, respeita reduced motion), `checkbox`/`breadcrumb` (tokens/foco; `breadcrumb` formatado com aspas simples, ponto e vírgula e quebra de linha na classe longa). `input-error` usa tokens destructive + ícone e omite `children` do tipo; `password-input` tem botão de olho focável por teclado, área 44 px no mobile, `aria-label` estável, `aria-pressed` e foco visível (`ring-ring/50`).

## 5. Receitas de layout

- **Shell autenticado (`AppLayout` → `AppSidebarLayout`)**: `AppShell` + `AppSidebar` (petróleo escuro sempre, `collapsible="icon"`, vira `Sheet` no mobile; no estado colapsado o `AppLogo` mantém apenas a marca em 32 px e oculta o wordmark/`gap`, e os labels de navegação/recursos, nome/e-mail e chevron do `NavUser` também usam `group-data-[collapsible=icon]:hidden`, mantendo ícones/avatar 32 px centralizados com tooltips; os links do `SidebarMenuButton` têm 44 px no mobile via `max-sm:h-11`; o menu mobile marca o item ativo com `aria-current="page"` e `bg-sidebar-accent font-semibold text-sidebar-accent-foreground`; ao fechar o Sheet mobile o foco retorna ao elemento que abriu, capturado em ref, com fallback para `[data-slot="sidebar-trigger"]`) + `AppSidebarHeader` (topbar 64 px, borda `--border`, breadcrumbs) + conteúdo em `--background` com `max-width: 1120px`, padding 16 px mobile / 32 px desktop. Skip link “Skip to main content” leva a `#main-content`.
- **Auth (`AuthLayout` → `auth-split-layout.tsx`)**: grid 46/54 em `lg+` com painel de marca petróleo contendo apenas watermark `ReceiptCheckIcon`, `BrandMark` mint e o wordmark “Reembolsos” (sem copy promocional, afirmações de funcionalidades, ano ou rodapé) e card de formulário `max-w-[400px]` à direita; no mobile vira faixa de marca compacta no topo (watermark + marca/wordmark) + card em coluna única. `title`/`description` existentes continuam vindo das páginas. No login, o link “Forgot password?” vem depois de `PasswordInput`/`InputError` no DOM, alinhado à direita abaixo do campo (`justify-self-end text-sm`), preservando a ordem natural de Tab (e-mail → senha → toggle → link → remember → botão). Apenas `auth-split-layout.tsx` permanece em `layouts/auth`; `auth-simple-layout.tsx` e `auth-card-layout.tsx` não tinham consumidores e foram removidos.
- **Dashboard**: `PageHeader` + `SectionCard` + `EmptyState` neutro com copy pt-BR (“Nada por aqui ainda” / “Os dados do painel aparecerão aqui quando estiverem disponíveis.”); sem placeholders quadriculados e sem dados inventados.
- **Settings**: `SettingsLayout` com heading, nav lateral (`aria-label="Settings"`, ativo em `bg-primary-soft`) e seções em `SectionCard`; `AppearanceTabs` com botões Light/Dark/System de alvo 44 px no mobile (`h-11 md:h-9`); formulários e textos preservados.
- **Erros**: `ErrorPage` (sem rotas próprias) é usado por `resources/js/pages/error.tsx`; `bootstrap/app.php` (`withExceptions` → `respond`) renderiza a página Inertia `error` (pt-BR, dark padrão) com o status correto para 403/404/419/500/503 em requisições HTML/Inertia. O handler valida o cookie `appearance` (`light|dark|system`, fallback `dark`), compartilha `appearance` via `View::share` e nas props Inertia da página de erro para o primeiro paint (`<html>`, meta `color-scheme` e script inline coerentes), e preserva da resposta original os cabeçalhos relevantes `Retry-After`, `Allow`, `Vary`, `Cache-Control`, `Content-Language`, `X-Frame-Options`, `Content-Security-Policy`, `X-Content-Type-Options`, `Referrer-Policy` e `Permissions-Policy` (sem copiar cabeçalhos de corpo). Requisições `X-Inertia` para 500/503 recebem payload JSON da página `error` com `X-Inertia: true` e status correto; requisições JSON/API e erros de validação (422) mantêm a resposta padrão do Laravel. Em ambiente local com `APP_DEBUG=true`, o 500 preserva a resposta de debug do Laravel (não a página Inertia `error`).

## 6. Acessibilidade

- Contraste AA nos pares documentados; foco visível `focus-visible:ring-[3px] focus-visible:ring-ring/50` em todos os interativos, com `focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring` em controles de texto/links quando aplicável e fallback reforçado em `forced-colors: active` (`:is(...):focus-visible` com `outline: 2px solid Highlight !important` e `outline-offset: 2px`).
- Semântica: um `<h1>` por página; `header`/`main`/`nav`/`footer`; `nav` com `aria-label`; tabelas com `th`/`scope`; botões de ícone com `aria-label` ou `sr-only`; ícones decorativos com `aria-hidden="true"`.
- Formulários: `<label htmlFor>` visível, `aria-invalid` + `aria-describedby` ligando `InputError`, foco no primeiro campo inválido no erro, botão de envio com `disabled`/`aria-busy` e spinner.
- Status nunca depende só de cor: pill com dot + label textual; `processing` pulsa suavemente e para com `prefers-reduced-motion`.
- `Alert` tem `role="alert"` por padrão em qualquer variante e aceita `role` explícito via props — use `role="status"` para mensagens passivas (`info`/`success`/`warning`).
- Polling não anuncia cada fetch; o `PollingIndicator` expõe `updatedLabel` em região `role="status"`/`aria-live="polite"` e o consumidor deve atualizá-lo somente quando houver mudança real de situação, pausando com `document.hidden`.
- Diálogos/gavetas via Radix mantêm foco preso, Esc e título/descrição (inclusive `sr-only`).
- Movimento: `motion-reduce:animate-none` em spinner/skeleton/status; animações decorativas não são obrigatórias. Overlays e skeletons são marcados de forma apropriada (`aria-hidden` em placeholders).
- `welcome.tsx` do starter kit não foi reescrito (muitas cores inline na ilustração); permanece como limitação visual documentada.

## 7. Responsividade

Breakpoints padrão Tailwind (`sm` 640, `md` 768, `lg` 1024, `xl` 1280). Mobile-first: sidebar fixa só em `lg+` (gaveta abaixo), padding 16 px, botões/inputs com alvo de toque de 44 px, grids de indicadores 2 colunas em telas pequenas, tabelas de listagem futuras viram cards abaixo de `md`, stepper horizontal troca para variante compacta. Use unidades dinâmicas (`svh`/`dvh`) em layouts de viewport e nunca force zoom desabilitado (`viewport` sem `maximum-scale`).

## 8. Como estender

1. Verifique se um token existente resolve; evite cores/medidas mágicas.
2. Se criar token: defina em `:root` e `.dark` (oklch), mapeie no `@theme` (`--color-*`) e documente aqui.
3. Prefira compor `PageHeader`, `SectionCard`, `StatCard`, `StatusBadge`, `EmptyState`, `MoneyText`, `StepIndicator` em vez de repetir markup de card/título.
4. Componentes visuais não importam controllers/rotas de negócio nem fazem cálculo; dados e ações chegam por props.
5. Rode `npm run test:unit`, `npm run types:check`, `npm run lint:check`, `npm run format:check`, `npm run build`, `php artisan test` e `vendor/bin/pint --test`. Para HTML/CSS, consulte os guias Modern Web Guidance aplicáveis (formulários, semântica, cor/dark mode, foco, responsividade, motion, loading) e valide light/dark + 390 px.

## 9. Testes de frontend

A infraestrutura usa **Vitest 5 + Testing Library (`@testing-library/react`, `@testing-library/jest-dom`, `@testing-library/user-event`) + jsdom**, com `globals: false` (imports explícitos de `vitest`). A configuração fica em `vitest.config.ts`, com o mesmo alias `@` → `resources/js` do `vite.config.ts`/`tsconfig.json` e o plugin `wayfinder({ formVariants: true })` para gerar `resources/js/routes`/`actions`/`wayfinder` também em checkout limpo sem depender de build anterior. O setup global em `resources/js/test/setup.ts` registra os matchers do jest-dom, limpa o DOM entre testes, limpa `localStorage`/cookies/estado de tema e define mocks determinísticos de `matchMedia` (estado e listeners por query string; `mockMatchMedia(matches)` aplica o valor padrão apenas a `(prefers-color-scheme: dark)` e demais queries retornam `false` salvo estado explícito; `setSystemPrefersDark` afeta apenas `(prefers-color-scheme: dark)`), `ResizeObserver`, `IntersectionObserver` e `scrollIntoView`.

```bash
npm run test:unit        # execução única (usada também no CI)
npm run test:unit:watch  # modo watch para desenvolvimento
```

Cobertura atual (sem rede/servidor e sem snapshots):

- `resources/js/components/__tests__/brand.test.tsx` — `BrandMark`, `ReceiptCheckIcon`, `AppLogo` e `AppLogoIcon` (SVG decorativo com `aria-hidden`, wordmark “Reembolsos”, tamanhos e tons, `AppLogo` com marca `role="img"`/`aria-label="Reembolsos"`, wrapper do wordmark `aria-hidden="true"` e classes de colapso: marca `size-8!` e wordmark oculto em `group-data-[collapsible=icon]`).
- `resources/js/components/__tests__/money-text.test.tsx` — `MoneyText` formatando centavos inteiros em pt-BR BRL (incluindo negativos e borda R$ 500,00 × R$ 500,01), valor fracionário (`19.99`) → `—`, valores não finitos (`NaN`/`±Infinity`) → `—`, `tabular-nums`/`whitespace-nowrap` e variantes.
- `resources/js/components/__tests__/status-badge.test.tsx` — os cinco status do RF05 (`draft`→Rascunho, `pending`→Aguardando processamento, `processing`→Processando, `processed`→Processada, `failed`→Falha), `ExpenseVerdictBadge` (`Aprovada`/`Reprovada`), fallback sem crash para valores inesperados em runtime (`draft`/`rejected`) e garantia de que o dot/ícone decorativo é `aria-hidden` e o texto carrega o estado.
- `resources/js/components/__tests__/step-indicator.test.tsx` — `StepIndicator` horizontal (3 passos, `<ol role="list">`, `aria-current="step"`, concluído/atual/futuro, limites de `current`, `current={1.5}` arredondado para o passo 2, `current={NaN}` tratado como primeiro passo, lista vazia retorna nulo) e variante compacta mobile (`Etapa 1 de 3` + `Despesas` com `aria-current="step"` em `NaN`; `Etapa 2 de 3` + `Revisão` em `1.5`).
- `resources/js/components/__tests__/layout-components.test.tsx` — `PageHeader`, `SectionCard`, `StatCard`, `EmptyState` (incluindo `headingLevel` configurável) e `PollingIndicator` (incluindo região `role="status"`/`aria-live="polite"`).
- `resources/js/components/__tests__/password-input.test.tsx` — toggle de visibilidade com nome acessível estável, `aria-pressed` e troca do `type` do input.
- `resources/js/components/__tests__/error-page.test.tsx` — `ErrorPage` para 403/404/419/500/503, skip link `href="#main-content"` com alvo `<main id="main-content" tabIndex="-1">`, marca, ações por `href`/callback e rodapé.
- `resources/js/components/__tests__/primitives.test.tsx` — smoke de `Button`, `Input`/`Label` e `Alert` (`role="status"` explícito em `success`, `role="alert"` padrão em `success`/`destructive`/default, variantes, `disabled`, `aria-invalid`).
- `resources/js/components/__tests__/appearance-tabs.test.tsx` e `resources/js/components/__tests__/appearance-page.test.tsx` — `AppearanceTabs` e página `settings/appearance` com opções Light/Dark/System, `aria-pressed` e troca de tema (layouts/`Head` do Inertia mockados, sem servidor).
- `resources/js/hooks/__tests__/use-appearance.test.tsx` — regressão do tema padrão: sem preferência salva inicia em `dark` mesmo com `prefers-color-scheme: light`; preferência salva em `light` via cookie é respeitada; `localStorage` sem cookie funciona como fallback (`light`); cookie tem precedência sobre localStorage divergente; cookie malformado sem localStorage cai no fallback `dark` sem lançar erro; `mockMatchMedia(true)` mantém `(max-width: 767px)` em `false`; mudança de `prefers-color-scheme` no modo `system` atualiza o tema sem afetar outras media queries; `updateAppearance` alterna dark/light/system atualizando classe `dark`, `colorScheme`, meta `color-scheme`, localStorage, cookie e re-render; teste com `renderToString` e componente sonda cobre o snapshot SSR determinístico via `setServerAppearance` (`system`→`system:dark` com `matchMedia(false)`, `light`→`light:light`, valor inválido→`dark:dark`).

O teste de ponta a ponta em navegador real (Pest Browser, 4–5 fluxos só Chromium) não faz parte desta camada visual e será adicionado nas issues de telas de reembolso, junto dos fluxos de wizard, listagem e detalhes. O workflow `.github/workflows/tests.yml` fixa Node `22.22.2` (compatível com os `engines` de `jsdom`/`vitest` do lockfile) e executa `npm run test:unit` após `npm ci` e `npm run build`, além de `npm run types:check`, `npm run build`, Pint e `php artisan test`.
