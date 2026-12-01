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

## Weather banner (Parramatta)

The greeting row can show a forecast banner for Parramatta: 6am to 6pm today, and
tomorrow's 6am to 6pm from 6pm Sydney time. It is controlled by two settings in the
server `.env` (see `.env.example`):

| Setting | Values |
| --- | --- |
| `WEATHER_PROVIDER` | `off` (default: no banner), `sample` (made-up figures, labelled "Sample data, not a real forecast"), `openmeteo` (real forecast from Open-Meteo's free API) |
| `WEATHER_TIMEZONE` | Defaults to `Australia/Sydney`. Decides when "today" ends |

### Showing the real forecast (`openmeteo`)

1. **Check the server can fetch it first.** In Plesk, apps.ghca.com.au, **Scheduled
   Tasks > Add Task > Run a PHP script**, script path
   `/var/www/vhosts/apps.ghca.com.au/httpdocs/bin/weather-check.php`, PHP 8.4, then
   **Run Now** (no schedule needed, and it should not be scheduled: each run makes a real
   request to Open-Meteo). The first line of the output is `RESULT: OK` (followed by the day's
   range and the hour-by-hour list) or `RESULT: FAILED` with the reason, for example
   `HTTP 503`. The output is kept short because Plesk's dialog cuts long output. It does not
   change anything.
2. Add `WEATHER_PROVIDER=openmeteo` to the server `.env` (and `WEATHER_TIMEZONE=Australia/Sydney`).
3. Reload the launcher. The banner shows with the link "Weather data by Open-Meteo.com" under it.

How it behaves:

- **No account or API key.** The server asks `api.open-meteo.com` over HTTPS; the server needs
  outbound HTTPS to that address. The request sends only Parramatta's coordinates, never anything
  about visitors.
- **Cached** in `storage/cache/weather/` (git-ignored): a forecast is reused for 30 minutes, so
  the service is called at most a few dozen times a day however many people open the launcher
  (the free limit is 10,000 a day).
- **If the service is down or busy** (it answers 503 when overloaded), the last good forecast is
  still shown for up to 6 hours, and the service is not asked again for 5 minutes. After 6 hours
  with no good forecast, the banner is hidden. If the cache folder is not writable, the banner is
  hidden (and logged) rather than calling the service on every page view.
- **Treated as untrusted.** Only numbers are read from the reply and shown with fixed words
  and icons; oversized, odd or absurd replies are refused and the banner hides itself. See
  "Third-party weather data" in `SECURITY.md`.
- **The attribution link is required** by the data licence (CC BY 4.0,
  [licence](https://open-meteo.com/en/licence)); do not remove it.
- **Non-commercial use only.** Open-Meteo's free API may only be used for non-commercial purposes
  ([terms](https://open-meteo.com/en/terms)). This launcher is an internal staff tool and GHCA
  earns no money from it (stated by the project owner on 1 Dec 2026; Open-Meteo has not been asked
  to confirm). If that changes, or Open-Meteo says otherwise, switch to a paid plan
  ([pricing](https://open-meteo.com/en/pricing)) or another provider.

Another provider is a class implementing `Ghca\Platforms\Weather\WeatherProvider` (13 hourly
points from 6am to 6pm, plus the attribution text), registered in `Weather::provider()`; the page,
styles and tests do not need to change. For reference, the Bureau of Meteorology's website refuses
automated access; its options are anonymous FTP (under its copyright terms) or a paid Registered
User service. Browsers cannot call a weather service directly (the site's Content-Security-Policy
blocks it), which is why the server fetches and caches it.

Run the tests with `composer test` (or `php tests/weather_test.php`; no dependencies needed).

## Automated deployment from GitHub Releases

Publishing a GitHub Release runs `.github/workflows/release-deploy.yml`. It
points the `production` branch at the release tag, then calls Plesk's Git
webhook. Plesk pulls `production` into `/httpdocs` (files only), and you then
apply any new database migrations (see "After each release").

### One-time Plesk setup

1. **Websites & Domains > apps.ghca.com.au > Git > Add Repository > Remote Git
   hosting**. Repository URL: `git@github.com:cornekips/app-launcher-ghca.git`.
2. Copy the public SSH key Plesk shows and add it in GitHub under
   **Repo > Settings > Deploy keys** (read-only).
3. Branch `production`, deployment mode **Automatic**, deployment directory
   `/httpdocs` (NOT `/httpdocs/public`; the document root stays
   `httpdocs/public`). Leave **Enable post deployment actions** unticked: Plesk
   runs those in a restricted shell without PHP.
4. Copy Plesk's **Webhook URL** and save it in GitHub under
   **Repo > Settings > Secrets and variables > Actions** as `PLESK_WEBHOOK_URL`.
5. Create `.env` on the server from `.env.example` (it is never in Git).
6. **Scheduled Tasks > Add Task**: type **Run a PHP script**, script path
   `/var/www/vhosts/apps.ghca.com.au/httpdocs/bin/migrate.php`, PHP 8.4.
   Leave it without a regular schedule; you run it with **Run Now** (below).

User-uploaded images in `public/assets/uploads/` are git-ignored, so
deployments do not overwrite them.

### After each release

0. To release: **GitHub > Actions > Deploy release to Plesk > Run workflow**
   (branch `main`), enter a version such as `v0.1.0`. This creates the Release
   and updates `production`. (Publishing a Release by hand in the GitHub UI does
   the same.) If the webhook is not set up or is blocked, the run shows a
   warning; click **Pull now** in Plesk.
1. Plesk pulls the files within seconds of the webhook (or when you click Pull now).
2. If the release adds a new file in `database/migrations/`, click **Run Now**
   on the migrate task. The output should list the migration(s) applied. It is
   safe to run any time: with nothing new it prints "Nothing to migrate".
3. If `composer.lock` changed, press **Install** on the site's PHP Composer page.
   Dependencies are never reinstalled automatically.
4. Check https://apps.ghca.com.au loads.

### Cloudflare (Access / bot challenge) and the webhook

If the Plesk panel hostname is behind Cloudflare Access or a managed
challenge, GitHub's request to the webhook is blocked. Either:

- **Bypass for the webhook only (simplest):** add a Cloudflare WAF custom rule
  with action **Skip** (all remaining custom rules, managed rules and bot
  protection) for the exact path `/modules/git/public/web-hook.php`, and an
  Access policy with action **Bypass** for that same path. The webhook URL
  contains a secret token that Plesk checks.
- **Service token (stricter):** create a Cloudflare Access service token and
  save it as the GitHub secrets `CF_ACCESS_CLIENT_ID` and
  `CF_ACCESS_CLIENT_SECRET`. The workflow sends them as the
  `CF-Access-Client-Id` / `CF-Access-Client-Secret` headers. A WAF Skip rule is
  still needed if a bot challenge applies.
- **No automation:** skip the webhook, and click **Pull now** in Plesk after
  each release (the workflow then fails at the webhook step but `production` is
  still updated).

## Ongoing maintenance

- **Updates**: publish a release; Plesk pulls the files; run the migrate task
  if the release adds migrations (see "After each release").
- **Backups**: back up the database (Plesk's built-in DB backup) and
  `public/assets/uploads/` regularly; `.env` should be backed up securely
  and separately (it contains credentials).
- **Dependency updates**: periodically run `composer outdated` and `composer
  update` in a staging environment, commit the new `composer.lock`, release,
  then press **Install** on the Plesk PHP Composer page.
- **Log rotation**: `storage/logs/app.log` grows over time; configure
  logrotate or rotate manually per your retention policy (see SECURITY.md).
