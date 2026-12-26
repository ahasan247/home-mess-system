#!/usr/bin/env bash
# Manual deployment; NO migrations or tests. Backup before code update.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/.."
if [[ ! -f .env || ! -f artisan || ! -d .git ]]; then
  echo "Not a configured Home Mess project." >&2; exit 1
fi
if [[ "$(git branch --show-current)" != "ahasan" ]]; then
  echo "Checkout ahasan branch first." >&2; exit 1
fi
if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
  echo "Tracked files have local changes; refusing deployment." >&2; exit 1
fi
echo "Creating pre-deployment SQL backup..."
php scripts/backup-db.php
php artisan down --retry=60
trap 'php artisan up' EXIT
git pull --ff-only origin ahasan
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php artisan optimize:clear
php artisan config:cache
php artisan view:cache
echo "Finished deploying. Maintenance mode will be disabled."
