# Docker bootstrap and schema

Objective: run Laravel 13, Vue/Inertia and PostgreSQL 18 locally with Docker, preserving the 65-table DBML as source.

- [x] BOOT-1: Scaffold app and Docker. Verify build, login and disabled registration. Route: delegated (multiple files).
- [ ] BOOT-2: Implement 65 DBML tables; verify catalog parity, constraints, rollback and rerun. Route: delegated (multiple files).
- [ ] BOOT-3: Verify reproducible setup and volume persistence; document usage. Route: delegated verification (Docker runtime).
 
Authored forecast: over 400 lines, excluding generated scaffold and lockfiles. No remote delivery.

Engram mirror pending: the host session could not be verified.

## Verification evidence

- BOOT-1: Docker image build passed; active-user login feature test passed; GET /login returned 200 and /register returned 404.
- BOOT-2: Generator check reported 65 tables and 136 DBML foreign keys; PHP lint passed for all generated files. Migrations applied to PostgreSQL 18. Schema/FK rollback test passes (2 tests, 8 assertions, 2 framework warnings). It verifies representative table names and foreign-key count, not exhaustive per-column/index catalog parity; full catalog parity remains pending.
- BOOT-3: App is running on localhost port 8013 because port 8000 is occupied. Volume persistence after restart has not been verified.
- Full suite: 45 passed, 2 skipped, 160 assertions, zero failures or warnings. Two skips correspond to disabled optional authentication features. Root cause of earlier 21 failures: Compose injects `APP_ENV=local`, so test requests retained CSRF middleware; `tests/TestCase.php` now explicitly enters Laravel testing mode before application boot. No work-unit commits or native review receipts yet.
