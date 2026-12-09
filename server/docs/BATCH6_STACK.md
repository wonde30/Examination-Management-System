# Stack verification
Backend: Laravel 13 with PHP 8.4+, Eloquent and the MySQL-compatible PDO driver; Sanctum first-party session cookies. Testing used PHP 8.4.23 and MySQL 8.4.6. Existing locked dependencies retain their Batch 5 versions.

Dompdf ^3.1 is justified for actual PDF rendering; its five newly locked packages are listed in batch6_evidence/dependency-preservation.json. Spreadsheet export uses PHP ZipArchive/XML, avoiding an unnecessary spreadsheet package. DejaVu font resources come from Dompdf. Noto Sans Ethiopic is bundled under resources/fonts/OFL.txt; source is the official googlefonts/noto-fonts repository, hinted/ttf/NotoSansEthiopic/NotoSansEthiopic-Regular.ttf. English and Ethiopic sample rendering was checked; other scripts require suitable fonts and validation.

Frontend: Vue 3, TypeScript, Vite, Vue Router, Pinia, Axios, Tailwind CSS 4 with @tailwindcss/vite, Lucide Vue icons via the maintained @lucide/vue package, ESLint flat configuration, Prettier, Vue Test Utils and Vitest. Node 24.22.1/npm 11.9 were used. Exact reproducible versions are in package-lock.json. @lucide/vue replaces the deprecated lucide-vue-next package name while providing Lucide icons for Vue.

The optional Playwright package supports browser QA; it is a development dependency. Browser binaries are not shipped. Standard browser provisioning is a separate environment setup step. Runtime validation used Chrome for Testing 131.0.6778.204 because the current default browser download failed in this environment; this does not prescribe an old production browser.

Use composer install and npm ci, not unbounded updates. Existing package version preservation is verified in the included evidence. No JWT/bearer token or localStorage authentication is added.
