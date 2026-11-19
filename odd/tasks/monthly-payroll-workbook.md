# Monthly payroll workbook
Objective: import the supplied monthly format separately from vacations. Strategy: ask-on-risk. Runner: PHPUnit with PostgreSQL in Docker.

## Specs
- S1: “debemos mantenerlo como esta el excel, SOLO EXISTE UNA EMPRESA, esta tendra diferentes sucursales, que vienen en el excel”
- S2: “estos pueden ser reconocidos por el CI, si hay uno que no estaba en el sistema crealo a partir de esa carga”
- S3: “esa es la fecha de ingreso cambialo en la base de datos si es nevccesario al campo para que se llame igual fehc a de ingreso”
- S4: “este es un modulo de planillas, donde salen todas las planillas, cirres mensuales y reportes a partir de estas para eso necesito un carga individual”
- S5: “la aplicacion completa estar en espa;ol”
- S6: “los datos referentes a su vaciones ganadas y el saldo que les queda se rellenara despues con el otro ecel que se importara”

## Tasks
- [x] T1 — S1/S3: read the monthly workbook unchanged; inline. RED: missing reader. GREEN: PHPUnit and read-only check against the supplied workbook.
- [ ] T2 — S1–S4/S6: stage rows, match or create employees by CI, and confirm via existing payroll transaction; inline, risk items 1/4.
- [ ] T3 — S4: list payroll runs, close months and expose reports from stored snapshots; inline, risk item 1.
- [ ] T4 — S5: localize the user-facing app and validation; inline.

## Log
- L1: “esa es la fecha de ingreso cambialo en la base de datos si es nevccesario al campo para que se llame igual fehc a de ingreso”
- Verified that the existing database already exposes `hire_date`; preserve compatibility with required `seniority_date` on new employee rows, with no backfill.
- The working tree has unrelated UI changes. Keep them out of payroll work units.
- The reader found two employee rows in the supplied workbook. Formula amounts use Excel's saved results, not formula text, and the source is not altered. No upload or database write was performed.
- The Docker unit suite passed (2 tests, 8 assertions); PHPUnit could not write its cache. The host PHP binary lacks the PostgreSQL driver.
