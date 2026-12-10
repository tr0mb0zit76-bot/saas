# Cursor handoff — Traklo Pro SaaS

**Обновлено:** 2026-12-10 (Europe/Samara) · **Фаза:** Phase 4 + finance + multi-leg + showcase + Orientum OData · **Checkout:** `C:\OSPanel\home\saas\saas.local` · **Repo:** `tr0mb0zit76-bot/saas` · **Prod tip (live):** `83dd72d` (`DEPLOY_OK`, Russian validation) · **Prod domain:** traklo.pro

**Prod tip lineage:** uu-widget ancestry → … → user-count `3172233` → Orientum `f57c726` → staff/margin `86bd8fa` → showcase rebase `d9abd4d` → **Russian validation `83dd72d`**.

**Prod Orientum seed check (2026-12-06):** scripts=15, bp=2, book=9, packs class A + demo scripts + AA BP, verification=true. **AA never in Traklo/Orientum** (Avtoaliyans scrubbed from showcase seed/tests).

## Current — midday ОТДАТЬ session (2026-12-10)

### Decisions
- **VTB IBK** sync parked; cash canon = bank statement **xlsx** import (not IBK API).
- Orientum 1C OData: EntitySets published (~1736); tenant connector `one_c_bp` bound on orientum (process env / no Avtoaliyans `.env` bleed). OData HTTP+Basic only; never invent data. **AA never in Traklo/Orientum.**
- **Разнос / Наличные** live under График оплат (cashflow tabs), not separate top URLs.
- Lead multi-leg: Option A performers JSON + per-leg currency/payment_form; precalc dual offer.
- Platform admin user count uses `User::crmStaff()` (excludes `is_external`); Orientum column **5**.
- Motivation staff pickers: company staff only (`CompanyStaffDirectory` / crmStaff), exclude counterparty `is_external` employees.
- Margin share «Бонус %» = `salary_coefficients.bonus_percent`; default manager margin % is a **configurable KPI setting** in UI (not hardcode-only).
- Validation messages: Russian via `lang/ru/validation.php` (e.g. «исходный файл»).
- Showcase: seed demo + real CRM Playwright shots; Avtoaliyans scrubbed from Traklo showcase seed/tests.
- HiveMind SQLite stays **off** Yandex Disk (`%LOCALAPPDATA%\HiveMind\Exchange\vault.db`); tools via `Exchange/for_note/tools/`. Do **not** copy `vault.db` to Exchange; do **not** destructively clean HiveMind sqlite.
- Deploy tip must keep uu-widget ancestry; prefer rollback+rebase over fragile tip without that base.
- Never put passwords in reports.
- ОТДАТЬ required for Exchange/local context; Cloud+2 Machines ≠ local HiveMind/docs sync.

### Open PR stack (do not merge unless asked)
| PR | What |
| --- | --- |
| #23 | УУ widget dashboard strip + layout |
| #24 | Finance module redesign slice1: cashflow IA tabs, gear, KPI matrix |
| #25 | OPEX UX + expand fix |
| #27 | Create-lead wrong “closed” banner: gate/clear flash `lead_follow_up` |
| #28 | Lead multi-leg routes + finances → order |
| #30 | Showcase coming-soon cleared |
| #31 | Admin platform user count: crmStaff not externals (tip `3172233`) |
| #32 | Showcase demo seeder + sparse real CRM shots; Avtoaliyans purge (tip `d9abd4d`) |
| #33 | Orientum 1C OData bind path (tip `f57c726`) |
| #34 | Motivation company staff filter + margin KPI UI (tip `86bd8fa`) |
| #35 | Russian validation messages (tip `83dd72d`) |

Stack order when merging: **#23 УУ → #24 finance → #25 OPEX → #27 create-lead → #28 multi-leg → #30 showcase → #31 user-count → #32 showcase demo shots → #33 Orientum OData → #34 staff/margin → #35 Russian validation**.

Earlier shipped (integrate lineage): **#18** VTB xlsx · **#19** Разнести готовые · **#20** sidebar persist · **#21** AI UX bad key · **#22** CRM 500 / prod `.env` www-root.

Cashflow IA tabs order: **контроль → график → разнос → инструменты**.

### Shipped / in flight since evening ОТДАТЬ (2026-12-09)
- Admin platform user count: crmStaff (PR #31, tip `3172233`) — already in prior handoff
- Showcase demo seeder + sparse real CRM screenshots; Avtoaliyans purge (PR #32, tip after rebase `d9abd4d`)
- Orientum 1C OData bind path in saas + connector live (PR #33, tip `f57c726`)
- Motivation company staff filter + margin fallback KPI UI (PR #34, tip `86bd8fa`)
- Russian validation messages (PR #35, tip `83dd72d` `DEPLOY_OK`)

### Open / next
1. Merge stack **#23–#35** when user asks (do not merge unprompted).
2. Confirm UI: showcase shots, Motivation pickers, RU validation «исходный файл».
3. Finance **slice2** (week/Δ/drill/freshness) — **not started** (PC Finance worker may be offline).
4. Optional: OData ЭПД naming cleanup.
5. Laptop MCP: set `HIVEMIND_DB_PATH` if not done.
6. Home PC **ЗАБРАТЬ** after this ОТДАТЬ (wait Yandex sync).

### Home PC ЗАБРАТЬ checklist
1. Wait for Yandex Disk sync of `Exchange/saas/` and `Exchange/for_note/tools/`.
2. `cd` saas checkout → `git pull` (or fetch handoff branch).
3. `pwsh -File scripts/sync-docs-to-yandex.ps1 -ExchangeRoot "<Exchange>"`
4. Read `docs/sync/Cursor-handoff-latest.md` (this file) first.
5. HiveMind (if used): `sync-hivemind-launcher-to-local.ps1` → `HIVEMIND_DB_PATH` → reload MCP.

### Project store refs
- Store: `/cursor/stores/bc-912c4ae1-fba0-4667-a633-d170412bfdc8/`
- Multi-leg arch: `docs/lead-multi-leg-architecture.md`
- Finance plan: `docs/traklo-finance-module-plan.md`
- VTB decision: `docs/traklo-vtb-sync-decision.md`

---

## Prior Latest — evening ОТДАТЬ (2026-12-09)

**Обновлено then:** 2026-12-09 (Europe/Samara) · **Prod tip then:** `3172233` (user-count, `DEPLOY_OK`) · **Checkout:** `C:\OSPanel\home\saas\saas.local`

**Tip lineage then:** uu-widget → multi-leg `c95dace` → showcase `ff782bb` → user-count `3172233`.

### Decisions (then)
- VTB IBK parked; cash canon = xlsx import.
- OData empty until 1C EntitySets; HTTP+Basic OK for Orientum wman.
- Разнос / Наличные under cashflow tabs.
- Lead multi-leg Option A performers JSON + per-leg currency/payment_form.
- Platform user count = `User::crmStaff()`; Orientum **5** not 10.
- HiveMind sqlite off Yandex; no `vault.db` in Exchange.
- Deploy tip must keep uu-widget ancestry; no passwords in reports.

### Open PR stack (then)
#23 УУ → #24 finance → #25 OPEX → #27 create-lead banner → #28 multi-leg → #30 showcase → #31 user-count.

### Shipped then
PRs #18–#22, #23–#25, #27, #28 (`c95dace`), #30 (`ff782bb`), #31 (`3172233`).

### Open / next then
Merge #23–#31 when asked; finance slice2; Orientum OData wait; Home PC ЗАБРАТЬ.

---

## Module defaults: скрипты / тренажёр / BP / книга (2026-12-06)

**Проблема:** в «Скриптах» empty-state подсказывал `php artisan db:seed --class=SalesScriptsDemoSeeder` — тенант-админ это выполнить не может.

**Решение:**
- `TenantModuleDefaultsInstaller` + вызов из `TenantProvisioner::provision`
- Pro/Enterprise (`sales_scripts` / `sales_trainer`): демо-скрипты AA (включая графы тренажёра)
- Все тенанты: воронки `transport-intake` + `contract-signing` + playbooks
- Orientum (slug): class A — полная книга (`crm-user-guide` + `admin-guide` + `sales-playbook`) + verification ON + модули выше
- Tip в `SalesScripts/Index.vue` убран
- Unique → `(tenant_id, key|code|slug)` для reaction/capture/BP; `TenantContext::runAs` сбрасывает sticky bypass
- Migrations `2026_12_06_180000`…`180200`; tests `TenantModuleDefaultsInstallerTest`

**Smoke после deploy:** `orientum.traklo.pro` → Скрипты (не пусто), БП в настройках, Книга (3 пакета), тренажёр видит published versions.

## ECC / Replica (знания на ноутбук)

| Цель | Skill |
| --- | --- |
| Clean-room клон продукта с публичных экранов | **replica** → `replica-recon` → architect → design → build → … |
| Бинарный/CLI RE (PE, asar, SQLite, бандлы) | **leanrea** (ECC) — не Replica |
| Что есть в ECC / какой skill взять | **ecc-guide** (читать каталог с диска, не из памяти) |

Артефакты Replica живут в `replica/` проекта. Не путать с v5→SaaS миграцией (`saas-migration-orchestrator`).

Vault: `Exchange/saas/Cursor-handoff-latest.md` + заметка `Exchange/saas/ECC-Replica-notes.md`.

## Меню «Помощник руководителя» (2026-11-30)

Новый раздел сайдбара + область видимости `executive_assistant` (дети: `disposition`, `pipeline`, `company_planning`, `sales_assistant_book_analytics`). Перенесены из Планирования/Отчётов: План компании, Диспозиция, Pipeline, Статистика тестов. Планирование осталось Задачи+Канбан.

## Sidebar group DnD + settings icon + WC layout (2026-11-30)

1. DnD детей внутри разделов сайдбара (Финансы/Планирование/…) — `crm-sidebar-group-order-v1_{userId}`; алфасорт детей отключён.  
2. Иконка **Настройки** для «Цвет по разделу» — violet (раньше zinc ≈ монохром).  
3. **Оборотный капитал / Баланс:** layout был `(page) => h(...)` вместо `(h, page) =>` — в слот попадал `createElement` → сырой JS на экране.

## Settings DnD + appearance CSRF + «Печатные формы» (2026-11-30)

1. **Настройки:** DnD разделов и пунктов (grip), порядок в `localStorage` `crm-sidebar-settings-order-v1_{userId}`; алфасорт settings отключён.  
2. **419 при сохранении темы (прямые углы):** больше не копируем encrypted `XSRF-TOKEN` cookie в `meta`/`X-CSRF-TOKEN` (`app.js` + `persistCrmAppearance` → axios + meta CSRF).  
3. Меню/страница **Конфигурация → Шаблоны** → **Печатные формы**.

## Sidebar menu drag-and-drop (2026-11-30)

Верхний уровень сайдбара: grip ⋮⋮ → порядок в `localStorage` (`crm-sidebar-menu-order-v1_{userId}`). **Избранное:** DnD детей сохраняет порядок через `profile.sidebar-favorites` (алфавитная сортировка избранного убрана).

## Sidebar Settings + radius sync (2026-11-30)

1. **Настройки** вынесены из основного списка меню вниз — над кнопками внешнего вида/темы.  
2. Убрана группа «Системные»; **Автонумератор** и **Бизнес-процессы** перенесены в **Конфигурация**.  
3. `button_radius` / `data-crm-radius` теперь обнуляет `--crm-radius-md|lg|xl` и панели/модалки/кнопки (не только controls). Sharp pills → `--crm-radius-control`.

## Load Board grid → паритет с Заказами (2026-11-30)

На `/load-board`: кнопки **Колонки** (hide/show + drag reorder) и **плотность** (компактно/нормально/свободно), `theme: 'legacy'`, стабильный `localStorage` ключ колонок `…_v2_` (раньше revision ломал persist), persist быстрого поиска, ПКМ по пустой панели → «Выставить груз». Паттерн как у `OrdersGrid`.

## Port — CRM Work Area (модульные вкладки) из v5 (2026-11-30)

**Проблема:** в SaaS клик по меню всегда делал полный Inertia visit; CUBA-like вкладки модулей из v5 не переехали — повторный вход в Заказы/Лиды/… каждый раз «перезагружал» грид.

**Порт:**
- `resources/js/support/crmWorkArea.js` + `CrmWorkAreaTabs.vue` + `CrmWorkAreaPageHost.vue`
- wiring в `CrmLayout.vue` (полоска вкладок, soft-switch, live stack до 3, poll ~45 с)
- SaaS keys: `finance-working-capital` / `finance-balance`; reset cache при смене `tenant.slug`
- Биржа: `openLoadBoardCase` (карточка + dblclick/context menu)
- Self-check: `npm run test:work-area` → `scripts/self-check-crm-work-area.mjs`

**Smoke:** Заказы → Лиды → Заказы без progress bar; кейс борда отдельной вкладкой; Ctrl+click меню = вкладка браузера.
## Fix — пустой «Отчёт по статьям» у пилотных тенантов (2026-11-25)

**Симптом prod:** только «Валовая маржа» / «Прибыль». **Локально:** полное дерево Доходы/Расходы/….

**Root causes:**
1. `UNIQUE(code)` на `management_expense_categories` (и `account_number` на bank accounts) — sync/ensure падали у 2-го+ тенанта → TenantScope отдавал пустой набор → pivot оставлял только summary.
2. Старый `deactivateLegacyBudgetDuplicateCategories()` гасил `budget_opex_*` (статьи из дерева).
3. UI-фильтр «Расходы» сравнивал `kind === 'expense'`, а в БД `overhead`/`payroll_other` → оставались только summary.

**Fix:** migrations `…213000` / `…213100` → unique `(tenant_id, code|account_number)`; heal на index сидит дерево если нет `group_expense`; filter по `flow`/code; без blanket-deactivate.

**Tests:** `WorkbookPlanningControlTest::test_second_tenant_gets_own_expense_tree…` + TreeServiceTest. **Не закоммичено / не задеплоено.**

## Isolation hardening — whole-project review fixes (2026-11-24)

Closed CRITICAL→LOW from project code-review: `TenantContext::set` clears bypass; showcase no longer sticky-bypasses; `TenantContext::restrict` on Finance/Dashboard/Contractor/Lead/Wizard/SalesScript raw SQL; `TenantStorage` rejects `..` + fleet path assert; SSRF guard `IntegrationEndpointUrl`; `SetTenantFromJob` fail-closed; BelongsToTenant + migration for child PII; billing models scoped; login no longer overwrites IMAP secret; cookies gitignored; ADR-026 HTTP Feature gates added. **Lab MySQL was down — Feature suite not re-run locally; deploy after OSPanel up + `php artisan test tests/Feature/Saas`.**

## ADR-026 — Settings → Интеграция UI (2026-11-23)

**Canon:** [`ADR-026`](../architecture/decisions/ADR-026-tenant-self-serve-catalog-connectors.md).  
**Shipped:** `504354e` — menu Настройки → Конфигурация → **Интеграция**, page `/settings/integrations`, self-serve bind/unbind/test (config check), Enterprise lock when `feature:integrations` off.  
**Tests:** `TenantSettingsIntegrationsTest` + registry/isolation suite green. Deploy `DEPLOY_OK` HTTP 200.

Self-serve stubs: `one_c_bp`, `t_bank`, `tochka`, `sber`, `alfa`, `vtb_bank` (AA multi-pub Ops-only).

## Ops — shorten pilot tenant slugs (2026-11-22)

Renamed on **prod** (wildcard DNS, no deploy needed):

| Tenant | Was | Now | Admin email | Login |
| --- | --- | --- | --- | --- |
| Успешный партнёр | `successful_partner` | `up` | `bavari08@mail.ru` | https://up.traklo.pro/login |
| Аквила Прайм | `akvila_prime` | `ap` | `aquilaprime888@mail.ru` | https://ap.traklo.pro/login |

Welcome mail resent with **rename notice** (old URL dead → new short subdomain) + new temp password + admin guide attachment. SMTP accept OK for both.

## Deploy — quote/messenger/ADR-025 (2026-11-22)

**Commit:** `3245ef9` — *Ship quote-to-cabinet flow, messenger UX, and ADR-025 working-capital gates.*  
**Path:** `pwsh -File scripts/deploy-prod.ps1` (no maintenance). Local `npm run build` OK; remote `npm ci` + `vite build` also OK.  
**Prod HEAD:** `3245ef9`. Migrate ran: `2026_11_18_220000_adr023_p0_thin_cash_opening_balance`.  
**Smoke:** `/up` 200; `platform.*/login` 200; `/` 200; `orientum.*/login` 200; `mobile/messenger` + `/finance` → 302 auth (expected).  
**Note:** `supervisorctl restart` PermissionError (best-effort); queue may need manual restart if jobs stall.

## Lab QA — Traklo invite button «disabled» for Василий (2026-11-22)

**Not a carrier-only / plan gate.** Invite enables when `contact.id` (saved) **and** `contact.email` (Contacts tab field). Easy trap: email on «Общее» (`contact_person_email` / contractor email) does not enable the button; unsaved contact (no id) keeps it disabled even with typed email.

**Lab row:** contractor #3 `ООО «Тест Заказчик»` type=`customer`, contact #1 `Василий` email=`ved@orientum.pro`, external user already exists (`external_party=customer`).

**UI fix:** Contacts accordion — email/phone fields above Traklo box; amber hint when disabled; copy URL without SMTP.

**Invite for QA (renew):** `http://saas.local/external/invite/nrsgcz1qdyl6lz1qrw2avlcbjx1yqxkaemt9p0atlqybpoyb?renew=1` — or Contractor → Contacts → «Новая ссылка». Alt: `http://saas.local/mobile/login` as `ved@orientum.pro` if password known.

**Tests:** `php artisan test --filter=ExternalUserProvisionTest` (carrier + customer invite). Deployed in `3245ef9`.

## Fix — CRM quote reply missing in client cabinet (2026-11-22)

**Root cause:** Cabinet lists просчёты only by `source=traklo_customer_request…`. Wizard source select has no traklo value (only `inbound` with the same label), so a normal lead save rewrote source → lead vanished from client «Просчёты» even after «Ответить клиенту». Secondary: send without prior draft left amount only in the UI.

**Fix:** preserve traklo source on inbound save; cabinet also matches `metadata.created_via=customer_cabinet`; send accepts `quoted_price` body (draft+send); Traklo re-invite URL gets `?renew=1`.

**Re-test without burning invite:** after activate, login at mobile with password; or Contractor → Contacts → «Новая ссылка» (renew resets password).

**Tests:** `php artisan test --filter="ClientLeadQuoteLifecycleTest|ExternalUserProvisionTest"`. Deployed in `3245ef9`.

## ADR-025 P0 shipped — gates + «Баланс» / «Оборотный капитал» (2026-11-21)

**Canon:** [`ADR-025`](../architecture/decisions/ADR-025-enterprise-balance-working-capital.md) (Accepted).

### Shipped

**P0 gates**
- `/finance?section=cashflow` → `abort(403)` without `feature:payment_schedules` (Start cannot open)
- Hub props: `can_access_payment_schedules` requires feature; empty journal when ungated
- Thin cash lens «Сейчас»: `management_accounting` **and** `RoleAccess::canAccessManagementAccounting`
- Shared `ScopedPaymentScheduleQuery` for cashflow + WC (tenant + visibility fail-closed)

**Product**
- `/finance/working-capital` → AR/AP register by contractor (`report_kind: working_capital_register`); Enterprise `feature:management_accounting` + `canViewPaymentSchedules`
- `/finance/balance` → WC/liquidity lite (`report_kind: working_capital_lite` + disclaimer ≠ 1С BS); Enterprise + `canAccessManagementAccounting`
- Menu IA: after «График оплат» → «Оборотный капитал» / «Баланс» (UA + feature filter)
- Parked setting: `Tenant::pnlRecognitionBasis()` default `execution_or_closed` (`settings.finance.pnl_recognition_basis`)

**Tests**
- Extended `CashFlowControlDashboardTest` (Start cashflow 403; cash_now role gate; manager expectations scope)
- `WorkingCapitalRegisterTest` + `WorkingCapitalBalanceTest`
- Verify: `php artisan test --filter="CashFlowControlDashboardTest|WorkingCapitalRegisterTest|WorkingCapitalBalanceTest"`

### Deferred (P1/P2)
- Drill order/schedule from WC rows; period selector + Excel export; directions filter
- Bank join into cashflow gauges; full упр. ОПиУ sheet
- Tenant export/erase of finance tables before external Enterprise pilot
- Double-entry BS still **Out**

**No prod deploy. No commit unless asked.**

## Lab repair — demo.saas.local unreachable (2026-11-20)

**Symptom:** browser/curl login to `http://demo.saas.local/login` failed (`http_code=000` / DNS timeout). User asked if demo users were wiped again.

**Users wiped?** **No** (this incident). Evidence on `saas_crm@127.0.1.21`: tenant `demo` (Demo Logistics) id=1 active; `admin@saas.local` id=1 tid=1 pwd_len=60; `manager@saas.local` present; `USERS_TOTAL=2`. `Hash::check('password')` + `Auth::attempt` → yes.

**Real cause:** `demo.saas.local` missing from Windows hosts + Apache `ServerAlias` (only `www`/`platform`). Apex `saas.local` was already fine via `SAAS_DEFAULT_TENANT_SLUG=demo`.

**Fix (no reseed / no migrate:fresh):**
- hosts: `127.0.1.11` → `demo.saas.local` (+ demo-a/b) and restored missing `saas.local` / `www.saas.local`
- `.osp/project.ini` + `httpd.conf` `Host_PHP` aliases include demo hosts
- manual `httpd` restart (OSPanel `osp restart Apache` refuses PowerShell parent)

**Verify:** `POST http://demo.saas.local/login` → 302 → `/dashboard` (200). Also works: `http://saas.local/login`.

**Credentials:** `admin@saas.local` / `password`  
**URLs:** http://demo.saas.local/login · http://saas.local/login

**Note:** OSPanel may regenerate `httpd.conf` from `.osp/project.ini` on GUI restart — aliases are in project.ini so that path should keep demo hosts. If demo 404s again after OSPanel rewrite, restart Apache from OSPanel UI (not PowerShell `osp`).

## ADR-024 P1 shipped — enhance График оплат (2026-11-20)

**Canon:** [`ADR-024`](../architecture/decisions/ADR-024-payment-calendar-directions-pro-lite-pnl.md) (Accepted). No new «calendar lite» menu — dashboard on `/finance?section=cashflow`.

### Shipped

- `CashFlowControlDashboardService` + `CashFlowControlDashboard.vue` above existing `CashFlowGrid`
- Gauges plan|факт|% (поступления / списания / итого); accuracy by week; directions (`own_company_id` + domestic/international)
- Three honest lenses: «Сейчас» (thin cash, Enterprise only); «Факт + ожидания (ДЗ/КЗ)»; Упр. ОПиУ stub (M/Q/H/Y selector, not cash)
- Props `cashflow_dashboard.mode`: `schedules_only` (Pro) | `schedules_plus_bank` (Enterprise; bank join in gauges still P2)
- Isolation: `TenantContext::restrict` on raw schedule queries
- Tests: `tests/Feature/Saas/CashFlowControlDashboardTest.php`
- ADR-023 P0 committed: `31a7e71` (workbook TOC, soft-map, thin cash)

### Verify (lab)

```powershell
php artisan migrate
php artisan test --filter=CashFlowControlDashboardTest
php artisan test --filter=WorkbookPlanningControlTest
```

- **Pro:** login tenant plan=pro → `/finance?section=cashflow` → mode `schedules_only`, «Сейчас» unavailable, gauges from schedules
- **Enterprise:** plan=enterprise + UA → same URL → mode `schedules_plus_bank`, «Сейчас» from thin cash; УУ Касса still at `/finance/management-accounting?tab=cash`
- **No prod deploy**

### Deferred (P2 / later)

- Bank statement join into the same gauges (plan schedule ↔ выписка)
- Full упр. ОПиУ sheet + money|accrual toggle
- Tenant handbook «Направления»; richer transport-type keys
- Full ICP OPEX catalog / +N / monthly grid (ADR-023 P1 leftovers)

## Commercial sales pricing baseline (2026-11-20)

**Канон цифр для финплана продаж:** [`docs/architecture/commercial-sales-pricing-baseline.md`](../architecture/commercial-sales-pricing-baseline.md)  
Canvas: `traklo-pro-pricing-valuation` (SaaS + сценарии add-on).

- SaaS list: Старт 9 900 / Про **24 900** / Корп от 59 000 ₽/мес (+ add-on матрица)  
- On‑prem «как есть»: Про ~**550 тыс** разово или ~**320 тыс**/год; поддержка **18–25%**/год; кастом **80–120 тыс**/день  
- Не прайс с НДС; править после 3–5 переговоров. Цен в `subscription_plans` ещё нет.

## Prod hotfix — invite login URL `{slug}.pro` (2026-11-19)

**Symptom:** platform-created tenants got `user.invited` audit + SMTP accept, but recipients reported no usable invite (dead link / spam risk).

**Root cause:** `TenantHost::url` stripped the first label of `APP_URL` host `traklo.pro` → links like `https://akvila_prime.pro/login` instead of `https://akvila_prime.traklo.pro/login`. Guide file + `MAIL_*=smtp` were fine; attachment missing would not abort send.

**Fix:** build tenant URLs from `config('app.crm_domain')`. Tests: `TenantHostTest`, login URL assert in `TenantWelcomeMailTest`.

**Deployed HEAD:** `5411b28`. Prod smoke: `TenantHost` → `https://{slug}.traklo.pro/login`; config mailer still `smtp`/`smtps`; guide file present. **Resent** invites after password reset for `successful_partner` (`bavari08@mail.ru`) and `akvila_prime` (`aquilaprime888@mail.ru`) — SMTP accept OK. **Resent again 2026-11-19** (PO request after test mail confirmed) — same admins, new temp passwords in mail, SMTP accept OK.

**Ops follow-up (DNS, not code):** SPF TXT is still `v=spf1 ip4:89.111.169.211 a mx ~all` — missing `include:_spf.hosting.reg.ru` required for SMTP via `mail.hosting.reg.ru`. No DKIM selectors found. Update zone in Reg.ru so mail.ru does not soft-fail / spam-folder.

## Platform Ops — Resend invite (2026-11-19)

**Where:** `platform.*/tenants/{id}/ops` → section «Приглашение администратора» → «Переслать приглашение» (confirm: password reset + email).

**Backend:** `POST platform.tenants.ops.resend-invite` → `TenantOnboardingService::resetAndResendWelcomeInvite` (primary active `admin` by lowest id) → reset temp password → `sendWelcomeInvite` / `TenantWelcomeMail`. Flash success/error. `platform.admin` only.

**Tests:** `tests/Feature/Saas/PlatformTenantResendInviteTest.php` (platform can; non-platform cannot; Mail fake).

**Deploy:** not deployed unless asked.

## ADR-023 P0 shipped — workbook + thin cash (2026-11-18)

**Canon:** [`ADR-023`](../architecture/decisions/ADR-023-workbook-planning-control-shell.md) (**Accepted**, coding started after PO «давай пробовать»).

### Shipped (P0)

- Workbook TOC sheets between Бюджетирование ↔ УУ (`PlanningWorkbook` + `PlanningWorkbookToc`)
- Plan | факт | Δ: live draft + warning; freeze = `plan_official`; soft-map required on OPEX store/update (same-tenant FK)
- Min ICP OPEX seed on first enter (`BudgetMinIcpOpexSeedService`); full catalog deferred P1
- Add OPEX row + UA kind filters + charts wired to filtered pivot/variance
- Thin cash tab: opening (manual|statement) + bank/manual turnovers + «сейчас»; honest labels (not DSO/DPO, not margin−OPEX)
- Honest CVP / milestones copy (план маржи ≠ касса)
- Tests: `tests/Feature/Saas/WorkbookPlanningControlTest.php`

### Deferred (P1/P2)

- Full ICP OPEX catalog, scenario +N, monthly plan grid, predictive light
- Cash from payment-schedule DSO/DPO; richer multi-scenario

### Lab verify (demo enterprise)

```powershell
php artisan migrate
# optional reseed: php artisan db:seed --class=SaasDemoSeeder --force
php artisan test --filter=WorkbookPlanningControlTest
```

- Login `admin@saas.local` / `password` → `/budgeting` (TOC + soft-map + CVP) and `/finance/management-accounting?tab=cash`
- **No prod deploy**

## Prod hotfix — apex `/login` 404 + tenantless 403 (2026-11-18)

**Root causes:** (1) production apex CRM `/login` fail-closed via `IdentifyTenant` → raw 404 while showcase «Вход» pointed at `/login`; (2) `SetTenantFromAuthenticatedUser` aborted 403 for authenticated users with `tenant_id=null` (shared `.traklo.pro` cookie / platform session) even on marketing apex.

**Fix:** apex auth entrypoints redirect to `platform.*/login` (no default tenant); showcase CTA → platform login (lab same-host still `/login`); tenantless on Showcase surface sees landing; same-host `/` only redirects to cabinet when `tenant_id` is set. Unknown CRM subdomains stay 404 (C3).

**Tests:** `PublicLandingPageTest` (coming soon 200, `/login` redirect, CTA); `SecurityP0IsolationTest` (apex login→platform, tenantless landing not 403, unknown subdomain 404).

**Deployed HEAD:** `71db2be` via `deploy-prod.ps1` (no maintenance). Smoke: `/` 200 `Public/TrakloLanding`; `/login` + `www` → 302 `https://platform.traklo.pro/login`; platform `/login` 200; `unknown-tenant.*/login` 404.

## Витрина coming soon — closed page (2026-11-19)

Closed gate on apex Traklo Pro (`SHOWCASE_MODE=traklo_pro`, `SHOWCASE_COMING_SOON=true`).

- **Closed:** `Public/TrakloComingSoon` — brand + «Мы работаем над созданием…» + mailto `hello@traklo.pro` + platform login. No feature galleries, plan matrix, product mocks, or demo signup props.
- **Open later:** `SHOWCASE_COMING_SOON=false` → `Public/TrakloLanding` (+ Vite rebuild).
- Does **not** touch `platform.*` or tenant CRM hosts / `/demo/signup` routes
- Tests: `tests/Feature/PublicLandingPageTest.php`, apex cases in `SecurityP0IsolationTest`
- Prior soft-gate banner-on-full-landing (`e232dc0`) replaced — looked «open» with stock mockups.
- **Deployed HEAD:** `70fac37` (git on prod; Vite assets uploaded after server `npm ci` race). Prod `.env` `SHOWCASE_COMING_SOON=true`. Smoke: `/` 200 `Public/TrakloComingSoon`, no `plans`/`planMatrix`/`showcase-shots`; `platform.*/login` 200.

## Prod SMTP welcome mail (2026-11-18)

**Deployed HEAD:** `fadf11f` (admin guide in welcome). `deploy-prod.ps1` without maintenance.

**Prod `.env` (secrets not in git):** `MAIL_MAILER=smtp`, host `mail.hosting.reg.ru`, port `465`, `MAIL_SCHEME=smtps` (Laravel 13; `MAIL_ENCRYPTION` unused), username/from `noreply@traklo.pro`, from name `Traklo Pro`, password set. Prior prod had empty `MAIL_USERNAME` / `MAIL_MAILER=log` — used PO mailbox.

**Smoke:** cached config mailer/host/port/scheme confirmed; `Mail::raw` to `noreply@traklo.pro` → **auth ok / send ok**.

## Tenant welcome mail — admin guide (2026-11-18)

**Path:** platform/demo provision → `TenantOnboardingService::sendWelcomeInvite` → `TenantWelcomeMail`.

**Guide included:** short admin checklist in body + attachment `tenant-admin-guide.md` from platform file `docs/sync/tenant-admin-crm-launch.md` (no tenant PII; not the in-tenant `admin-guide` pack — class B still gets only `crm-user-guide` in sales book).

**Test:** `tests/Unit/Mail/TenantWelcomeMailTest.php` (no DB). **On prod** at `fadf11f` + SMTP above.

## ADR-021 + ADR-022 P0 landed (2026-11-14)

**PO locks:** print verification + sales-book packs (ADR-021); connectors + **platform Ops UI** for bind (ADR-022 Q2 override, not artisan-only).

### Orientum (class A) vs new external (class B)

| | Orientum / AA cutover | New external tenant |
| --- | --- | --- |
| `settings.print.document_verification` | **true** (migration) | **false** (provision default) |
| Sales-book packs | **full:** `crm-user-guide` + `admin-guide` + `sales-playbook` | **`crm-user-guide` only** (if `sales_book` on) |
| 1C connector | clone AA template into Orientum `settings.integrations[]` (encrypted secrets) | none unless Enterprise + platform binds |

### Platform UI

`platform.*/tenants` → **Ops** → `/tenants/{id}/ops`:
1. Toggle document verification
2. Install content packs by slug
3. Bind/view `one_c_bp` connector or «Клонировать шаблон AA»

Requires `platform.admin`. Secrets never returned in Inertia props (`has_secrets` + keys only).

### Tests

- `tests/Feature/Saas/ContentPacksAndPrintVerificationTest.php`
- `tests/Feature/Saas/TenantConnectorIsolationTest.php`
- `tests/Feature/OrderDocumentVerificationPageTest.php` (fail-closed when setting off)

**No prod deploy** unless asked. After pull: migrate `2026_11_14_150000_adr021_adr022_orientum_cutover`.

## Showcase feature shots — real CRM UI (2026-11-14)

**Было:** `ShowcaseFeatureShot` — CSS-моки (не сток). **Стало:** PNG из lab CRM в `public/showcase-shots/{variant}.png`, chrome/rail сохранены; `@error` → мок.

**Съёмка:** `node scripts/_playwright/capture-showcase-feature-shots.mjs` (логин classic form POST из‑за 419 на Inertia XHR в Playwright; перед съёмкой `ensure-lab-shot-tables.php` поднимает stub `cities`/`addresses`/`cargo_leg`/`salary_coefficients` если их нет на SaaS lab). `SHOT_KEYS=orders,payments` — выборочно.

**Verify:** http://saas.local/#features — в rail виден реальный грид лидов, не CSS-макет. `npm run build` после правок Vue.

**No prod deploy.** PNG нужно закоммитить вместе с Vue, если катим на хост.

## Lab repair — save toast + budgeting (2026-11-10)

**Симптом:** toast «Не удалось сохранить данные… Lab: `pwsh -File scripts/repair-lab-after-pull.ps1 -Full`» (QueryException → user-facing 503/flash from `UserFacingDatabaseMessageResolver` + local hint in `bootstrap/app.php`). Earlier: `/budgeting` **403** on Start plan.

**Что было сломано:** lab schema lag — missing ADR-020 migration `amount_basis` on `budget_opex_articles` (and related). Saves hit unknown column → DB error toast. Demo plan already fixed in seeder (`feadf87`) but needed re-seed after repair.

**Repair:** `pwsh -File scripts/repair-lab-after-pull.ps1 -Full` OK.
- MySQL `127.0.1.21:3306` / `saas_crm` up
- Migrated `2026_11_10_130000_adr020_p0_budget_amount_basis_and_formula_version`
- `npm run build` OK; landing/login/platform login 200
- `php artisan db:seed --class=SaasDemoSeeder --force` → demo `plan=enterprise`, `budgeting=yes`, `admin@saas.local` present

**Verify (HTTP session):**
- Login `admin@saas.local` / `password` → dashboard 200
- `GET http://saas.local/budgeting` → **200** (not 403)
- `PATCH /budgeting/scenario` + `PATCH /budgeting/opex-articles/1` → **302** back to budgeting (no save toast)
- Schema: `budget_opex_articles.amount_basis` present; opex #3 «Оклады менеджеров» = `per_head`

**No prod deploy.** Staging host still human blocker.

## Lab budgeting 403 — demo was Start (2026-11-10)

**Симптом:** local `admin@saas.local` → `/budgeting` **403** («not available on your plan»).

**Root cause:** tenant `#1` `demo` seeded as **Start**; `feature:budgeting` is Enterprise-only. RoleAccess OK for admin. Enterprise plan row already had `budgeting`. MySQL lab host `127.0.1.21:3306` up (blocker note about `127.0.0.1` stale).

**Fix:** `SaasDemoSeeder` always re-asserts lab `demo` → `enterprise` + `syncSubscription` (including early-return re-seed paths). Start/demo-a/demo-b gating unchanged. Test: `BudgetingFeatureGateTest::test_saas_demo_seeder_puts_lab_demo_on_enterprise_with_budgeting`.

**Verify:** http://saas.local/budgeting as `admin@saas.local` / `password` — **confirmed 200 after repair+reseed**. Re-seed: `php artisan db:seed --class=SaasDemoSeeder --force`. **No prod deploy.**

## Budgeting ADR-020 P0 — per_head FOT + взносы (2026-11-10)

**Канон:** [`docs/architecture/decisions/ADR-020-budgeting-unit-economics.md`](../architecture/decisions/ADR-020-budgeting-unit-economics.md) (Accepted).

**Поведение Orientum 450k / N=3:** migration converts «Оклады менеджеров» lump → `amount_basis=per_head`, rate = round(450000/3)=150000 («₽/мес на 1 менеджера»); ramp cleared (весь горизонт). Взносы % — глобально в scenario (`payroll_contributions_percent`, default 30.2) к сумме per_head × N.

**Код:** `BudgetPlannerService` (+ JS parity), `amount_basis`, snapshot `formula_version=adr020_p0_v1`, пик финансирования, milestone copy. Feature: `tests/Feature/Saas/BudgetingFeatureGateTest.php`. **No deploy.**

## Cargo «Общий вес» — no × мест blow-up (2026-11-09)

**Симптом:** клиент ввёл 14.4 т как общий вес + 16 мест → «Сводка позиции» 14400×16=230400 кг.

**UX:** кабинет «Просчёты» — поле **Общий вес**; CRM lead/order cargo — селект «Общий вес / Вес места» (`weight_is_total`).

**Код:** `CargoWeightSemantics` + metadata/ati flag; intake defaults total; `cargoLineTotalWeightKg` skips × places when total. Commit `4186a45`. Test: `tests/Unit/CargoWeightSemanticsTest.php` (14.4t+16 → 14400).

## Lead «Предрасчёт» customs still visible — root cause + fix (2026-11-09)

**Why still visible after `859463b`:**
1. UI already gated on `tenant.features` incl. `import_cost`, but **`public/build` was stale** (Nov 8, pre-gate) — OSPanel served ungated freight / «Товары + таможня» / «Товарные строки».
2. Prod Orientum was set to **enterprise + full feature catalog** (handoff 2026-11-08), so even a fresh build would keep customs blocks for that tenant.

**Fix (no deploy):**
- Migration `2026_11_09_211942_disable_import_cost_on_orientum_pilot`: strip `import_cost` from Start/Pro plan rows if present; Orientum `settings.features.import_cost = false` (map override; also drops from list allowlists).
- Rebuilt local Vite assets so gated Predрасчёт ships without `npm run dev`.
- Tests: enterprise + override false → 403 on TN VED / goods calculate; Start/Pro never enable `import_cost`.

**Keep:** услуги / себестоимость / оферта клиенту.

## Lead «Предрасчёт» = транспорт, не растаможка — ADR-019 P0 (2026-11-09)

**Канон:** [`docs/architecture/decisions/ADR-019-lead-precalculation-transport-quote.md`](../architecture/decisions/ADR-019-lead-precalculation-transport-quote.md) (amends ADR-018).

**Код P0:**
- Cabinet intake: `syncRoutePoints` → `stage=leg_1` (+ wizard remap/seed); cargo `description` не копирует comment/«Основное»
- Predрасчёт UI: hide goods/TN VED/freight unless `import_cost`; transport copy; grid + «Пересчитать» icon inline; «Подставить в оферту» → `quoted_price` draft (не `target_price`)
- Gate: `leads.precalculation.tn-ved.search` + calculate-with-goods → `feature:import_cost`; transport-only calculate OK on Start
- Pilot: Orientum `import_cost` forced off (see migration above)
- Tests: `LeadPrecalculationFeatureGateTest`, intake asserts in `ClientLeadCarrierBidIsolationTest`, unit transport-only calculate

**Deferred:** full legs-rate builder redesign; Lead→Растаможка deep-link; migrate/drop legacy `goods_lines`; privacy export of precalculation JSON.

**Команда:** security [predрасчёт scope](d7ca12a3-8f8a-4815-a365-5b8a005e952d) · qa [test gates](88081e00-f201-4550-ad75-81cede36f1ab) · privacy [TN VED surface](88c9205e-a2ce-400d-96df-b4a88701f6e9).

## Leads grid «Источник» Traklo → Входящий (2026-11-09)

**Симптом:** колонка Источник показывала raw `traklo_customer_request[ · ФИО]` вместо «Входящий».

**Фикс:** `LeadSource::label` + `LeadsGrid.sourceLabel` мапят slug (+ суффикс контакта) на тот же label, что `inbound`. DB не трогаем. Тест: `LeadSourceTest::test_label_maps_traklo_customer_request_to_inbound`.

## Deploy without default 503 (2026-11-09)

**Причина recurring 503:** `deploy-prod.sh` всегда делал `artisan down` на shared host → platform + все tenants кратковременно (или дольше при обрыве) на Laravel maintenance.

**Фикс:** routine deploy **без** `down`. Opt-in: `WITH_MAINTENANCE=1` / `pwsh -File scripts/deploy-prod.ps1 -Maintenance`. Normal path ещё зовёт `artisan up` на старте, чтобы снять leftover down после interrupted deploy.

## CRM «Пользователи» hides Traklo externals (2026-11-09)

**Не cross-tenant leak** (saas-security): same-tenant external users appeared in staff Users list because `UserManagementController::index` had no `is_external` filter.

**Фикс:** index excludes `is_external`; role dropdown skips `counterparty_*`; PATCH/DELETE → 404 for externals. Test: `TenantUsersPageTest` asserts external absent from props + mutate 404.

## Orientum «Пользователи» HTTP 503 (2026-11-09)

**Не баг Users/RBAC.** Access log: `GET /settings/users` → **503** at 15:55:10/22 (+0300), body ~6882 B, referrer `/leads` — окно `artisan down` в `deploy-prod.sh` (worker restart 15:56). Kernel/tinker на prod: authenticated admin → **200**, schema/RBAC OK (`admin@orientum.local`, role_id=5).

**Сопутствующий код-фикс:** `UserManagementController` раньше делал `get(['id','name','display_name'])` и читал `has_signing_authority` → всегда `false` для default в форме. Теперь колонка выбирается с `Schema::hasColumn` (как Roles). Тест: `tests/Feature/Saas/TenantUsersPageTest.php`.

**Smoke:** https://orientum.traklo.pro/settings/users (под `admin@orientum.local`).

## Platform 403 after login fix (2026-11-09)

**Причина:** `SESSION_DOMAIN=.traklo.pro` шарит cookie CRM-сессии на `platform.traklo.pro`. Authenticated non-admin попадал в `EnsurePlatformAdmin` → dead 403 «Platform administrator access required.» (после 38c0b66 guest→users redirect на portal home усиливал стену).

**Кто admin:** email allowlist `SAAS_PLATFORM_ADMIN_EMAILS` (`PlatformAdmin::isPlatformAdmin`). Prod: `platform-admin@traklo.pro` (user id=4).

**Фикс:** non-admin на portal → logout + redirect `/login` с ошибкой (JSON остаётся 403). Тест: `PlatformPortalTest::test_authenticated_non_platform_user_is_logged_out_to_login_not_403`.

**Вход:** https://platform.traklo.pro/login под email из allowlist (после CRM-сессии сначала откроется login с сообщением).

## Platform login 404 fix (2026-11-09)

**Причина:** `RedirectIfAuthenticated` по умолчанию вёл на CRM `route('dashboard')`; на `platform.traklo.pro` это ловил `AbortCrmOnPlatformHost` → 404.

**Фикс:** `bootstrap/app.php` `redirectTo(guests+users)` → platform home; alias `GET /dashboard` на portal. Commit `38c0b66`, задеплоено. Tenant login не трогали.

## Security P1/P2 remaining (2026-11-09)

Закрыты после P0 (`a52bda4`):

| # | Статус | Фикс |
| --- | --- | --- |
| P0 C1–C3, H2, H5 + invite/messenger/fleet tests | **done** | `a52bda4` + `SecurityP0IsolationTest` |
| P1 H3 | **done** | `AiToolAuditLogger` → `ExternalLlmPayloadSanitizer` |
| P1 H4 | **done** | high-risk Command Bar writes → dry_run/`confirm_token` (`ai.command_bar.require_write_confirmation`) |
| P1 H1 | **done** | provision rejects contractor rebind; invite `consumeOpenInvite` + `lockForUpdate` |
| P2 M1 | **done** | Saas-тест X-Tenant-Slug spoof → 403 |
| P2 M2 | **done** | `carrier_ids.*` `Rule::exists` scoped by `tenant_id` |
| P2 M3 | **done** (already) | mass-update leads не трогает `quoted_*` |
| P2 M5 | **done** | customer cargo update blocked after quote `sent`/`agreed` |
| P2 M4 2FA | **open / blocked** | ops checklist Phase 4 — не код этого прохода |

Коммиты: `433b941` (P1), `21c82ea` (P2). Тесты: `SecurityP1P2IsolationTest` (**6 passed**). Deploy не делался.

## Security P0 fixes (2026-11-09)

Закрыты C1/C2/C3 (+H2/H5): fleet/driver docs → `TenantStorage` (не `public`); customer `parseCargoRequest` heuristic-only (`TransportTextIntakeService::canUseLlm` fail-closed for externals); production apex/www → 404 без `SAAS_DEFAULT_TENANT_SLUG`; `MCP_DEV_USER_ID` только local/testing; carrier DTO без `customer_name`.

Тесты: `tests/Feature/Saas/SecurityP0IsolationTest.php` — **8 passed**.

## Security audit (full) — 2026-11-09

**Вердикт (после P0–P2 кода):** внутренняя/вторая компания на том же хосте — **код-блокеры аудита закрыты**; остаётся ops: 2FA tenant-admin, staging host, HTTPS smoke.

Полный отчёт — в чате security-audit (saas-security). Смежные: privacy [PII/prompts](f9e30b89-7c03-478a-a359-9e6fc87a188a) · qa [Saas test gates](54a7e7c8-a699-4706-9580-61433ceb8c78).

## Platform packages = SubscriptionPlan features (2026-11-09)

«Пакеты» = тарифы `subscription_plans` (start/pro/enterprise). Состав модулей правится чекбоксами без кода:

- UI: `platform.*/plans` → «Чекбоксы модулей» → `/plans/{key}/features`
- Persist: `SubscriptionPlan.features` (+ limits); gating: `Tenant::featureEnabled` ← plan DB (+ optional `settings.features` override)
- Каталог лейблов: `config/saas-features.php`; дефолты seed: `config/saas-plans.php`
- Harden: `SubscriptionPlanSeeder` больше **не** затирает features/limits при re-seed (только create + label/sort)
- Discoverability (742031e): nav always visible (was `hidden sm:flex`); dashboard quick links; tenants page points to plan matrix
- Where to click: **Тарифы и модули** → plan card **Чекбоксы модулей** → save. Per-tenant override: **Арендаторы** → **Модули**
- Tests: `tests/Feature/Saas/PlatformPlanFeaturesTest.php` (6 passed)

## Архитектура просчёта — ADR-018 **Accepted** + MVP slice shipped (2026-11-09)

Канон: [`docs/architecture/decisions/ADR-018-client-quote-lifecycle.md`](../architecture/decisions/ADR-018-client-quote-lifecycle.md). Amends ADR-017.

**PO locks:** `target_price` = ориентир клиента; оферта = `quoted_price` + `quoted_currency` / `quote_status` / timestamps. Staff draft → send («Ответить клиенту») → agree («Цена согласована») → Order. External carriers — later.

**Код (MVP slice):**
- Migration `quoted_*` / `quote_*` on `leads`; Lead fillable/casts
- Staff API: `leads.carrier-matching.quote.{save,send,agree}` + finance tab UI
- `presentLeadForCustomer`: amount only when `sent`/`agreed`; never draft / cost / bids
- Messenger «Просчёты» shows sent/agreed quote
- `LeadConversionService` fail-closed: customer-request (or any started quote) needs `agreed`
- Tests: `tests/Feature/Saas/ClientLeadQuoteLifecycleTest.php` (**6 passed**)

**Later:** external carrier invite + minimized DTO; staff heuristic hint into draft.

**Вердикты (ask #2):** security [carrier quote isolation](c95f7d2d-c909-4939-9e49-ba92353002bd) · qa [quote flow gates](f53d5176-26cb-4346-a3a8-c6f73be059b5) · privacy [board stats 152-ФЗ](b836468e-152c-47d5-b472-d39546396c93).

## Orientum prod URL fix (2026-11-08)

Tenant `orientum` (id=2) на `orientum.traklo.pro`: корень → `/login` (302), login 200.  
Причина ассетов на apex: после `config:cache` runtime `env('FORCE_HTTPS')` пустой → не срабатывал `forceRootUrl(request host)`.  
Фикс: `config('app.force_https')` + ключ в `config/app.php`; hotfix на prod + `config:cache`. Link preload теперь `https://orientum.traklo.pro/build/...`.

Логин: `admin@orientum.local` (пароль в vault/seed заметках сессии).

**Orientum = наша компания (2026-11-08):** tenant id=2 переведён на `enterprise`; `settings.features` = полный каталог (28/28, включая `carrier_matching`, `load_board`, `fleet`, `mcp_write`, управленку и т.д.); `subscription_plans` на prod синхронизированы из `config/saas-plans.php`.

**Traklo invite / контакты (2026-11-08):** роли `counterparty_customer|carrier` сидятся per-tenant в `TenantProvisioner` (на Orientum уже есть). Блок приглашения перенесён с «Портрет» на вкладку «Контакты» (аккордеон + бейдж Traklo). Sync контактов больше не delete-all — upsert по `id`. Лиды из кабинета: `source = traklo_customer_request · {ФИО контакта}`.

**Кабинет заказчика — просчёты (2026-11-08):** вкладка «Просчёты» в `Messenger.vue` для `external_party=customer` при фиче `carrier_matching`: полная форма (маршрут, вес, объём, Д×Ш×В, места, упаковка, опасный груз) + parse из текста/скана (`POST …/cargo-requests/parse` → draft, без создания лида) + **редактирование** своего просчёта (`PUT …/cargo-requests/{lead}`). Создание = только Lead, **без** авто-публикации на Биржу (`ensureBoardPostForLead` только из `shareLeadWithCarriers`). Share на matching-биржу тащит package_count / hazardous / габариты.

## Carrier matching P0 (2026-11-08)

ADR-017 **Accepted**. Флаг `carrier_matching` на Start/Pro/Enterprise (отдельно от Enterprise `load_board`).

Поток: клиентский кабинет → Lead (`traklo_customer_request`) → staff share выбранным перевозчикам tenant → ставка в кабинете перевозчика → accept пишет в `Lead.performers` **без Order**.

Код: `CarrierMatchingService`, `LeadCarrierMatchingController`, `MobileCarrierMatchingController`.  
Тесты: `tests/Feature/Saas/ClientLeadCarrierBidIsolationTest.php`.

Ещё нет: Vue UI staff share / кабинет перевозчика (ставки), профиль маршрутов перевозчика (follow-on).

## Prod CD (2026-11-08)

- Workflow: `.github/workflows/deploy-prod.yml` → self-hosted runner `traklo-prod` на VPS (systemd).
- GitHub-hosted SSH в prod не проходит (ISPmanager firewall).
- Канон: `docs/sync/prod-git-deploy.md`. Push в integrate/`main` деплоит через `scripts/deploy-prod.sh`.
- Smoke: run `42484520839` success, `/up` HTTP 200.

## Команда архитектора (2026-10-26)

Роли в `.cursor/agents/`: `saas-architect`, `saas-security`, `saas-qa`, `saas-privacy`. Staging-хост — `saas-migration-orchestrator`.

Изоляция, которую закрыли в коде: сырой SQL выручки фильтрует `tenant_id`; CRM на platform-хосте отдаёт 404 и больше не включает bypass; корень URL платформы сбрасывается после запроса; модели с колонкой `tenant_id` получили `BelongsToTenant`; журнал AI и блок-лист почты режутся по арендатору; тариф Start не открывает бюджет, диспозицию, план компании, «сколько влезет», mobile shell и AI-аналитику; сканы водителя пишутся в хранилище арендатора; экспорт содержит людей, `saas` стирает данные одного арендатора через `TenantErasureService`. `php artisan test tests/Feature/Saas` — **58 passed** (2026-10-26, БД `127.0.1.12` / `saas_crm_test`).

Не из кода: VM/DNS/TLS staging, оферта и решение «где хостинг».

---

## План доработок (product) — 2026-10-15

Канон: [`docs/architecture/saas-refinement-backlog.md`](../architecture/saas-refinement-backlog.md)

**Сделано в коде (автономно):**
- ADR-015/016; `SAAS_LEGACY_AA_INTEGRATIONS` → 404 на Astral/1C-Fresh  
- `feature:print` на шаблоны + меню; вкладка **Свои плейсхолдеры** (allowlist)  
- Колонки «Внесено в 1С» / ЭТрН скрыты без `feature:integrations`  
- Гайды: `docs/sync/server-deploy-guide.md`, `docs/sync/tenant-admin-crm-launch.md`

**Ещё не сделано:** WS-5 брендинг/онбординг polish, WS-7 doc checklist, WS-8 v5 ports, полный strip классов EPD (маршруты уже карантин).

---

## ОТДАТЬ — staging readiness (2026-10-15)

### Verified locally

| Check | Result |
| --- | --- |
| `git pull` | Already up to date on `cursor/traklo-session-integrate-9d42` |
| `repair-lab-after-pull.ps1` | Env/cache OK; **MySQL provision failed** (port 3306 closed) |
| `migration-status.ps1` | Probes OK: artisan, vendor, .env, node_modules, public/build |
| `php artisan about` | Traklo Pro / Laravel 13.4 / PHP 8.3 / APP_ENV=local |
| `php artisan test tests/Feature/Saas` | **58 passed** (2026-10-26, `127.0.1.12` / `saas_crm_test`) |
| ForceLabHttpSessionCookies | **OK** — early return unless `local`/`testing` |
| Re-bootstrap from v5 | **Not done** (AA 1C/EPD out of staging scope) |

### Staging artifacts (local prep done — P4.2a–c)

- `docs/architecture/decisions/ADR-014-staging-topology.md` (Proposed)
- `.env.staging.example` — `APP_ENV=production`, HTTPS, Redis queue/cache, `tenant_s3`, CSP on, demo signup off
- `docs/sync/staging-checklist.md`
- `scripts/deploy-staging.sh` (+ `storage:link`)
- `ForceLabHttpSessionCookies` gated to lab only (ADR-014)

### Human blockers (true escalations)

1. **Start OSPanel MySQL** on lab machine — needed for local SaaS feature tests / repair seed.
2. **Staging host:** Linux VM + SSH, wildcard DNS `*.{CRM_DOMAIN}`, TLS, secrets (`APP_KEY`, DB, Redis, S3, SMTP), accept ADR-014, demo-signup policy.

### Combat-test bar (do not expand scope)

Single Linux VM · HTTPS · Redis+queue+scheduler · Gotenberg · `TENANT_STORAGE_DISK=tenant_s3` · nightly `saas:backup-database`.  
**Later:** 2FA, full monitoring, queue-migrate.  
**Skip for staging:** v5 1C/EPD/Load Board/intercompany/MCP portfolio.

---

## Staging / боевой тестовый

**Deploy on server (after secrets + DNS):**

```bash
cp .env.staging.example .env   # fill secrets
php artisan key:generate
bash scripts/deploy-staging.sh main
# optional demo:
php artisan db:seed --class=SaasDemoSeeder --force
```

Then: Supervisor `queue:work redis`, cron `schedule:run`, nightly backup, HTTPS smoke → clear **M9.5**.

---

## Lab (home-pc)

```powershell
# after ЗАБРАТЬ: prefer current finance tip, else integrate
git pull
# start OSPanel MySQL first
pwsh -File scripts/repair-lab-after-pull.ps1
npm run build
php artisan test tests/Feature/Saas --compact
```

```env
APP_URL=http://saas.local
CRM_DOMAIN=saas.local
DB_HOST=127.0.1.12
DB_DATABASE=saas_crm
APP_NAME="Traklo Pro"
SESSION_SECURE_COOKIE=false
SHOWCASE_MODE=traklo_pro
SAAS_DEMO_SIGNUP_ENABLED=true
SAAS_DEFAULT_TENANT_SLUG=demo
PLATFORM_DOMAIN=platform.saas.local
TENANT_STORAGE_DISK=tenant_local
```

**Demo:** `admin@saas.local` / `password` (after seed)  
**Do not commit:** `cookies.txt`

---

## Prior session notes (Traklo skin / lab 419)

Still relevant for lab UX smoke:

- CSS cascade + agGrid `workspace_skin` + ForceLabHttp (lab HTTP) + CSRF retry — see git history `5774975`
- Browser check: `dataset.crmWorkspaceSkin === "traklo"` after save+F5; PATCH 303 not 419

---

## M9–P4 status

| Step | Status |
| --- | --- |
| M9–M12, P4.1 | done |
| P4.2a–c staging prep files + cookie gate | **done** |
| P4.2d–e host provision + first deploy | **pending (human)** |
| M9.5 browser smoke | **pending** until HTTPS staging |
| P4 remainder | 2FA, monitoring, queue-migrate |

---

## Следующие шаги

### Immediate (2026-12-10 midday ОТДАТЬ)
1. Merge PR stack **#23–#35** only when asked.
2. Confirm UI: showcase shots, Motivation pickers, RU validation «исходный файл».
3. Finance **slice2** not started (week/Δ/drill/freshness).
4. Home PC: **ЗАБРАТЬ** after Yandex sync — see checklist above.
5. Orientum OData: EntitySets live; no invent data; **AA never in Traklo**.

### Human (staging — still open)
1. Confirm OSPanel MySQL is running (lab tests).
2. Provision staging VM + wildcard DNS + TLS + fill `.env` from `.env.staging.example`.
3. Run `bash scripts/deploy-staging.sh main` and HTTPS smoke checklist.

### Next agent turn
1. Do **not** merge stack or deploy unless asked.
2. Do **not** destructively clean HiveMind sqlite; do **not** copy `vault.db` to Exchange.
3. Do **not** full bootstrap from v5; do **not** commit `cookies.txt`.
4. Prefer tip with uu-widget ancestry (`83dd72d` lineage).
