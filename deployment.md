# Production deployment and handover

## Status and release gates

This is a deployment runbook, not evidence that production is deployed. The StackCP account was inspected read-only on 2026-12-10. It is a Web Hosting Basic Linux package located in London, UK, with a shared hosting environment and multiple unrelated site directories. StackCP explicitly warns that domains in the same package share an environment. Because Hazri contains sensitive employee data, prefer a separately isolated hosting package rather than placing it alongside the existing sites, and confirm the organization's data-residency/privacy requirements before uploading employee records.

Verified account facts (re-checked in the StackCP panel on 2026-12-12; nothing was changed in the panel):

- **PHP for the command line:** the plain `php` and `composer` commands over SSH use StackCP's cut-down system PHP (8.3.37). The full PHP builds are run by their full path, which is listed in the SSH login message. This release's `composer.lock` needs **PHP 8.4.1+**, so run Composer and Artisan with the 8.4 binary, for example `/path/from/motd/php84 $(command -v composer) install ...` and `/path/from/motd/php84 artisan migrate --force`. Do not use plain `php`, and do not bypass Composer's platform check.
- **Web PHP:** package version 8.4 (choices 8.0 to 8.6). PHP settings, shared by all 35 sites in the package and left unchanged: `upload_max_filesize` and `post_max_size` 128M, `max_execution_time` 300, `max_input_vars` 2500, `display_errors` off, ionCube off. These cover Hazri's 10 MB document and 2 MiB CSV limits.
- **Subdomain:** `hr.tahafaisal.me` serves `/home/sites/33b/1/11ace3fbe3/hazri/public`; the project root `hazri/` sits outside any public folder.
- **SSH:** `unimore.pk@ssh.gb.stackcp.com`, key-only, one key (`hazri-mac`) on the owner's Mac.
- **StackCDN sits in front of the site.** Dynamic cache is on but never stores responses that set a cookie; Hazri sends a session cookie and `Cache-Control: private, no-store`. Edge caching of `.pdf`/`.csv` by file extension does not apply because no Hazri download URL ends in an extension. Vite gives built CSS/JS hashed names, so the 1-hour CSS/JS edge cache does not serve stale assets.
- **Proxy handling (code change 2026-12-12):** `bootstrap/app.php` now trusts the CDN's `X-Forwarded-*` headers. Without it every visitor appears to have the CDN's IP, so the login limit of 5 attempts per minute would be shared by all staff, and HTTPS would not be detected for Secure cookies.
- **HTTPS redirect for Hazri only (code change 2026-12-12):** set `FORCE_HTTPS=true` in production `.env` after confirming `https://hr.tahafaisal.me/up` works and the CDN sends `X-Forwarded-Proto` (an HTTP request to `/login` should then redirect once to HTTPS, not loop). The package-wide Force HTTPS switch stays off for the other sites.
- **Git:** the project's remote is `https://github.com/leadgentaha/hazri` (branch `main`); StackCP also offers Git Version Control in the panel.

- The web PHP version is currently 8.4. Owner-provided SSH output from 2026-12-10 showed the default CLI PHP 8.3.37 and Composer 2.11.3 (see the CLI note above). The displayed CLI modules include `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `fileinfo`, `dom`, `gd`, and `zip`. Verify web-SAPI extension parity and run Composer platform checks against the release before deployment.
- SSH access is enabled and the owner has added a public key. The owner successfully authenticated from their Mac and ran read-only PHP/Composer checks. The private key and passphrase remain on the owner's Mac.
- Scheduled Tasks are available in the panel. This application currently has no scheduled tasks or queued job classes.
- The account shows MySQL-compatible database creation and management. The existing database was not reused. A separate empty database with the label `hazrihrms` has been created; StackCP appended its own suffix. The owner confirms the dedicated database password has been changed and stored privately. Do not copy connection values or secrets into tracked files. The panel shows up to 1 GB per database. The database server is MariaDB `10.11.19-MariaDB-log` (confirmed with `SELECT VERSION()`); phpMyAdmin 5.2.3 is the separate admin UI version.
- `tahafaisal.me` is attached to this package, and its document root is editable. Its current root is `tahafaisal`. The owner-authorized `hr.tahafaisal.me` subdomain has been created with document root `hazri/public`; this points to the new empty directory outside the existing `tahafaisal` public root. The parent domain uses StackCP nameservers and has wildcard SSL active.
- The package's Force HTTPS switch is disabled. It is package-wide; do not toggle it without assessing the impact on the other hosted websites.
- The panel offers manual file/database backups for download. Completed backups older than 12 hours are automatically removed; there were no existing backups. No scheduled or external backup destination was verified.
- The panel reports unlimited web space and bandwidth. Email service exists, but SMTP credentials, sender configuration, and delivery have not been tested.
- The package information lists its location as London, UK. Confirm the organization's data-residency and cross-border transfer requirements before production use.
- The account-home sibling directory `hazri/public` was created for the new subdomain. It is empty; no application files, `.env`, or employee data have been uploaded.
- StackCP automatically populated a database-password field during database creation. Set/reset the database password yourself in the panel and save it in your password manager before deployment. Do not send it in chat; it has not been added to an application environment file.
- A request to `https://hr.tahafaisal.me` completed with successful TLS certificate validation but returned HTTP 403; `http://hr.tahafaisal.me` also returned HTTP 403, with no HTTPS redirect. The document root is currently empty, so this is not an application health check. Before serving the application, verify the host/proxy HTTPS behavior and configure an HTTPS redirect scoped to this subdomain; do not enable package-wide Force HTTPS without assessing its effect on other sites.

Do not upload or point the subdomain at this application until the remaining host requirements are verified:

- Web PHP 8.4 meets the locked dependencies; the CLI must use the full-path PHP 8.4 binary (plain `php` is 8.3 and fails Composer's platform check). The CLI module list includes Laravel/PDO MySQL and PDF/file-handling extensions; verify web-SAPI parity and run Composer platform checks on the release.
- Application connection test using the dedicated MariaDB database; keep the password only in the private production `.env` and password manager.
- Composer/SSH access is available, but Composer installation of this release and Artisan migration execution have not yet been tested on the host.
- The private application root and new subdomain document root are prepared. Confirm that Laravel files can be uploaded with correct ownership/permissions and that only `hazri/public` is web-accessible.
- An HTTPS redirect scoped safely to Hazri, writable private application storage, working SMTP settings, and a tested backup/restore procedure with an off-account copy.

The existing domain root `tahafaisal` is publicly served. Do not put the Laravel project inside it (for example `tahafaisal/hazri`), because `.env`, `vendor`, and private storage would then be beneath a public document root. The private sibling directory `hazri` and subdomain `hr.tahafaisal.me` are now provisioned; the subdomain points only to `hazri/public`. No application files have been uploaded.

If the host cannot provide a private application root, a safe CLI/Artisan path, or a protected backup/restore process, stop and resolve that with the host before deploying. Do not expose Artisan through a temporary web route or put `.env`, private uploads, or the full Laravel project under a publicly served directory.

## StackCP deployment steps (this package)

`scripts/deploy-stackcp.sh` automates steps 2, 3 and 5 below (see the comments at its top). Run `scripts/deploy-stackcp.sh --find-php` first to get the PHP 8.4 path.

Run on the owner's Mac unless stated. `PHP84` means the full path of PHP 8.4 shown in the SSH login message.

1. **Local checks:** `php artisan test`, `vendor/bin/pint --test`, `npm run build`. Commit and push to `main`.
2. **Build:** in a clean copy, `composer install --no-dev --prefer-dist --optimize-autoloader` and `npm ci && npm run build`.
3. **Upload** to `~/hazri/` over SSH/SFTP (`unimore.pk@ssh.gb.stackcp.com`), excluding `.env`, `.git`, `node_modules`, `.claude`, `Claude outputs`, `database/*.sqlite`, `storage/logs/*`, and test data. Include `vendor` and `public/build`.
4. **Environment:** create `~/hazri/.env` on the server from the template below (database values from StackCP MySQL Databases; `FORCE_HTTPS=false` for now). `chmod 600 .env`.
5. **Install (SSH, in `~/hazri`):** `PHP84 artisan key:generate` (first install only), `PHP84 artisan migrate --force`, `PHP84 artisan db:seed --force` (first install only), `PHP84 artisan hazri:admin`, `PHP84 artisan optimize`.
6. **HTTPS:** open `https://hr.tahafaisal.me/up` (expect 200). Set `FORCE_HTTPS=true`, run `PHP84 artisan optimize` again, then check that `http://hr.tahafaisal.me/login` redirects once to HTTPS.
7. **Smoke checks** below, then the first manual backup (download it; the panel deletes backups after 12 hours).

## Build a release

From a clean release copy, after confirming the production PHP version:

```bash
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction
npm ci
npm run build
```

Upload the release without `.env`, `.git`, `node_modules`, local databases, logs, or test data. Include `vendor` if Composer is unavailable on the host and the build environment matches the host PHP runtime. The generated `public/build` assets must be included.

Keep the application root, `.env`, `vendor`, and `storage` outside the web root. If the private application root is a sibling directory named `hazri` beneath the account home, point the subdomain's document root to `hazri/public`. Do not make the project root itself public. If the panel cannot configure that safely, ask the provider for a supported Laravel layout rather than changing `public/index.php` blindly.

## Configure the production environment

Create `.env` in the private application root using the host-issued values. At minimum, verify:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://hr.tahafaisal.me
APP_TIMEZONE=Asia/Karachi
FORCE_HTTPS=false   # set true after step 6 of the StackCP steps

DB_CONNECTION=mysql
DB_HOST=<host-issued-database-host>
DB_PORT=<host-issued-database-port>
DB_DATABASE=<dedicated-database-name>
DB_USERNAME=<dedicated-database-user>
DB_PASSWORD=<secret>

LOG_STACK=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=30

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

MAIL_MAILER=smtp
MAIL_HOST=<host-issued-smtp-host>
MAIL_PORT=<host-issued-smtp-port>
MAIL_USERNAME=<smtp-user>
MAIL_PASSWORD=<secret>
MAIL_FROM_ADDRESS=<verified-sender-address>

BACKUP_KEEP=7          # backup sets kept in storage/app/backups
BACKUP_TIME=02:00      # daily, via the scheduler
```

Use the exact database and SMTP values supplied by the provider; do not assume localhost, a port, or an encryption scheme. Create a dedicated Hazri database and user rather than using the existing database, and confirm the provider's 1 GB per-database quota is sufficient. The database session/cache/queue tables are created by the application's migrations; use the database settings above for this autoscaling package. No application jobs currently require a queue worker. Protect `.env` from web access and never commit or send it in support messages. Generate `APP_KEY` once for this installation and keep a protected copy separate from the site backup. Do not regenerate or rotate it casually: employee contact fields are encrypted with it.

The configured `employee_private` disk stores employee documents, employee photos, and recruitment CVs below `storage/app/private/employee-documents`. Keep `storage` private and writable by the PHP process; do not use `777` permissions or expose private files through `storage:link`. Confirm from application code/configuration if storage paths change in a later release.

## First installation

Take a database and private-file backup before changing a populated installation. After the release and environment are in place, run commands from the application root using the host's supported CLI:

```bash
php artisan key:generate
php artisan migrate --force
php artisan migrate:status
php artisan db:seed --force
php artisan hazri:admin
php artisan optimize
```

Run `key:generate` only once when initializing a new, empty installation. Do not run it during upgrades or if a valid `APP_KEY` already exists. On a clean first install, do not clear caches before migrations: the configured database cache table does not exist until migrations run. Run the seeder only on the first installation and after reviewing it: it synchronizes the built-in role permissions. Do not rerun it on a live installation without reviewing the effect on customized role permissions. `hazri:admin` prompts for the initial super-admin identity and password; use a unique password of at least 12 characters. Never use `migrate:fresh`, `db:wipe`, or an unreviewed migration rollback in production.

If there is no supported way to execute migrations and create the initial admin securely, deployment is blocked. Do not substitute hand-written SQL or a public installer.

## Upgrade and rollback

1. Prepare and test a release before changing the live site.
2. Take a consistent database export and a copy of private uploads, `.env`, and the current release. Store backups outside the hosting account when possible; protect the `APP_KEY` separately.
3. If supported, enable maintenance mode, switch to the new release, and run `php artisan migrate --force`. Never seed again during routine upgrades.
4. Run the smoke checks below, then disable maintenance mode.
5. If the release fails, restore a mutually compatible code and database backup using an isolated, reviewed recovery procedure. Do not assume migrations can be safely reversed.

Test restoration against a separate database and directory first. Never test restore by overwriting the live database or live uploads.

## Scheduled work and queues

Hazri schedules three tasks: a daily backup (`hazri:backup` at `BACKUP_TIME`), a daily clean-up of expired password-reset links, and a five-minute heartbeat that System status uses to confirm cron is running. Add one StackCP Scheduled Task that runs every minute:

```bash
cd ~/hazri && PHP84 artisan schedule:run >> /dev/null 2>&1
```

No queued jobs exist, so no queue worker is needed.

## Backups

`php artisan hazri:backup` writes a set to `storage/app/backups/hazri-YYYYMMDD-HHMMSS/`: `database.sql.gz` (a full SQL dump made in PHP, so `mysqldump` is not needed) and `private-files.zip` (uploaded documents and photos; needs the PHP zip extension). Files are readable only by the site user, and only the newest `BACKUP_KEEP` sets are kept. Use `--no-files` for a database-only backup.

A backup on the same account is not enough. At least weekly, download the newest set to a separate, encrypted location, and keep `.env` (with `APP_KEY`) separately: encrypted employee fields cannot be read without that key.

**Restore test (do this before go-live, never on the live database):** create an empty test database, import with `gunzip -c database.sql.gz | mysql -h HOST -u USER -p TEST_DB` (or phpMyAdmin's Import), unzip `private-files.zip` into a copy's `storage/app/private`, point a copy of the app at it with the same `APP_KEY`, and sign in. The automated tests restore a dump into SQLite; a MariaDB restore has not been tested yet.

## Readiness checks

Run `PHP84 artisan hazri:preflight` after installing and after each upgrade. Then sign in as a super-admin and open **Settings > System status**: it runs the same checks in the web server's PHP (extensions, HTTPS, secure cookies, mail, storage, last backup, cron heartbeat). Resolve every **Fix** item before real use. Delete or deactivate the `admin@hazri.test` test login if it exists; it is only created outside production.

## Smoke checks and handover

- Check `https://hr.tahafaisal.me/up` returns HTTP 200. This is a liveness check only; it does not prove that the database, mail, or private storage works.
- Confirm `/login` loads, sign in with the new administrator, and check dashboard and user-management access.
- Verify that an unauthorized account cannot access a protected employee document, and that an authorized account can access an uploaded test document. Use test records only; do not upload real personal data for smoke testing.
- Send a password-setup or password-reset message to a controlled test mailbox and confirm SMTP delivery.
- Confirm HTTPS is active, `APP_DEBUG=false`, session cookies are marked Secure, and an intentional invalid request does not reveal a debug trace.
- Restore the backup to an isolated target and verify login, a representative record, and private-document access before accepting the backup process.
- For this package, download manual panel backups before their 12-hour retention expires and store them outside the hosting account. Test restoring to an isolated database and directory first; do not test against live files or the live database.
- Record the deployed release/version, migration status, backup location and restore date, administrator handover, hosting contact, and unresolved limitations.

Do not mark Phase 10 complete until these checks and the host-specific release gates have evidence.
