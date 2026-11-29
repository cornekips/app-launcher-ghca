#!/usr/bin/env bash
# Run by Plesk after each Git deployment (Git > Repository Settings > Additional deployment actions):
#   bash bin/deploy.sh
set -euo pipefail
cd "$(dirname "$0")/.."

if [ ! -f .env ]; then
  echo "ERROR: .env is missing on the server. Create it from .env.example first." >&2
  exit 1
fi

if command -v composer >/dev/null 2>&1; then
  COMPOSER=(composer)
else
  COMPOSER=(plesk bin composer)
fi

"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction
php bin/migrate.php
mkdir -p storage/logs storage/cache/htmlpurifier public/assets/uploads
echo "Deploy complete: $(git rev-parse --short HEAD 2>/dev/null || echo unknown)"
