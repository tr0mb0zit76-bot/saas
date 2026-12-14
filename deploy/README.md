# Sidecar services (Docker)

Containers on the **same host** as Laravel. Gotenberg is **loopback only**.

| Catalog | Service | Port | App env |
| --- | --- | --- | --- |
| [gotenberg/](./gotenberg/) | DOCX / HTML → PDF | 3000 | `GOTENBERG_URL`, `DOC_PREVIEW_DRIVER` |

Default timezone for sidecars: **Europe/Samara** (`TZ` in `deploy/gotenberg/.env`).
