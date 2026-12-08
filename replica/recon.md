# Recon map: VTB Business Platform «Сводка» (web)

Scope: Summary / cash-period dashboard patterns only (balances, in/out, structure, filters, drill-downs) — not a bank clone.
For: Traklo Управленческий учёт (Orientum).
Date: 2026-12-08
Method: replica-recon clean-room (user-level skill `~/.cursor/skills/replica-recon`).

Canonical product write-up (recommendations + map):
`C:\Users\Руслан\AppData\Local\Cursor\AgentStores\cursor_agent_stores\bc-912c4ae1-fba0-4667-a633-d170412bfdc8\files\docs\vtb-svodka-for-management-accounting.md`

## Sources

| # | source | URL | notes |
| --- | --- | --- | --- |
| 1 | user session route | https://db.vtb.ru/summary | «Сводка» module |
| 2 | public widgets article | https://kdelu.vtb.ru/articles/personalizacziya-nashe-vsyo-nastrojka-individualnyh-opczij-v-mobilnom-banke-dlya-biznesa/ | ≤6 widgets, filters, YoY, export |
| 3 | public analytics article | https://kdelu.vtb.ru/articles/preimushhestva-finansovoj-analitiki-v-mobilnom-banke-dlya-biznesa/ | in/out charts, counterparty |
| 4 | VTB BO guide PDF | public user guide (Аналитика / выписка) | period default 7d; T+1 ~09:00 |

## Core loop

See balances and period cash movement → filter → drill to operations → export/act.

## Screens

| ID | screen | route / how | purpose | key components | states seen |
| --- | --- | --- | --- | --- | --- |
| S01 | Сводка | /summary | CFO glance | widgets, balances, period, structure | inferred from docs + session URL |
| S02 | Аналитика счёта | account → Аналитика | per-account charts | period, balance, in/out | public guide |
| S03 | Фин. анализ | /statements/financial_analysis | deeper analytics | charts/filters | session URL |
| S04 | Операции/выписка | statements | line truth | table, filters, export | public + session |

## Size

S–M for Traklo adaptation of patterns. Skip bank rails / IBK / branding.

## Next

Product recommendations already in the store doc. Build only Traklo-owned summary shell — do not pixel-clone VTB (`replica-build` not required for this task).
