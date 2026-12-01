# Security & Compliance Posture

## Scope

This application is an **internal application launcher and announcement
board**. It stores: application names/URLs/icons, a single banner +
HTML announcement block, admin account credentials (hashed), and an audit
log of admin actions. **It does not collect, store, or process patient
data, PHI, or any clinical/health record data** — end users are not
authenticated by this app at all; they simply see a list of links. Treat it
as infrastructure adjacent to a healthcare environment, not as a system of
record subject to HIPAA's Security Rule in its own right. That said, it is
built to a defense-in-depth standard appropriate for that environment,
and to support the technical controls a SOC 2 (Security) audit typically
expects of internal tooling.

## Controls implemented

### Access control & authentication
- No public self-registration for admin accounts — created only via
  `bin/create-admin.php` on the server (CLI-only attack surface).
- Passwords hashed with Argon2id (falls back to bcrypt if Argon2id is
  unavailable on the PHP build), minimum 12 characters enforced at creation
  and change time.
- **Mandatory TOTP two-factor authentication** for every admin account,
  enforced on first login before any admin functionality is reachable.
  QR codes are generated locally (no data sent to a third-party QR API —
  the shared secret never leaves the server/browser).
- Per-account, self-service password change and 2FA reset (step-up
  re-authentication with current password required for both).
- Admins can be deactivated (`is_active`) without deleting their audit
  trail.

### Session management
- Session cookies are `HttpOnly`, `Secure` (when served over HTTPS), and
  `SameSite=Strict`.
- Session ID is regenerated on every privilege transition (password OK →
  pending 2FA → fully authenticated) to prevent session fixation.
- Idle timeout (default 20 minutes) and absolute session lifetime (default
  8 hours), both configurable via `.env`.
- A distinct "pending" (partial-auth) session state exists between password
  verification and 2FA verification, expiring after 5 minutes.

### Brute-force protection
- Login attempts are throttled per username+IP pair (default: 5 failed
  attempts locks that pair out for 15 minutes), applied identically to
  unknown usernames so lockout behavior cannot be used to enumerate valid
  accounts.
- Generic "Invalid username or password" message — never confirms which
  field was wrong or whether the account exists.

### Input validation & output encoding
- All database access uses parameterized queries (PDO prepared statements,
  `PDO::ATTR_EMULATE_PREPARES` disabled) — no string-concatenated SQL.
- All dynamic output is HTML-escaped by default (`htmlspecialchars` via the
  `h()` helper). The **only** exception is the admin-authored communications
  HTML block, which is deliberately sanitized through HTMLPurifier at
  **save** time (not render time) with a strict allow-list (basic text
  formatting, links, lists, images, tables; no `<script>`, no event
  handlers, no inline styles beyond a small color/typography allow-list,
  and only `http`/`https`/`mailto` URI schemes).
- All URLs (app links, banner links) are validated with `FILTER_VALIDATE_URL`
  plus an explicit `http(s)://` scheme check, blocking `javascript:`/`data:`
  URI injection.
- CSRF protection on every state-changing request (`POST`), using a
  per-session token verified with `hash_equals`.

### File upload handling
- Uploaded images (app icons, banner) are validated by real MIME sniffing
  (`finfo`, not the client-supplied `Content-Type`) and by successfully
  decoding as an image (`getimagesize`).
- Every accepted image is **re-encoded** through GD (not simply moved),
  which strips EXIF metadata and any non-image payload that might be
  smuggled inside a polyglot file, and guarantees the stored bytes match
  the claimed format.
- Only PNG/JPEG/WEBP are accepted; max dimensions and max file size
  (default 2 MB, configurable) are enforced.
- Stored filenames are server-generated random hex strings — never derived
  from user input — preventing path traversal or overwrite attacks.
- The uploads directory has PHP execution disabled at the web-server level
  (`.htaccess`), so even a successfully smuggled script could not execute.

### Transport & headers
- HTTP → HTTPS redirect enforced in the front controller when
  `APP_FORCE_HTTPS=true`.
- `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`,
  `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`,
  a restrictive `Permissions-Policy`, and a `Content-Security-Policy` that
  disallows inline scripts/styles and any third-party script/style/image
  origins are set on every response.
- No inline `<script>`/`onclick=` handlers anywhere in the codebase — all
  JS ships as separate same-origin files, compatible with the strict CSP.

### Third-party weather data (optional banner)
The launcher can show a Parramatta forecast from Open-Meteo (`WEATHER_PROVIDER=openmeteo`;
off by default). It is fetched by the server, never by visitors' browsers, and is treated as
untrusted input, so a faulty or compromised service cannot put content on the page:

- **Nothing the service sends reaches the page as text or markup.** Only numbers are read (the
  hour, temperature, chance of rain and a weather code), each as a real JSON number, rounded
  to whole numbers, and shown with fixed words and icons from the app's own lists. Everything
  else in the reply is ignored, and the page output is escaped as well.
- **Strict checks.** A reply with anything unusual gives no forecast and the banner hides
  itself: wrong types, non-finite or absurd numbers (temperature outside -20 to 60 C, rain
  chance outside 0 to 100), more than 200 hourly entries, deeply nested data, or odd time
  values.
- **Resource limits.** HTTPS only with certificate checks always on; redirects are not
  followed; replies are cut off at 256 KB (a real one is about 4 KB) so a huge or endless reply
  cannot use up the server's memory; short timeouts (2 s to connect, 4 s in total); a forecast
  is reused for 30 minutes; after a failure the service is not asked again for 5 minutes.
- **Cache.** Only the validated whole numbers and icon words are stored. On reading, a cache file
  that is too big, or whose contents fail the same checks, is ignored.
- **Nothing private is sent.** The request holds only Parramatta's coordinates and a generic
  user-agent name: no cookies, credentials or visitor information.
- **The browser never contacts the weather service.** The Content-Security-Policy would block
  it. The only link to Open-Meteo is the attribution link its licence requires (it opens in a
  new tab with `rel="noopener noreferrer"`); like any external link, visitors who click it
  depend on that website's own security.
- **Known limit:** plausible but wrong figures (for example 25 degrees when it is 20) cannot be
  detected without a second source, so a compromised service could show wrong numbers.
- `tests/weather_test.php` includes a deliberately hostile fake service and hostile replies.

### Auditability
- Every authentication event (login success/failure/lockout, 2FA
  enrollment/failure, logout, password change, 2FA reset) and every
  content change (app created/updated/deleted, communications updated) is
  written to an append-only `audit_log` table with actor, action, entity,
  IP address, user agent, and timestamp.
- The admin panel exposes a read-only Audit Log view of the most recent 200
  events; the underlying table retains everything for your chosen retention
  period (align with your organization's log-retention policy — commonly
  90 days to 1 year for SOC 2).

### Secrets & configuration
- All secrets (DB credentials) live in `.env`, which is excluded from
  version control, denied by the web server, and outside the document root.
- Database errors are logged server-side only; the client never sees stack
  traces, queries, or connection strings (`APP_ENV=production` disables
  `display_errors`).

## Known limitations & recommended additional layers

These are intentionally out of scope for the application itself and should
be provided by your hosting/network layer:

- **Network-level rate limiting / WAF**: the built-in login throttle is
  per-username; for broad IP-based brute force or credential stuffing
  protection, put this behind Cloudflare (or Plesk's Fail2ban/ModSecurity
  extensions).
- **Centralized log shipping**: `storage/logs/app.log` and the `audit_log`
  table are local; for SOC 2 monitoring, ship them to your SIEM/log
  aggregator and alert on repeated `login_failed`/`login_locked_out`
  events.
- **Automated dependency scanning**: run `composer audit` (or a CI job)
  periodically against `composer.lock` to catch known CVEs in the four
  runtime dependencies.
- **Backup encryption & offsite storage**: covered by your Plesk/hosting
  backup policy, not by this application.
- **Formal access review**: since admin accounts are created via CLI,
  maintain your own record (e.g. a ticket/change log) of who has server
  access to run `bin/create-admin.php`, as that is the effective admin
  provisioning control.

## Reporting a concern

If you discover a vulnerability in this codebase, report it to your
internal security contact before any public disclosure — this repository
is currently unpublished/internal software.
