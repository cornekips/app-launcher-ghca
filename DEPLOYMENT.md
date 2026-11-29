# Deploying to Plesk

## 1. Create the site and database

1. In Plesk, create (or select) the domain/subdomain for this launcher
   (e.g. `apps.ghca.example.com`).
2. **Databases → Add Database**: create a MySQL/MariaDB database and a
   dedicated database user with access to *only* that database (least
   privilege — do not reuse a shared/admin DB user).
3. **Hosting Settings → Document root**: set it to `public` (i.e.
   `httpdocs/public` or wherever you upload the project, `+ /public`). This is
   what keeps `src/`, `config/`, `storage/`, `templates/`, `vendor/`, and
   `.env` outside the web-reachable path.
4. **SSL/TLS Certificates**: issue a Let's Encrypt (or other) certificate and
   enable **"Redirect from HTTP to HTTPS"** — the app also self-redirects if
   `APP_FORCE_HTTPS=true`, so this is belt-and-suspenders.
5. **PHP Settings**: select PHP 8.1+ (FPM application served by nginx/Apache,
   the Plesk default), and confirm the `pdo_mysql`, `gd`, `fileinfo`,
   `mbstring`, and `json` extensions are enabled (they usually are by
   default).

## 2. Upload the code

Upload the project (excluding `vendor/` and `.env`, which are generated on
the server) to the domain's root folder, e.g. via Git (Plesk's **Git**
extension) or SFTP. The domain root should contain `public/`, `src/`,
`composer.json`, etc. — the same layout as this repository.

## 3. Install dependencies

Via Plesk's **Scheduled Tasks** "Run once now", the **Composer** extension
UI, or SSH:

```bash
cd /var/www/vhosts/<your-domain>/<project-root>
composer install --no-dev --optimize-autoloader
```

## 4. Configure environment

```bash
cp .env.example .env
```

Edit `.env` and set:

- `APP_URL` to your real public URL
- `APP_ENV=production`
- `DB_*` to the database created in step 1
- `TOTP_ISSUER` to your organization's display name (shown in authenticator apps)

`.env` must **never** be committed to version control or placed under
`public/`. Restrict its file permissions to the web server user only
(`chmod 640 .env`).

## 5. Run migrations and create the first admin

```bash
php bin/migrate.php
php bin/create-admin.php
```

`bin/create-admin.php` is interactive and asks for a username, email, and a
password (minimum 12 characters). Run it again any time you need to add
another admin — there is no web-based admin signup by design.

## 6. Set filesystem permissions

The web server user (commonly the Plesk site's dedicated system user) needs
write access to:

- `storage/logs/`
- `storage/cache/htmlpurifier/`
- `public/assets/uploads/`

```bash
chmod 750 storage/logs storage/cache/htmlpurifier public/assets/uploads
```

Everything else can remain read-only for the web server user.

## 7. Verify

- Visit `https://your-domain/` — you should see the (initially empty) app
  launcher with the communications panel on the right.
- Visit `https://your-domain/admin/login`, sign in with the account from
  step 5, complete the TOTP enrollment, then add your first application and
  edit the communications panel.
- Confirm `https://your-domain/.env`, `/composer.json`, `/src/...`, and
  `/vendor/...` all return 404/403 (they should be unreachable — this
  verifies the document root is correctly set to `public/`).

## Ongoing maintenance

- **Updates**: `git pull` (or re-upload), then `composer install --no-dev
  --optimize-autoloader`, then `php bin/migrate.php` if new migration files
  were added.
- **Backups**: back up the database (Plesk's built-in DB backup) and
  `public/assets/uploads/` regularly; `.env` should be backed up securely
  and separately (it contains credentials).
- **Dependency updates**: periodically run `composer outdated` and `composer
  update` in a staging environment, then redeploy — this closes the loop on
  upstream security patches for the small dependency set (phpdotenv,
  HTMLPurifier, otphp, bacon-qr-code).
- **Log rotation**: `storage/logs/app.log` grows over time; configure
  logrotate or rotate manually per your retention policy (see SECURITY.md).

## Automated deployment from GitHub Releases

Publishing a GitHub Release runs `.github/workflows/release-deploy.yml`, which
points the `production` branch at the release tag and calls Plesk's Git
webhook. Plesk then pulls `production` and runs `bash bin/deploy.sh`
(`composer install --no-dev`, then `php bin/migrate.php`).

One-time Plesk setup:

1. **Websites & Domains > apps.ghca.com.au > Git > Add Repository > Remote Git
   hosting**. Repository URL: `git@github.com:cornekips/app-launcher-ghca.git`.
2. Copy the public SSH key Plesk shows and add it in GitHub under
   **Repo > Settings > Deploy keys** (read-only).
3. Set the branch to `production`, deployment mode to **Automatic**, and the
   deployment path to `/httpdocs`.
4. In **Additional deployment actions** enter: `bash bin/deploy.sh`
5. Copy Plesk's **Webhook URL** and save it in GitHub under
   **Repo > Settings > Secrets and variables > Actions** as `PLESK_WEBHOOK_URL`.
6. Create `.env` on the server from `.env.example` (it is never in Git).

User-uploaded images in `public/assets/uploads/` are git-ignored, so deployments
do not overwrite them.
