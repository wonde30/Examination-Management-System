# Deployment verification and launch sequence

## Fresh local setup
Use combined/server and combined/client as sibling directories. Follow their README files for the full preserved setup. Requirements: PHP 8.4+, Composer 2, MySQL 8.4 with pdo_mysql and the declared extensions, Node 24+, npm and native MySQL clients for recovery. Backend-only startup does not require Node.

Create NEW application and testing databases through your trusted MySQL setup. Configure actual credentials in .env. Generate APP_KEY only for a NEW application. Preserve it on upgrades. There are no default user credentials or invented university records.
```bash
cd server
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan exam:verify
php artisan exam:create-admin
php artisan serve --host=localhost --port=8000
```
Configure .env before the migration commands; commands above show the order, not a replacement for real database credentials. In PowerShell use Copy-Item instead of cp. In a second terminal:
```bash
cd client
npm ci
cp .env.example .env
npm run dev
```
Set VITE_API_ORIGIN=http://localhost:8000, open http://localhost:5173, and keep cookie/CORS/Sanctum hostnames consistently localhost. The DB host may remain 127.0.0.1. Vite environment variables are public and must contain no secrets.

## Readiness command
```bash
php artisan exam:verify-deployment --actor=YOUR_AUTHORIZED_USER_ID --json
php artisan exam:verify-deployment --actor=YOUR_AUTHORIZED_USER_ID --production --json
```
The active actor needs global backups.view. Local checks include PHP/extensions, key presence, database-backed/HttpOnly/SameSite sessions, explicit credentialed CORS origins, configured stateful domains, MySQL PDO/UTC/foreign-key checks, migration/table inventory, InnoDB/primary-key prerequisites, native executable presence, process support and writable private storage.

Production mode additionally requires production environment, disabled debug, Secure session cookies, an HTTPS application origin and HTTPS CORS origins. Executable presence does not prove native-version/TLS/grant compatibility; the actual recovery drill supplies that evidence. A successful command does not prove DNS/TLS reachability, cookie behavior through a proxy, scheduler operation, performance, accessibility, offsite retention or university UAT.

Set actual approved deployment values; example.edu is a placeholder, not a claimed university endpoint:
```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.example.edu
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
FRONTEND_URL=https://exam.example.edu
SANCTUM_STATEFUL_DOMAINS=exam.example.edu,api.example.edu
```
Choose SESSION_DOMAIN and SameSite settings for your real same-site SPA/API deployment. Configure trusted proxies/TLS termination, restricted DB/runtime grants, network access and native-client CA verification. Run optimize:clear after changing config, then deliberately build/cache production configuration. Readiness values must reflect the deployed cached configuration.

## Release gate
1. Use staging with the final source, production-style session/CORS/proxy settings and isolated QA accounts.
2. Run composer install, backend tests, exam:verify, Vue type-check/lint/format/tests/build and dependency audits. Use locks, not unbounded updates. Tests need dev dependencies; install production --no-dev only after QA.
3. Run a real native backup, isolated restore, signed verification and negative/tamper drill. Record measured duration/volume and a reviewed recovery objective; none is invented here.
4. Run exam:verify-deployment --production and resolve every failed check.
5. Test real cookie login/logout, restricted direct URLs, direct-grant revocation, 401/403 handling, report/export scope, mobile/keyboard behavior and the recovery metadata page. scripts/browser-smoke.mjs remains an optional real API smoke; configure isolated QA credentials through the environment.
6. Validate production HTTPS cookies through the actual proxy, backups offsite, queues/scheduler and monitoring. Review university UAT and accessibility/device coverage.
7. Serve the built dist with SPA history fallback; never expose .env, private storage, SQL files or the Vite development server. Point the web root to Laravel public, not the project root. Restart workers for the release.

Known UI scope remains the operations/authentication foundation. Academic administration, question authoring, examination setup/taking, grading/review and student result Vue screens still require implementation. Batch 7 recovery verification does not complete these screens or turn this project into a certified production examination service.
