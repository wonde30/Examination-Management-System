# Wollo University examination SPA — combined Batches 1–12

Current final acceptance/deployment guides: `../server/docs/BATCH12_ACCEPTANCE.md` and `BATCH12_DEPLOYMENT.md`. Exact Batch 11 users update both sides using UPDATE_FROM_BATCH11.md. Existing modules remain, with a scoped read-only Audit history page added. Production/UAT gates are explicit in package-root GO_LIVE_STATUS.json.

## Local startup

Requires Node.js 24+, npm, and the running combined Laravel server. Tested versions and package choices are in ../server/docs/BATCH6_STACK.md.

```bash
npm ci
cp .env.example .env
npm run dev
```

On PowerShell use Copy-Item. Set VITE_API_ORIGIN=http://localhost:8000. Open http://localhost:5173. Run Laravel with php artisan serve --host=localhost --port=8000. Use localhost consistently: mixing 127.0.0.1 and localhost breaks cookie assumptions. Create a real administrator with php artisan exam:create-admin; there is no seeded password.

```bash
npm run type-check
npm run lint
npm run format:check
npm test
npm run build
```

Production: serve dist over HTTPS with SPA history fallback to index.html. Build VITE_API_ORIGIN for your real API origin. Configure Laravel FRONTEND_URL, SANCTUM_STATEFUL_DOMAINS, session domain/secure cookies and allowed credentialed CORS origins for that deployment. Vite variables are public; never put secrets in them. Run backend checks before deployment. Do not use the Vite development server for production.

Pages: login, overview, notifications/announcements, reports/exports, dynamic roles/direct grants, recovery records/verification, three academic hubs, all 14 academic resource screens, accounts/role assignment and five-type question-bank authoring. Examination setup/paper/eligibility/review/release and reference configuration screens are now included. Timed student examination-taking, conflict-aware autosave, final receipts and staff monitoring/void screens are now included. Grading/corrections, result version review/publication/revocation and private student published-result screens are now included. See BATCH11_WORKFLOWS.md for current scope.

Optional live browser smoke: provision Chromium using npx playwright install chromium (or set QA_BROWSER_EXECUTABLE). Start both apps, create isolated administrator/student QA accounts with the expected respective permissions, set QA_ADMIN_EMAIL, QA_ADMIN_PASSWORD, QA_STUDENT_EMAIL, QA_STUDENT_PASSWORD in your shell, then run npm run test:e2e. Never place passwords in source files or commit environment files. This smoke uses the real running API, not request mocks.

Batch 7 adds read-only signed verification details to Recovery records. The API remains /api/v1 and the stack/locks stay unchanged. Native recovery is executed through the server console; see ../server/docs/BATCH7_RECOVERY.md and BATCH7_DEPLOYMENT.md. Native recovery remains console-only.

Optional recovery view smoke: after completing an actual isolated restore/verification, set QA_ADMIN_EMAIL, QA_ADMIN_PASSWORD and QA_VERIFIED_RESTORE_ID in your shell, then run node scripts/recovery-smoke.mjs. The verified restore must be visible on the first Recovery records page. Use isolated QA accounts and the running real API. Provision Playwright Chromium or set QA_BROWSER_EXECUTABLE; no browser binary is bundled. Do not commit credentials.

Optional Batch 10 read-only browser smoke: set QA_STUDENT_EMAIL, QA_STUDENT_PASSWORD, QA_MONITOR_EMAIL, QA_MONITOR_PASSWORD, QA_CLOSED_ATTEMPT_ID and QA_EXAMINATION_ID for isolated QA accounts/data, then run `node scripts/delivery-smoke.mjs`. Provision Chromium or set QA_BROWSER_EXECUTABLE; optionally set QA_CLIENT_ORIGIN (default localhost:5173). The student must own the closed attempt; the monitor’s attempts.view scope must include the examination. No examination start, answer, submit or void is performed by this shipped smoke. Full interactive workflow evidence is documented in BATCH10_VERIFICATION.md.

Optional Batch 11 read-only browser smoke: set QA_GRADER_EMAIL/PASSWORD, QA_RESULTS_EMAIL/PASSWORD, QA_STUDENT_EMAIL/PASSWORD, QA_ATTEMPT_ID, QA_RESULT_VERSION_ID and QA_STUDENT_RESULT_ID, then run `node scripts/grading-smoke.mjs`. Use an isolated grader, a results.view-only reader without script/publication rights and the owning student. The attempt must be closed and the stable student result actively published. Provision Playwright Chromium or set QA_BROWSER_EXECUTABLE; optionally set QA_CLIENT_ORIGIN. This smoke logs in and reads only; it does not mark, correct, calculate, review, publish or revoke. See BATCH11_VERIFICATION.md.

Batch 12 adds `node scripts/deployment-smoke.mjs` for a deployed HTTPS single-origin QA site and `node scripts/answer-load-probe.mjs` for explicitly confirmed disposable synthetic answer writes. The former reads/login/logout only; the latter requires QA_WRITE_PROBE_CONFIRM=isolated-synthetic-data and a private QA_LOAD_FIXTURE_JSON with newly owned unanswered essay attempts. See BATCH12_VERIFICATION.md for required variables, measured workload and limitations. Neither is a public capacity, certificate or university acceptance signature.
