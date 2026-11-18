# Adapt the v3 payroll and vacation schema

Branch: `feat/bootstrap` · Delivery: `ask-on-risk` · Runner: Laravel feature tests on disposable PostgreSQL.
Preserve v3, including Laravel authentication and the existing vacation ledger.

## Specs

- S1: “Los importes deben almacenarse con `NUMERIC`, nunca con `FLOAT`.”
- S2: “Debe conservarse la distinción entre un valor `0` y un campo vacío.”
- S3: “La importación confirmada debe realizarse mediante transacciones de PostgreSQL, evitando guardar planillas parcialmente.”
- S4: “No se deben sobrescribir planillas históricas; cualquier corrección posterior debe quedar versionada y auditada.”
- S5: “Los archivos originales deben almacenarse en un directorio privado, fuera del acceso público.”
- S6: “Las fechas de auditoría deben utilizar `TIMESTAMPTZ` en PostgreSQL y almacenarse preferentemente en UTC, convirtiéndolas a `America/La_Paz` para mostrarlas.” Scope: import audit data; no display changes.

## Tasks

- [x] DB-01 — S1/S2/S6, delegated: payroll import provenance and historical snapshot fields; `8e28f89`.
- [x] DB-02 — S2/S3/S4/S5, delegated under the previous routing rules: implement import confirmation and private registration; retain the vacation ledger.

## Log

- L1: “necesito que adecues la base de datos a esta nuevas reglas”
- L2: “adaptalo”
- L3: “te autorizo a hacer todo lo necesario para el objetivo”
- L4: “completa lo que quedo pendiente”
- Baseline: `3a899f0`. DB-01: 4 focused tests / 80 assertions; full suite with ephemeral APP_KEY: 47 passed, 2 skipped, 232 assertions. Generator check passed. Native review declined for this candidate.
- The service consumes normalized data; workbook parsing and UI are outside the pending guarantees. Engram mirror pending; PR #1: https://github.com/Jhon1840/sistema-de-vaciaones_plantillas-/pull/1; PR #2: https://github.com/Jhon1840/sistema-de-vaciaones_plantillas-/pull/2.
- DB-02 staged: 353 authored lines, 615 cumulative with DB-01. PostgreSQL full suite: 50 passed, 2 skipped, 249 assertions. Independent probes unavailable after harness setup failures. Native review high (item 4); user declined candidate review; commit `807cb39`.
- Chain choice: stacked PRs targeting main. PR #1 targets `main`; PR #2 is based on PR #1 branch. Both branches were pushed with the user-authorized shell session.
