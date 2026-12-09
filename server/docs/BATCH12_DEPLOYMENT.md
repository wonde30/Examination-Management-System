# Deployment runbook

This guide supplies a reviewable deployment procedure, not evidence that a public university server was deployed. The package was verified on an isolated Linux/MySQL/Chromium setup and a local HTTPS proxy with a self-signed test certificate. The supplied Nginx/FPM/service templates still need syntax checks and execution on the real host. No public DNS/certificate, offsite retention, production sizing or university acceptance is claimed.

## 1. Topology and prerequisites

Use one HTTPS origin for the built Vue SPA, /api/v1 and /sanctum/csrf-cookie. Nginx serves client/dist; only the Laravel public/index.php front controller handles API/Sanctum via PHP-FPM. MySQL/private storage are not public. One designated scheduler/recovery host runs trusted console commands. This avoids cross-subdomain cookie ambiguity while retaining a decoupled Laravel REST API/Vue SPA.

```mermaid
flowchart TD
    B["Browser: Vue SPA"] -->|HTTPS, cookies and CSRF| E["Nginx: one origin"]
    E -->|static assets and history fallback| V["Built client/dist"]
    E -->|front controller only| P["PHP 8.4+ FPM: Laravel 13"]
    P --> M["Private MySQL 8.4"]
    O["Scheduler and recovery operator"] --> P
    O --> S["Private signed backup storage"]
```

Install trusted PHP 8.4+ CLI/FPM, Composer 2, MySQL 8.4/native clients, Nginx and Node 24+/npm on appropriate build/runtime hosts. Verify `php -v`, `php -m`, `composer check-platform-reqs`, `node --version`, `npm --version`, `mysql --version`, `mysqldump --version`. PHP requires pdo_mysql, bcmath, curl, dom/xml, fileinfo, mbstring and zip as declared in composer.json. The validated DB family is MySQL 8.4; PDO compatibility alone does not validate another engine’s constraints/recovery semantics. No dependency upgrade is required.

Use separate restricted runtime, migration and trusted recovery credentials appropriate to their tasks. Runtime needs application DML, not schema administration. Native isolated restoration needs reviewed privileges only on its designated target plus the application’s operation/audit records. Never publish MySQL or recovery files. Do not use a root database login as the application account.

## 2. Prepare a release and preserve state

Choose a window with no active examination attempts; maintenance does not pause server deadlines. Preserve APP_KEY, actual environments, uploads/private storage, grants and a verified backup. Record the previous tested source/client build and its checksums before change. Do not run source updates or DDL while a native backup is in progress.

Use a separate QA/build checkout. Existing exact Batch 11 can use the guarded updater from UPDATE_FROM_BATCH11.md. For release directories/atomic switches, build a new directory from combined source, attach reviewed persistent storage/environment, and retain the previous directory. The updater refuses divergent/symlinked source; do not force it through a customized installation. No production reset/reseed/key regeneration is part of this batch.

## 3. Install locked dependencies and test

In a QA checkout server:

```bash
composer install --no-interaction --prefer-dist
php artisan config:clear
php artisan test
php artisan exam:verify
composer audit
```

Review the dedicated wu_examination_test schema and test environment first. Tests deliberately refuse other databases. Never run the regression suite on an active production checkout/cached production configuration. In client:

```bash
npm ci
npm run lint
npm run format:check
npm test
npm run build
npm audit
```

BATCH12_VERIFICATION.md records measured results. After QA, install production PHP dependencies with `composer install --no-dev --classmap-authoritative --no-interaction --prefer-dist` and run `composer check-platform-reqs --no-dev`. Dev test tools are absent from a --no-dev deployment by design. No Node development server is a production server. Rebuild autoload for the exact source release so authoritative class maps include the new middleware/helper.

## 4. Configure the real origin and secrets

Use combined/deploy/production.env.reference as a reference only, not an overwrite file. Replace example.edu with the approved real origin. Preserve the existing APP_KEY. Set APP_ENV=production, APP_DEBUG=false, database sessions with encryption/HttpOnly/Secure cookies, SameSite=lax, explicit FRONTEND_URL and matching SANCTUM_STATEFUL_DOMAINS host[:port] without scheme/wildcards. For the single-origin profile leave SESSION_DOMAIN=null for host-only cookies. Build VITE_API_ORIGIN to the same HTTPS origin; Vite variables are public and cannot contain secrets.

For direct TLS Nginx/FastCGI leave TRUSTED_PROXIES empty and set HTTPS correctly in FastCGI parameters. Behind a separate controlled TLS proxy, list only its actual IPs/CIDRs. The edge must overwrite X-Forwarded-For/Proto/Port and block direct public access to the backend. Wildcards, REMOTE_ADDR and /0 are refused; an invalid list fails closed. Forwarded Host/Prefix are deliberately ignored. Review exact hostname routing at the edge. Readiness checks cookie-domain coverage; it is not a public-suffix/domain-ownership validator. A separate-subdomain design requires its own browser-cookie/domain acceptance, beyond this single-origin template.

## 5. Host and service configuration

Adapt deploy/nginx.conf.example to real paths, FPM socket, hostname and valid full certificate chain. Keep the public roots restricted to client/dist and Laravel public/index.php. Its static assets cache long, index uses revalidation, and API remains private/no-store. CSP permits the app’s inline style bindings but no unsafe script evaluation; test any future asset/API-origin change against that policy. The document Referrer-Policy is strict-origin: Sanctum needs Referer or Origin for first-party classification, and same-origin GETs may omit Origin. A no-referrer document policy would break those authenticated GETs. Security headers are emitted once at the edge; duplicate FastCGI values are hidden. Validate unknown hosts through the host’s default-deny virtual host, not a catch-all to this application.

Run `nginx -t` before a reviewed reload. Nginx is not installed in the authoring QA environment, so no template syntax pass is claimed here. Validate public HTTP-to-HTTPS redirect, certificate hostname/chain/expiry, TLS termination, private-path denial, compression/cache behavior and headers on success/error responses on the actual host. Review HSTS on the approved origin before increasing max-age or adding includeSubDomains/preload; the template does neither automatically.

Give the application OS account write access to storage and bootstrap/cache only as needed. Keep private backup/option/evidence files protected; never chmod the project 777 or create a public SQL link. Configure log retention/permissions/rotation and disk alerts. Native clients must validate DB TLS/hostname when a CA is configured; do not suppress certificate checks to bypass a mismatch.

Install deploy/scheduler.cron.example as the application OS user on one designated scheduler host, with the actual PHP executable/path and a writable protected log. Review exam:expire-attempts and exam:dispatch-reminders failures/backlog, not just cron’s existence. If deploying actual queued jobs, adapt the optional queue-worker.service.example and align job timeout/retry_after; current in-app notifications are synchronous DB records. Do not invent a required external email channel from the in-app notification requirement.

## 6. Final configuration, schema and cache

In the prepared release server, with approved environment/storage attached:

```bash
php artisan migrate --force
php artisan exam:verify
php artisan config:cache
php artisan route:cache
php artisan event:cache
php artisan schedule:run
php artisan exam:verify-deployment --actor=YOUR_AUTHORIZED_ID --production --json
```

There are no Batch 12 migrations; an updated Batch 11 DB reports nothing to migrate. Seed only an intentionally NEW installation’s references, not an upgrade. Create the first administrator through the existing hidden-prompt `exam:create-admin`; never invent a default password. Configure/provision actual academic data and approved grants through authorized workflows.

The readiness actor needs active global backups.view. Check the deployed cached configuration, not only an edited .env. All readiness rows must pass. The recent scheduler heartbeat demonstrates invocation within 120 seconds, not every job’s success. Run the real native backup/isolated restore/verification procedure and record results separately. Restrict ordinary runtime accounts from recovery execution and keep offsite secrets/artifacts encrypted under an approved policy.

Use granular config:clear/route:clear/event:clear when replacing cached artifacts. Do not blindly use optimize:clear during live examinations: it also clears the default cache, potentially removing overlap locks, rate-limit state and scheduler evidence. Restart the actual FPM/long-running workers after a reviewed release; use your host’s real service manager, not an assumed process name.

## 7. HTTPS and release gate

Set isolated QA_ADMIN_EMAIL/PASSWORD, QA_STUDENT_EMAIL/PASSWORD, QA_CLIENT_ORIGIN and optional QA_BROWSER_EXECUTABLE in the shell; from client run `node scripts/deployment-smoke.mjs`. It uses the built deployed origin, real cookie auth, invalid-CSRF rejection, deep links/audit, direct student denial, security/cache/private-path checks and logout. It does not mark answers or publish results. Normal certificate verification is enabled. Its localhost-only self-signed exception is for this package’s isolated QA, never evidence of public certificate trust.

Run the existing examination/delivery/grading/recovery smoke scripts with their documented isolated fixtures; use the FR acceptance register for complete human workflows. Record actual mobile/browser/keyboard/screen-reader evidence, capacity/latency/error targets and a representative load/soak/reconnect run. Use the bounded answer probe only on disposable synthetic accounts and unanswered attempts with explicit confirmation; it writes answers and refuses to rebase an existing draft.

Fill all external blockers in GO_LIVE_STATUS.json with real evidence and approver/date. Only then switch the reviewed release, restart workers, verify live health/ready/auth/authorization/scheduler and monitor errors. Neither a green local suite nor exam:verify-deployment constitutes university authorization to run real exams.

References checked 28 October 2026: https://github.com/laravel/docs/blob/13.x/deployment.md ; https://github.com/laravel/docs/blob/13.x/requests.md ; https://laravel.com/docs/13.x/sanctum ; https://vite.dev/guide/static-deploy.html ; https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html . Existing source/configuration and lock files remain the concrete implementation contract.
