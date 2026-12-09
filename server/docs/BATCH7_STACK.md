# Preserved technology stack
Backend remains Laravel 13 / PHP 8.4+, Eloquent, ext-pdo_mysql and Sanctum first-party SPA session cookies. Frontend remains Vue 3, TypeScript, Vite, Vue Router, Pinia, Axios, Tailwind CSS 4 with @tailwindcss/vite and Lucide via @lucide/vue. ESLint/Prettier and Vue Test Utils/Vitest remain. Existing optional Playwright development tooling remains for live browser smoke.

Batch 7 adds no Composer/npm package and does not modify either dependency manifest or lock. Recovery uses standard PHP process/hash/stream functions and the separately installed native MySQL clients. Semantic metadata/digest comparison replaces textual SHOW CREATE equality because MySQL can emit redundant character-set declarations after import. Existing PDF/export packages and licensed font assets remain unchanged.

Validation environments and observed results are recorded in BATCH7_VERIFICATION.md. Lock versions are reproducible; passing this validation is not a promise that every future PHP/MySQL/browser/platform release or arbitrary local customization is compatible.

Primary documentation checked for this continuation:
- https://github.com/laravel/docs/blob/13.x/sanctum.md
- https://tailwindcss.com/docs/installation/using-vite
- https://dev.mysql.com/doc/refman/8.4/en/mysqldump.html

The official Sanctum documentation describes stateful SPA cookies/CSRF; Tailwind documents its Vite integration. MySQL documents single-transaction dump constraints and no-DDL consistency requirements. This implementation retains those architecture choices; no bearer token/localStorage authentication, framework migration or frontend role hardcoding is added.
