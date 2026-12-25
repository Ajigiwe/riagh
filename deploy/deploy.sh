#!/usr/bin/env bash
set -euo pipefail

# riahgh — CLI / Cron Deploy Script
# Usage: bash deploy/deploy.sh [branch]
# Keeps storage/*, deploy/config.php, and uploaded images intact (gitignored).

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BRANCH="${1:-main}"
LOCK_FILE="${REPO_DIR}/storage/deploy.lock"
LOG_FILE="${REPO_DIR}/storage/deploy.log"

mkdir -p "${REPO_DIR}/storage"
exec 9>"${LOCK_FILE}"
if ! flock -n 9; then
  echo "Another deployment is already in progress."
  exit 1
fi

cd "${REPO_DIR}"
BEFORE="$(git rev-parse --short HEAD 2>/dev/null || echo 'none')"

echo "[riahgh] Fetching origin/${BRANCH}..."
git fetch --prune origin "${BRANCH}"

CHANGED_PHP="$(git diff --name-only HEAD "origin/${BRANCH}" -- '*.php' || true)"

echo "[riahgh] Updating working tree..."
git reset --hard "origin/${BRANCH}"
AFTER="$(git rev-parse --short HEAD)"

if command -v php >/dev/null 2>&1 && [[ -n "${CHANGED_PHP}" ]]; then
  echo "[riahgh] Running PHP syntax checks..."
  while IFS= read -r file; do
    [[ -f "${file}" ]] && php -l "${file}"
  done <<< "${CHANGED_PHP}"
fi

printf '{"at":"%s","ok":true,"provider":"cli","branch":"%s","from":"%s","to":"%s"}\n' \
  "$(date -Iseconds)" "${BRANCH}" "${BEFORE}" "${AFTER}" >> "${LOG_FILE}"

echo "[riahgh] Deployed ${BEFORE} -> ${AFTER} (${BRANCH})"
