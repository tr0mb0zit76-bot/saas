#!/usr/bin/env bash
# Deploy Traklo Pro on the production host (ISPmanager path).
# Usage (on the server, from app root):
#   bash scripts/deploy-prod.sh [git-ref]
#   WITH_MAINTENANCE=1 bash scripts/deploy-prod.sh [git-ref]   # rare schema-breaking deploys
# Default ref: current upstream branch, or main.
# git-ref may be a branch/tag name or a commit SHA (7–40 hex).
#
# Why no artisan down by default: shared host — down brands platform + every tenant
# with Laravel 503. Routine pull/composer/build/migrate/cache stays online.
set -euo pipefail

# DEPLOY_ROOT: when the script is bootstrapped from /tmp, dirname would be wrong.
ROOT="${DEPLOY_ROOT:-$(cd "$(dirname "$0")/.." && pwd)}"
cd "$ROOT"

if [[ ! -f .env ]]; then
  echo "Missing .env — refuse to deploy." >&2
  exit 1
fi

APP_ENV="$(grep -E '^APP_ENV=' .env | head -1 | cut -d= -f2- | tr -d '"' || true)"
if [[ "$APP_ENV" == "local" || "$APP_ENV" == "testing" ]]; then
  echo "Refusing deploy: APP_ENV=${APP_ENV}." >&2
  exit 1
fi

if [[ ! -d .git ]]; then
  echo "Missing .git — init production git first." >&2
  exit 1
fi

REF="${1:-}"
if [[ -z "$REF" ]]; then
  REF="$(git rev-parse --abbrev-ref HEAD 2>/dev/null || true)"
  if [[ -z "$REF" || "$REF" == "HEAD" ]]; then
    REF="main"
  fi
fi
REF="${REF#refs/heads/}"
REF="${REF#refs/tags/}"

PHP_BIN="${PHP_BIN:-/usr/bin/php}"
CONFIG_CACHE="bootstrap/cache/config.php"
CONFIG_BACKUP="$(mktemp)"
# Opt-in only: WITH_MAINTENANCE=1 for breaking schema deploys. Default stays live (no 503).
WITH_MAINTENANCE="${WITH_MAINTENANCE:-0}"
MAINTENANCE=0

cleanup() {
  local code=$?
  if [[ "$MAINTENANCE" -eq 1 ]]; then
    "$PHP_BIN" artisan up >/dev/null 2>&1 || true
  fi
  rm -f "$CONFIG_BACKUP"
  exit "$code"
}
trap cleanup EXIT

reload_php_fpm() {
  if command -v systemctl >/dev/null 2>&1; then
    sudo systemctl reload php8.3-fpm 2>/dev/null || sudo systemctl reload php-fpm 2>/dev/null || true
  fi
}

verify_cached_config() {
  "$PHP_BIN" artisan tinker --execute="
    \$db = (string) config('database.default');
    \$key = (string) config('app.key');
    if (\$db !== 'mysql' || \$key === '') {
      fwrite(STDERR, \"Bad config cache: database.default={\$db}, app.key_len=\".strlen(\$key).PHP_EOL);
      exit(1);
    }
    echo \"config_ok db={\$db}\".PHP_EOL;
  "
}

if [[ "${SKIP_GIT:-0}" == "1" ]]; then
  echo "==> skip git update (SKIP_GIT=1), HEAD=$(git rev-parse --short HEAD)"
else
  echo "==> git fetch / reset ${REF}"
  git fetch --prune origin
  if [[ "$REF" =~ ^[0-9a-fA-F]{7,40}$ ]]; then
    # Detached HEAD at commit — do not reset --hard origin/<sha> (not a branch).
    if ! git cat-file -e "${REF}^{commit}" 2>/dev/null; then
      git fetch --prune origin "$REF" 2>/dev/null || true
    fi
    FULL="$(git rev-parse --verify "${REF}^{commit}")"
    echo "==> checkout commit ${FULL}"
    git checkout -f "$FULL"
  else
    git fetch --prune origin "${REF}"
    git checkout -f "$REF"
    git reset --hard "origin/${REF}"
  fi
fi

if [[ "$WITH_MAINTENANCE" == "1" ]]; then
  echo "==> maintenance on (WITH_MAINTENANCE=1)"
  "$PHP_BIN" artisan down --retry=30 --secret=traklo-deploy >/dev/null
  MAINTENANCE=1
else
  echo "==> skip maintenance (set WITH_MAINTENANCE=1 for schema-breaking deploys)"
  # Clear leftover down from an interrupted prior WITH_MAINTENANCE deploy.
  "$PHP_BIN" artisan up >/dev/null 2>&1 || true
fi

echo "==> composer"
composer install --no-dev --optimize-autoloader --no-interaction

echo "==> frontend"
if [[ -f package-lock.json ]]; then
  npm ci
else
  npm install
fi
npm run build

echo "==> migrate"
"$PHP_BIN" artisan migrate --force

echo "==> storage link"
"$PHP_BIN" artisan storage:link --force 2>/dev/null || "$PHP_BIN" artisan storage:link || true

# Apex marketing: open TrakloLanding + ShowcaseFeatureShot (prod .env had COMING_SOON=true).
# Re-close later: set SHOWCASE_COMING_SOON=true here and remove this upsert block.
echo "==> open showcase landing (SHOWCASE_COMING_SOON=false)"
if grep -q '^SHOWCASE_COMING_SOON=' .env; then
  sed -i 's|^SHOWCASE_COMING_SOON=.*|SHOWCASE_COMING_SOON=false|' .env
else
  printf '\nSHOWCASE_COMING_SOON=false\n' >> .env
fi

# Print preview: ensure Gotenberg env keys exist (no secrets; loopback default).
# Do not overwrite an existing GOTENBERG_URL (operator may point elsewhere).
upsert_env_if_missing() {
  local key="$1"
  local val="$2"
  if grep -q "^${key}=" .env; then
    return 0
  fi
  printf '\n%s=%s\n' "$key" "$val" >> .env
}

echo "==> ensure DOC_PREVIEW / GOTENBERG env (if missing)"
upsert_env_if_missing DOC_PREVIEW_DRIVER gotenberg
upsert_env_if_missing GOTENBERG_URL 'http://127.0.0.1:3000'
upsert_env_if_missing GOTENBERG_TIMEOUT 60

# Best-effort sidecar: pull/start loopback Gotenberg when Docker is available.
# Skip quietly when Docker is absent (shared host without compose) — ops can start later.
if [[ "${SKIP_GOTENBERG:-0}" != "1" ]] && command -v docker >/dev/null 2>&1; then
  echo "==> ensure Gotenberg sidecar (deploy/gotenberg)"
  set +e
  (
    cd "$ROOT/deploy/gotenberg" || exit 0
    if [[ ! -f .env ]]; then
      cp .env.example .env 2>/dev/null || true
    fi
    if command -v docker >/dev/null 2>&1 && docker compose version >/dev/null 2>&1; then
      docker compose -f docker-compose.prod.yml pull
      docker compose -f docker-compose.prod.yml up -d
    elif command -v docker-compose >/dev/null 2>&1; then
      docker-compose -f docker-compose.prod.yml pull
      docker-compose -f docker-compose.prod.yml up -d
    else
      echo "WARNING: docker found but compose unavailable — start Gotenberg manually (deploy/gotenberg/README.md)." >&2
    fi
    curl -fsS -o /dev/null -w "gotenberg_health HTTP %{http_code}\n" "http://127.0.0.1:3000/health" || \
      echo "WARNING: Gotenberg health check failed (container may still be starting)." >&2
  )
  set -e
else
  echo "==> skip Gotenberg sidecar (SKIP_GOTENBERG=1 or no docker; see deploy/gotenberg/README.md)"
fi

echo "==> caches"
if [[ -f "$CONFIG_CACHE" ]]; then
  cp -a "$CONFIG_CACHE" "$CONFIG_BACKUP"
fi
# config:cache clears then rewrites config.php — brief window; backup+verify below.
"$PHP_BIN" artisan config:cache
if ! verify_cached_config; then
  echo "config:cache produced unusable config — restoring previous cache" >&2
  if [[ -s "$CONFIG_BACKUP" ]]; then
    cp -a "$CONFIG_BACKUP" "$CONFIG_CACHE"
  else
    echo "No previous config.php backup to restore." >&2
    exit 1
  fi
  verify_cached_config
fi
"$PHP_BIN" artisan route:cache
"$PHP_BIN" artisan view:cache
"$PHP_BIN" artisan event:cache 2>/dev/null || true

echo "==> reload php-fpm (drop stale opcache of config.php)"
reload_php_fpm

echo "==> restart workers (best-effort)"
if command -v supervisorctl >/dev/null 2>&1; then
  sudo supervisorctl restart all || supervisorctl restart all || true
fi

if [[ "$MAINTENANCE" -eq 1 ]]; then
  echo "==> maintenance off"
  "$PHP_BIN" artisan up
  MAINTENANCE=0
fi

ORIENTUM_BOOK_ASSETS_SRC="database/seeders/data/orientum-aa-sales-book/assets"
if [[ -d "$ORIENTUM_BOOK_ASSETS_SRC" ]]; then
  echo "==> sync Orientum AA sales-book assets"
  # Never let listing/chown failures trip set -e.
  set +e
  seed_count="$(ls -1 "$ORIENTUM_BOOK_ASSETS_SRC" 2>/dev/null | wc -l | tr -d ' ')"
  echo "seed_assets=${seed_count}"
  for ORIENTUM_BOOK_ASSETS_DST in \
    "storage/app/private/sales-book-assets" \
    "storage/app/sales-book-assets" \
    "public/content-packs/orientum-aa-assets"
  do
    mkdir -p "$ORIENTUM_BOOK_ASSETS_DST"
    cp -f "$ORIENTUM_BOOK_ASSETS_SRC"/* "$ORIENTUM_BOOK_ASSETS_DST"/
    chmod -R a+rX "$ORIENTUM_BOOK_ASSETS_DST"
    chown -R www-root:www-root "$ORIENTUM_BOOK_ASSETS_DST"
    dst_count="$(ls -1 "$ORIENTUM_BOOK_ASSETS_DST" 2>/dev/null | wc -l | tr -d ' ')"
    echo "assets_dst=${ORIENTUM_BOOK_ASSETS_DST} count=${dst_count}"
  done
  "$PHP_BIN" artisan saas:sync-orientum-sales-book-assets
  "$PHP_BIN" artisan tinker --execute='echo "disk_root=".Storage::disk("local")->path("").PHP_EOL; echo "sample=".(Storage::disk("local")->exists("sales-book-assets/OmqkA73oTZruQ38pJKR7RMiebPPujV3bTfdDgnym.png") ? "yes" : "no").PHP_EOL; echo "files=".count(Storage::disk("local")->files("sales-book-assets")).PHP_EOL;'
  set -e
fi

ORIENTUM_BOOK_MARKER="database/seeders/data/orientum-aa-sales-book/.import-on-deploy"
if [[ -f "$ORIENTUM_BOOK_MARKER" ]]; then
  echo "==> import Orientum AA sales book cutover"
  if ! "$PHP_BIN" artisan saas:import-orientum-sales-book --tenant=orientum; then
    echo "WARNING: Orientum sales-book import failed (assets already synced if present)." >&2
  fi
  rm -f "$ORIENTUM_BOOK_MARKER"
fi

# Orientum 1C OData: persist process/env secrets into .env (no echo), then bind tenant connector.
upsert_env_kv() {
  local key="$1"
  local val="$2"
  if [[ -z "$val" ]]; then
    return 0
  fi
  if grep -q "^${key}=" .env; then
    # Avoid printing secret values; rewrite matching line in-place.
    awk -v k="$key" -v v="$val" 'BEGIN{FS=OFS="="} $1==k {$0=k"="v} {print}' .env > .env.traklo.tmp
    mv .env.traklo.tmp .env
  else
    printf '\n%s=%s\n' "$key" "$val" >> .env
  fi
}

if [[ -n "${ORIENTUM_ONE_C_BASE_URL:-}" && -n "${ORIENTUM_ONE_C_USERNAME:-}" && -n "${ORIENTUM_ONE_C_PASSWORD:-}" ]]; then
  echo "==> upsert Orientum ONE_C env keys into .env (values redacted)"
  upsert_env_kv ORIENTUM_ONE_C_BASE_URL "${ORIENTUM_ONE_C_BASE_URL}"
  upsert_env_kv ORIENTUM_ONE_C_USERNAME "${ORIENTUM_ONE_C_USERNAME}"
  upsert_env_kv ORIENTUM_ONE_C_PASSWORD "${ORIENTUM_ONE_C_PASSWORD}"
  # Keep ownership readable by php-fpm after rewrite.
  chown www-root:www-root .env 2>/dev/null || true
  echo "==> bind Orientum 1C OData (tenant settings, single-pub)"
  if ! "$PHP_BIN" artisan saas:bind-orientum-onec --tenant=orientum --smoke; then
    echo "WARNING: Orientum 1C OData bind/smoke failed." >&2
  fi
else
  echo "==> skip Orientum 1C bind (ORIENTUM_ONE_C_* not all set in process env)"
fi

GUIDE_PACKS_MARKER="database/content-packs/sales_book/.reinstall-guides-on-deploy"
if [[ -f "$GUIDE_PACKS_MARKER" ]]; then
  echo "==> reinstall user/admin guide content packs"
  if ! "$PHP_BIN" artisan saas:reinstall-guide-packs --reset; then
    echo "WARNING: guide packs reinstall failed." >&2
  fi
  rm -f "$GUIDE_PACKS_MARKER"
fi

echo "==> health"
"$PHP_BIN" artisan --version
curl -fsS -o /dev/null -w "HTTP %{http_code}\n" "${APP_URL:-https://traklo.pro}/up" || true

echo "Deploy done."
echo "DEPLOY_OK"
