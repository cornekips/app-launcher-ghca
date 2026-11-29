# GHCA Systems — App Launcher

A self-hosted application launcher for GHCA Systems:

- **Public page** (`/`) — a split-screen page. The left side lists your internal
  applications as a searchable grid of icons/names (click to open). The right
  side is a branded panel for internal ads, announcements, or a banner image.
- **Admin panel** (`/admin`) — password + mandatory TOTP two-factor login, used to
  manage applications (name, URL, icon, order, visibility) and the right-hand
  communications panel (banner image + sanitized HTML block).

Built as a small, dependency-light PHP/Composer package with no JS build step,
so it can be deployed on Plesk (or any Apache+PHP-FPM+MySQL host) by running
`composer install` on the server. See [DEPLOYMENT.md](DEPLOYMENT.md) for Plesk
setup and [SECURITY.md](SECURITY.md) for the security/compliance posture.

## Requirements

- PHP 8.1+ with `pdo_mysql`, `gd`, `fileinfo`, `mbstring`, `json` extensions
- MySQL or MariaDB (5.7+/10.3+)
- Composer 2.x

## Local setup

```bash
composer install
cp .env.example .env
# edit .env with your database credentials
php bin/migrate.php
php bin/create-admin.php
```

Then point your web server's document root at the `public/` directory (see
DEPLOYMENT.md), or run PHP's built-in server for local testing:

```bash
php -S localhost:8000 -t public
```

Visit `http://localhost:8000/` for the launcher and `/admin/login` for the
admin panel. On first login you'll be walked through TOTP 2FA enrollment
(scan the QR code with an authenticator app).

## Project layout

```
bin/            CLI scripts (migrate, create-admin) — never exposed over HTTP
config/         Environment-driven configuration
database/       SQL migrations, applied in order by bin/migrate.php
public/         Web server document root (front controller + static assets)
src/            Application code (PSR-4 autoloaded under Ghca\Platforms\)
storage/        Logs and HTMLPurifier cache (writable, outside the web root)
templates/      PHP view templates (outside the web root)
```

Only `public/` is ever reachable over HTTP. Everything else is included by
PHP, which is why a misconfigured document root is covered by a deny-all
`.htaccess` at the project root as a defense-in-depth measure.

## Adding admins

There is intentionally no self-service "create admin" web form — additional
admin accounts are created from the server via:

```bash
php bin/create-admin.php
```

This keeps account creation off the public attack surface entirely. Each
admin manages their own password and 2FA reset from **My Account** once
logged in.
