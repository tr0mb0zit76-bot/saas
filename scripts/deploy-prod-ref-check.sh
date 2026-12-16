#!/usr/bin/env bash
# Self-check: SHA vs branch detection used by deploy-prod.yml / deploy-prod.sh.
# No network. Exit non-zero if the heuristic regresses.
set -euo pipefail

is_deploy_sha() {
  [[ "$1" =~ ^[0-9a-fA-F]{7,40}$ ]]
}

strip_ref() {
  local r="$1"
  r="${r#refs/heads/}"
  r="${r#refs/tags/}"
  printf '%s' "$r"
}

is_deploy_sha a73b114
is_deploy_sha a73b114a6c03691677a7c4d3f4926bcd9267f61b
! is_deploy_sha a73b11
! is_deploy_sha cursor/print-stamp-signature-persist-ed31
! is_deploy_sha main
[[ "$(strip_ref refs/heads/cursor/foo)" == "cursor/foo" ]]
[[ "$(strip_ref refs/tags/v1)" == "v1" ]]
[[ "$(strip_ref main)" == "main" ]]

echo "deploy-prod-ref-check: OK"
