# Single operating company
Branch: feature/admin-ui-refresh (preserve existing UI work). Delivery: ask-on-risk. Runner: Compose PostgreSQL test database and npm checks.

## Specs
S1. "ahora una cosa, este siestema completo solo maneja una empresa  solo una que esta conformada por suscursaales"
S2. "adapta los flujos a esto, desde las planillas a todo el sitema en geenral" — Resolve the operating company on the server across employee administration, XLSX import, payroll and reports. Keep branch selection/filter where relevant; do not migrate or delete existing data.

## Tasks
- [x] T1 (S1-S2, inline): Resolve configured operating company by stable code.
- [x] T2 (S1-S2, delegated): Scope employee directory, record operations, form and XLSX import.
- [x] T3 (S1-S2, delegated): Scope payroll listing/upload/close/report and its UI.

## Log
L1 (2026-11-22): "adapta los flujos a esto, desde las planillas a todo el sitema en geenral"
L2: Existing LATCO seed uses code LATCO; local database also has DEMO-IMPORT. Use configured company code (default LATCO), never select the first active row. Preserve database schema, other records and history. Existing UI and .atl changes predate this task.

L3: Scoped employee and payroll routes and removed the three company selectors. Resolver RED reproduced missing class; full suite GREEN after adding operating-company fixture to inherited permissions test (81 passed, 2 skipped). Independent probes: 2 passed / 35 assertions; persisted foreign employee probe: 1 passed / 9 assertions. Vue typecheck, scoped checks, Docker build, and local /up HTTP 200 passed.
L4: Risk item 2 (direct record ownership). Native assessment refused the mixed, untracked worktree; no native review receipt. Work remains uncommitted pending delivery scoping alongside the prior UI changes. No data migration or remote operation.
