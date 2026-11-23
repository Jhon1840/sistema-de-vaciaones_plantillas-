# Leave requests
Branch: feature/admin-ui-refresh (preserve existing work); delivery: ask-on-risk. Runner: Docker repsol_test, npm types and build.

## Specs
S1. "nro de solicitud: deberia generarlo el Sistema. debe de ser unico"; "fechas de la solicitud; debe de esr la del dia,. no puede ser editable". Register and list employee leave requests for operating LATCO only. Preserve cargo/area/branch snapshot; active talents can be selected; requested, approved, denied states; approval comment only on approval.
S2. Catalog: Vacaciones (imprevistas, programadas, colectivas), Permisos (baja medica por accidente, baja medica por maternidad, baja medica por paternidad, cita medica, commission de trabajo, conflictos sociales, desastre natural, duelo familiar, permiso personal, permiso por capacitacion, tramites administrativos, viaje de trabajo), Faltas (justificado, sin justificar), Compensaciones (apoyo a eventos, trabajo adicional), Asuetos (dia festive, cumpleanios, matrimonio). Spanish labels normalized.
S3. "Horas informativas"; 0.5 or 1 Monday through Friday; working Saturdays 1; exclude Sundays and branch holidays from supplied Excel. "Permitir con aviso" outside known years. Summary before submit, immutable per-day snapshot. Import both Excel sheets into DB idempotently.
S4. "se descontara de ese saldo de vaciones si se aprueba, permisos, faltas, compensaciones y asuetos no afecta el saldo"; "Bloquear aprobación" when insufficient. Request/employee locked, atomic ledger and audit; preserve historical records.
S5. "este siempre sera un usuario de TH talent humano, crealo con un seeder, este solo Debera de tener permisos para ver empleados y este modulo de vacaiones". Role with employees.view / leave.view / leave.create / leave.decide only; secure credentials from env; do not reset existing password.
## Tasks
- [x] T1 (S3, delegated): Calendar math, import, tests.
- [x] T2 (S1-S5, delegated): Inertia UI and navigation.
- [x] T3 (S1-S2,S4-S5, inline): DB additions, catalog/role, HTTP and workflow, tests.
## Log
L1 (2026-11-23): "aplica el plan"
L2: Prior UI/single-company changes preserved. No files staged. Native review and publication are separate.

L3: Observed RED on previous image. Full integration suite against PostgreSQL repsol_test with actual workbook: 91 passed, 2 skipped. Independent verifier: 3 probes passed (19 assertions), no confirmed blockers; those probes were integrated into the suite. Scoped Pint, Vue checks, typecheck, and Docker build passed.
L4: Applied only the two additive migrations to local LATCO; imported 70 holidays and 30 schedule rows across 5 branches. Seeded catalog and a dedicated local test account. Risk items 2 and 4 (authorization and atomic ledger writes). Native assessment could not isolate the candidate in the mixed untracked worktree. No commit, push, or remote operation.
L5: Edge smoke verified local Talent login, listing, employee selection, half-day preview and lack of horizontal overflow at 390px. Browser did not create or approve a request; those paths were exercised in the test database.
