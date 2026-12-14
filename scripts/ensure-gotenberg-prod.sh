#!/usr/bin/env bash
# Ops: install Docker if missing, start loopback Gotenberg, ensure app env, smoke PDF.
# Intended to run on the traklo-prod self-hosted runner (or SSH as app user).
# Usage:
#   bash scripts/ensure-gotenberg-prod.sh
#   APP_DIR=/var/www/www-root/data/www/traklo.pro bash scripts/ensure-gotenberg-prod.sh
set -euo pipefail

APP_DIR="${APP_DIR:-${PROD_APP_DIR:-/var/www/www-root/data/www/traklo.pro}}"
GOTENBERG_DIR="${APP_DIR}/deploy/gotenberg"
PHP_BIN="${PHP_BIN:-/usr/bin/php}"
GOTENBERG_URL_DEFAULT='http://127.0.0.1:3000'
MARKER_OK='GOTENBERG_PROD_OK'

log() { printf '%s\n' "$*"; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

need_cmd() {
  command -v "$1" >/dev/null 2>&1
}

run_docker() {
  if need_cmd docker && docker info >/dev/null 2>&1; then
    docker "$@"
    return
  fi
  if need_cmd sudo && sudo -n docker info >/dev/null 2>&1; then
    sudo -n docker "$@"
    return
  fi
  die "docker is installed but not usable without interactive sudo"
}

compose() {
  local -a files=(-f docker-compose.prod.yml)
  if run_docker compose version >/dev/null 2>&1; then
    run_docker compose "${files[@]}" "$@"
    return
  fi
  if need_cmd docker-compose; then
    if docker info >/dev/null 2>&1; then
      docker-compose "${files[@]}" "$@"
    else
      sudo -n docker-compose "${files[@]}" "$@"
    fi
    return
  fi
  die "docker compose / docker-compose unavailable"
}

upsert_env_kv() {
  local key="$1"
  local val="$2"
  local env_file="$3"
  if grep -q "^${key}=" "$env_file"; then
    awk -v k="$key" -v v="$val" 'BEGIN{FS=OFS="="} $1==k {$0=k"="v} {print}' "$env_file" > "${env_file}.traklo.tmp"
    mv "${env_file}.traklo.tmp" "$env_file"
  else
    printf '\n%s=%s\n' "$key" "$val" >> "$env_file"
  fi
}

install_docker_if_missing() {
  if need_cmd docker && (docker info >/dev/null 2>&1 || sudo -n docker info >/dev/null 2>&1); then
    log "==> docker already usable: $(run_docker --version 2>/dev/null | head -1 || echo present)"
    return 0
  fi

  log "==> docker missing or not usable — attempting install"

  if ! need_cmd sudo || ! sudo -n true >/dev/null 2>&1; then
    die "cannot install docker: passwordless sudo unavailable (install docker on host, add runner user to docker group)"
  fi

  if need_cmd apt-get; then
    sudo -n apt-get update -y
    # Prefer docker.io + compose plugin on Debian/Ubuntu (ISPmanager hosts).
    if ! sudo -n DEBIAN_FRONTEND=noninteractive apt-get install -y docker.io docker-compose-v2 \
      && ! sudo -n DEBIAN_FRONTEND=noninteractive apt-get install -y docker.io docker-compose; then
      log "==> apt packages failed — trying get.docker.com"
      curl -fsSL https://get.docker.com | sudo -n sh
    fi
  else
    curl -fsSL https://get.docker.com | sudo -n sh
  fi

  sudo -n systemctl enable --now docker 2>/dev/null || sudo -n service docker start 2>/dev/null || true

  # Runner user needs docker socket access without re-login when possible.
  if id -nG "$(id -un)" 2>/dev/null | grep -qw docker; then
    :
  else
    sudo -n usermod -aG docker "$(id -un)" || true
  fi

  if ! (docker info >/dev/null 2>&1 || sudo -n docker info >/dev/null 2>&1); then
    die "docker installed but daemon not reachable"
  fi

  log "==> docker installed: $(run_docker --version | head -1)"
}

ensure_app_env() {
  [[ -f "${APP_DIR}/.env" ]] || die "missing ${APP_DIR}/.env"
  log "==> ensure DOC_PREVIEW / GOTENBERG keys in app .env"
  upsert_env_kv DOC_PREVIEW_DRIVER gotenberg "${APP_DIR}/.env"
  upsert_env_kv GOTENBERG_URL "${GOTENBERG_URL_DEFAULT}" "${APP_DIR}/.env"
  upsert_env_kv GOTENBERG_TIMEOUT 60 "${APP_DIR}/.env"
  # Keep php-fpm (www-root) able to read .env; never echo secrets.
  chown admtr4kl0:www-root "${APP_DIR}/.env" 2>/dev/null || true
  chmod 640 "${APP_DIR}/.env" 2>/dev/null || true

  log "==> php artisan config:clear (+ re-cache for prod)"
  (
    cd "$APP_DIR"
    "$PHP_BIN" artisan config:clear
    "$PHP_BIN" artisan config:cache
  )
}

start_gotenberg() {
  [[ -d "$GOTENBERG_DIR" ]] || die "missing ${GOTENBERG_DIR} — tip deploy must include deploy/gotenberg"
  cd "$GOTENBERG_DIR"
  if [[ ! -f .env ]]; then
    cp .env.example .env
  fi
  log "==> pull + up Gotenberg (docker-compose.prod.yml)"
  compose pull
  compose up -d
  compose ps
}

wait_health() {
  local i
  for i in $(seq 1 30); do
    if curl -fsS -o /dev/null "${GOTENBERG_URL_DEFAULT}/health"; then
      log "==> gotenberg health OK (attempt ${i})"
      return 0
    fi
    sleep 2
  done
  die "Gotenberg /health failed after wait"
}

smoke_pdf() {
  local tmp html out magic
  tmp="$(mktemp -d)"
  html="${tmp}/index.html"
  out="${tmp}/smoke.pdf"
  printf '%s\n' '<!doctype html><html><body><h1>traklo gotenberg smoke</h1></body></html>' > "$html"
  log "==> smoke HTML→PDF via /forms/chromium/convert/html"
  curl -fsS -o "$out" \
    -F "files=@${html};type=text/html;filename=index.html" \
    "${GOTENBERG_URL_DEFAULT}/forms/chromium/convert/html"
  magic="$(head -c 5 "$out" || true)"
  if [[ "$magic" != '%PDF-' ]]; then
    rm -rf "$tmp"
    die "smoke convert did not return PDF (magic=${magic})"
  fi
  log "==> smoke PDF OK bytes=$(wc -c < "$out" | tr -d ' ')"
  rm -rf "$tmp"
}

log "==> ensure-gotenberg-prod APP_DIR=${APP_DIR} user=$(id -un) host=$(hostname)"
[[ -d "$APP_DIR" ]] || die "APP_DIR missing: ${APP_DIR}"

install_docker_if_missing
start_gotenberg
wait_health
ensure_app_env
smoke_pdf

log "${MARKER_OK}"
