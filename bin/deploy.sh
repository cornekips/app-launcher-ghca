#!/usr/bin/env bash
# Run by Plesk after each Git deployment (Git > Repository Settings > Additional deployment actions):
#   bash bin/deploy.sh
# Plesk runs this with a minimal PATH, so set one explicitly and avoid external tools for path logic.
set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:/usr/local/psa/bin:/opt/plesk/php/8.3/bin:/opt/plesk/php/8.2/bin:/opt/plesk/php/8.1/bin"

SCRIPT_DIR="$(cd "${BASH_SOURCE[0]%/*}" && pwd)"
cd "$SCRIPT_DIR/.."
echo "Deploying in: $(pwd)"

if [ ! -f .env ]; then
  echo "ERROR: .env is missing in $(pwd). Create it from .env.example first." >&2
  exit 1
fi

COMPOSER=()
if command -v composer >/dev/null 2>&1; then
  COMPOSER=(composer)
else
  # Plesk ships Composer as a .phar rather than a command on PATH.
  for phar in /usr/lib64/plesk-9.0/composer.phar /usr/lib/plesk-9.0/composer.phar \
              /opt/psa/var/modules/composer/composer.phar /usr/local/bin/composer.phar "$HOME/composer.phar"; do
    if [ -f "$phar" ]; then
      COMPOSER=(php "$phar")
      break
    fi
  done
fi

if [ "${#COMPOSER[@]}" -eq 0 ]; then
  echo "ERROR: Composer not found (looked on PATH and in the Plesk folders)." >&2
  exit 1
fi
echo "Using: ${COMPOSER[*]} (php $(php -r 'echo PHP_VERSION;'))"

"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction
php bin/migrate.php
mkdir -p storage/logs storage/cache/htmlpurifier public/assets/uploads
echo "Deploy complete."
