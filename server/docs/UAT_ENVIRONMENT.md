# UAT Environment (local fixture)

**Provisioned**: 2026-12-08
**Schema**: `wu_examination_uat` on `127.0.0.1:3306` (MySQL 8.4, `utf8mb4_unicode_ci`)
**Purpose**: let the workflows in `20-comprehensive-end-to-end-audit.md` §6 be exercised manually. This is a **local fixture, not a production or staging environment**.

The development `.env` still points at `wu_examination`, which does not exist on this machine. The UAT schema is selected per invocation with `DB_DATABASE=wu_examination_uat`; nothing in `.env` was changed, and no existing schema was migrated, seeded, reset or read for this fixture.

## What was installed

```bash
mysql -uroot -e "CREATE DATABASE IF NOT EXISTS wu_examination_uat CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
cd combined/server
DB_DATABASE=wu_examination_uat php artisan migrate --force     # all package migrations
DB_DATABASE=wu_examination_uat php artisan db:seed --force     # references + one-time capability grants
DB_DATABASE=wu_examination_uat php artisan exam:verify         # PASS on every check
```

`exam:verify` confirmed all package tables/columns, the 8 proposal roles, 5 question types, 38 FR capability references, UTC session timezone and working cache.

## Account

| Field | Value |
| --- | --- |
| Email | `uat.admin@wu.local` |
| Name | UAT Administrator |
| Grant | `system_administrator`, `scope_mode = global` |
| Password | in `combined/server/storage/app/uat-admin-credentials.txt` (local only — never reuse elsewhere) |

The password is deliberately **not** in this document or in the seeders. `exam:create-admin` was unusable non-interactively on this Windows host (its hidden prompt reads the console directly, not the piped PTY), so the account was created by a one-off script that reproduced the command's transaction exactly: `Hash::make`, global role attach, and the same `bootstrap.administrator_created` audit row. The script was deleted after use.

No instructor, officer, reviewer or student accounts were hand-inserted. Those exist only with an academic chain (college → department → programme → course offering → enrollment/profile), and fabricating those rows would bypass the authorized workflows, audit trail and scope rules that UAT is meant to exercise. Create them through the app as workflow A.

## Running it

```bash
# API (must be localhost:8000 — Sanctum's stateful domains are localhost:5173 and localhost:8000)
cd combined/server
DB_DATABASE=wu_examination_uat php artisan serve --host=127.0.0.1 --port=8000

# SPA
cd combined/client
VITE_API_ORIGIN=http://localhost:8000 npm run dev     # http://localhost:5173
```

Requests to the API are treated as first-party only when they carry the SPA `Origin`/`Referer`; a cookie session used without them is correctly rejected with 401.

## Verified on 2026-12-08

| Check | Result |
| --- | --- |
| `GET /api/v1/health` | 200 |
| `GET /api/v1/ready` | 200 `{"status":"ready"}` (previously 503 — no schema) |
| `GET /sanctum/csrf-cookie` | 204 |
| `POST /api/v1/auth/login` (admin) | 200, account with role/permission payload |
| `GET /api/v1/users` with session | 200 (1 account) |
| `GET /api/v1/users` anonymous | 401 `UNAUTHENTICATED` |

Not yet done: the actual manual workflow run. Login and authorization are verified; the academic data UAT needs is intentionally empty.

## Safety

- The schema is isolated: dropping it loses only UAT fixture data.
- Never point a production or staging `DB_DATABASE` at this fixture, and never reuse the fixture password.
- `dist/` is now rebuilt from the current source, so the SPA bundle matches the tree that these checks were run against.
