# Admin Employee Excel Import
Objective: provide a test admin account and an admin-only Excel employee importer.
Branch: `feature/admin-employee-excel-import` | Delivery: `ask-on-risk` | Chain: `stacked-to-main` | Test runner: Laravel tests via the PHP application container and PostgreSQL.

## Specs

### S1 — Seed a test administrator and import employee data from Excel
User request: “cra un seeder con usuario admin de prueba y un  importador donde se suba el excel con los dato de los empleados en excel”

Acceptance criteria:
- Provide a repeatable development/test seeder that creates a verified admin account.
- Provide an admin-only page to upload employee data from an Excel workbook.
- Persist valid employee records using the existing employee schema.

Assumptions to keep the feature operable and safe:
- `is_admin` is the authorization flag; the test account is `admin@example.test` with password `password`, seeded only in local/testing environments.
- The local/testing seeder also creates active company `DEMO-IMPORT` so the upload page can be exercised immediately.
- XLSX is the accepted workbook format and a downloadable template documents the required headers.
- Imports are all-or-nothing; duplicate employee codes in one company reject the workbook.
- Uploaded workbooks stay on the private local disk, and import batches/rows/audit logs use existing tables.

## Tasks
- T1 — S1 — inline — implemented and verified; local commit pending — commit: pending

## Log
- L1 — User request (verbatim): “cra un seeder con usuario admin de prueba y un  importador donde se suba el excel con los dato de los empleados en excel”
- L2 — Work is on `feature/admin-employee-excel-import`, based on `origin/main` (`9f5b87871a154677aecd9a0c0847ccfe0c28ebdd`) to isolate it from the payroll feature branches. OpenSpout 4.32.0 was added without Composer scripts after an install script unexpectedly rewrote tracked files; the user authorized restoration, tracked files were restored, and the dependency was then installed with scripts disabled.
- L3 — `tests/Feature/Admin/EmployeeImportTest.php` first failed on the missing route, admin column, and seeder, then passed after implementation. The host PHP lacks `pdo_pgsql`, so tests ran in the existing PHP 8.4 application image against an isolated PostgreSQL 18 container. Initial execution attempts also exposed an invalid test APP_KEY and a missing Vite manifest; the test now disables Vite and uses a valid isolated key.
- L4 — Engram task mirror is pending because the runtime did not provide a registered session identity; do not invent one or write without it.
- L5 — Verification so far: the focused importer tests pass (8 tests, 47 assertions), the full Laravel suite passes (58 tests, 296 assertions; 2 skipped), `npm run build` succeeds, and Pint normalization was applied.
- L6 — User authorized continuation after the dependency-install side effect: “contiua tinene aturoizacion”.
- L7 — Independent review found the template download used Inertia navigation for a binary response. Replaced it with a native download anchor; `npm run build` and the focused `admin_can_download_template` test pass (1 test, 3 assertions). Browser-level download reproduction and independent PostgreSQL probes remain unavailable/unverified; reviewer recheck is pending.
- L8 — Independent recheck confirmed the native anchor points to the template route and matches its binary attachment filename. Browser-level execution remains unverified, but the concrete Inertia interception blocker is resolved.
- L9 — The verified candidate is approximately 866 authored changed lines, above the `ask-on-risk` delivery threshold. A chain strategy is required before the first commit; no commit, push, or PR has been made.
- L10 — User selected the direct-to-main stack and asked to run the project for web testing: “una pila directa a main, correlo y dejalo para poder probarlo en la web”.
- L11 — The test seeder now creates active company `DEMO-IMPORT` in local/testing so the import form has a selectable company; this was required because the local Compose database had zero active companies.
- L12 — `docker compose up -d --build app` rebuilt and started the app successfully at `http://127.0.0.1:8013`. Local migrations and `AdminTestSeeder` completed; health and login returned HTTP 200, and the unauthenticated import route redirected to login.
- L13 — After the demo-company seed change, the focused importer suite passed (8 tests, 49 assertions); the full suite passed (58 tests, 298 assertions; 2 skipped). Pint, Composer validation, and frontend/Docker asset builds passed.
- L14 — Browser-level interaction remains unverified because Playwright could not find its Chromium/Chrome binary. The server remains available for the user to test manually.
