# Employee administration and administrative RBAC

Branch: feature/monthly-payroll-workbook. Delivery: single-pr strategy, no publishing requested. Runner: Laravel PHPUnit with the local Compose PostgreSQL test database.
Objective: implement the approved employee CRUD, audit trail, vacation adjustments, and global administrative RBAC without overwriting the seeded LATCO data.

## Specs

- S1. “ahora el sistema debe de tener un modulo donde muestre estos datos en un formato crud, donde se pueda editar, eliminar, crear y ver detalles de un empleado”. List, search, filter, create, view and edit seeded or new employee records. Deletion archives rather than removes history.
- S2. “todos los datos del empleado pueden ser modificados, pero deben de guardarse registro de quien fue, que datos habian antes y a que datos se cambiaron”. Audit changed employee fields and access changes with authenticated user and old/new values; “Solo cambios”. Adjust the vacation ledger with a reason without rewriting opening movements. “Mantener el código fijo (Recommended)”.
- S3. “crear un manejo de roles y  permisos en rbac”. “Toda la administración” and “Sin filtro por sucursal (Recommended)”. Manage roles/permissions for existing users, migrate existing administrators, protect the last administrator and preserve access to the existing administrative endpoints.
- S4. “Please implement the plan.” Preserve LATCO opening data and verify PostgreSQL permissions, data and audit behavior as specified in the accepted plan.

## Tasks

- T1 — S2–S4: administrative RBAC and audited access management; inline before T2 because employee policies consume this authorization. Verified: initial 404 RED, then route permission, legacy-admin migration, revocation, first-admin bootstrap, and last-admin guards passed. Risk: security and schema.
- T2 — S1–S4: employee CRUD, forms, audit and vacation adjustment; inline after T1. Verified: initial 404 RED, then CRUD, sensitive-history redaction, atomic rollback, and signed balances passed. Risk: security and schema.

## Log

- L1: “Please implement the plan.”
- Existing uncommitted payroll, layout, locale and LATCO-bootstrap changes are not authorized for inclusion in a commit for this feature.
- The Compose app container supplied DB_DATABASE=repsol to an initial PHPUnit run before the harness checked the resolved connection. The run reset the local database; there was no pre-run backup identified and WAL archiving is disabled. The 68 employee profiles and 59 initial balances (19 negative) were reloaded from the authoritative workbooks and verified locally. Data outside the Excel sources cannot be assumed recovered. The test harness now refuses any resolved target other than PostgreSQL repsol_test, verified with a separate database that was not modified.
- The seeded isolated upgrade preserved the balance digest and created 68 profiles. Full guarded PHPUnit: 77 tests, 430 assertions, 2 pre-existing disabled-registration skips. TypeScript, production asset build, code formatting, independent scope verification, and synthetic desktop/mobile browser smoke passed.
- Local database has no users. The operator can bootstrap the first administrator with an explicitly selected email and interactive password. No commit, deployment, or native review was started over the mixed worktree; these steps are separate from verified implementation.
