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

# Locate PHP: honour PHP_BIN, then PATH, then the newest Plesk-provided PHP (>= 8.1 is required).
PHP_CMD="${PHP_BIN:-}"
if [ -z "$PHP_CMD" ] && command -v php >/dev/null 2>&1; then
  PHP_CMD="$(command -v php)"
fi
if [ -z "$PHP_CMD" ]; then
  for candidate in /opt/plesk/php/*/bin/php; do
    [ -x "$candidate" ] && PHP_CMD="$candidate"   # glob is sorted, so the last match is the newest
  done
fi
if [ -z "$PHP_CMD" ]; then
  echo "ERROR: php not found (checked PATH and /opt/plesk/php/*/bin/php)." >&2
  {
    echo "--- diagnostics ---"
    echo "user: $(id -un 2>&1) | shell: $SHELL | HOME: ${HOME:-unset}"
    echo "cwd: $(pwd)"
    for d in /opt/plesk/php /usr/bin /usr/local/bin /opt; do
      echo "[$d] $(ls "$d" 2>&1 | tr '\n' ' ' | cut -c1-300)"
    done
    echo "php-ish files: $(ls -d /usr/bin/php* /usr/local/bin/php* /opt/plesk/php/*/bin/php* /opt/cpanel/*/root/usr/bin/php* 2>/dev/null | tr '\n' ' ')"
  } >&2
  exit 1
fi
php() { "$PHP_CMD" "$@"; }
echo "PHP $(php -r 'echo PHP_VERSION;') ($PHP_CMD)"

# --- Dependencies: only reinstall when composer.lock changed since the last install ---
LOCK_HASH="$(php -r 'echo md5_file("composer.lock");')"
INSTALLED_HASH=""
if [ -f vendor/.composer-lock-hash ]; then
  INSTALLED_HASH="$(cat vendor/.composer-lock-hash)"
elif [ -f vendor/autoload.php ]; then
  # First automated deploy on a server that was set up by hand: adopt the existing vendor/.
  echo "$LOCK_HASH" > vendor/.composer-lock-hash
  INSTALLED_HASH="$LOCK_HASH"
fi

if [ -f vendor/autoload.php ] && [ "$LOCK_HASH" = "$INSTALLED_HASH" ]; then
  echo "composer.lock unchanged; skipping composer install."
else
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
    echo "ERROR: dependencies need installing (composer.lock changed or vendor/ missing) but Composer was not found." >&2
    echo "Install them via Plesk's PHP Composer page, then re-run the deployment." >&2
    exit 1
  fi
  echo "Using: ${COMPOSER[*]}"
  "${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction
  echo "$LOCK_HASH" > vendor/.composer-lock-hash
fi

php bin/migrate.php
mkdir -p storage/logs storage/cache/htmlpurifier public/assets/uploads
echo "Deploy complete."
