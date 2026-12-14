# Gotenberg sidecar (DOCX → PDF)

Loopback LibreOffice convert for print-form browser preview (`DocxPdfPreviewService`) and HTML→PDF (`LeadProposalPdfService`). Bound to **127.0.0.1** only — not exposed publicly.

App `.env` (see repo root `.env.example`):

```env
DOC_PREVIEW_DRIVER=gotenberg
GOTENBERG_URL=http://127.0.0.1:3000
GOTENBERG_TIMEOUT=60
```

Lab scripts (`scripts/apply-saas-lab-env.*`) upsert these keys when missing. Prod deploy (`scripts/deploy-prod.sh`) upserts them if absent and best-effort `docker compose up` for this sidecar.

## Local (saas.local / OSPanel)

```bash
cd deploy/gotenberg
cp -n .env.example .env
docker compose -f docker-compose.local.yml up -d
curl -fsS http://127.0.0.1:3000/health
```

Then from app root:

```bash
./scripts/apply-saas-lab-env.sh saas.local   # or pwsh -File scripts/apply-saas-lab-env.ps1
php artisan config:clear
```

## Prod (traklo.pro)

```bash
cd /var/www/www-root/data/www/traklo.pro/deploy/gotenberg
cp -n .env.example .env
docker compose -f docker-compose.prod.yml up -d
curl -fsS http://127.0.0.1:3000/health
```

Ensure app `.env` has `DOC_PREVIEW_DRIVER` / `GOTENBERG_URL` / `GOTENBERG_TIMEOUT`, then `php artisan config:clear` (or let `deploy-prod.sh` re-cache).

Smoke: order print-workflow «Предпросмотр» → PDF in browser iframe (not DOCX download).

## Notes

- Image: `gotenberg/gotenberg:8` (same as v5).
- No auth secrets — loopback only. Do not publish `:3000` on a public interface.
- If Docker is unavailable on the host, start Gotenberg elsewhere and point `GOTENBERG_URL` at that API.
