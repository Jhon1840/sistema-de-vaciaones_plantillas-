# Repsol HR application foundation

This repository starts the Laravel 13 Vue starter kit in Docker with PostgreSQL 18. The supplied DBML remains the schema source; generated Laravel migrations implement its 65-table schema while preserving the starter-kit `users` table and authentication fields.

## Quick start

1. Copy `.env.example` to `.env`.
2. Build the PHP 8.4 and Node 22 images and start PostgreSQL:

   ```powershell
   docker compose build
   docker compose up -d db
   ```

   If port 8000 is occupied, set `APP_PORT` in `.env` (for example, `APP_PORT=8013`).

3. Generate the local application key in the host `.env` file:

   ```powershell
   docker compose run --rm --no-deps app php artisan key:generate --show
   ```

4. Copy the displayed key into `.env` as `APP_KEY=...`, then start the app and apply migrations explicitly:

   ```powershell
   docker compose up -d app
   docker compose exec app php artisan migrate
   ```

5. Open [http://localhost:8000](http://localhost:8000). The app is bound to localhost only.

## Services and data

| Service | Purpose |
| --- | --- |
| `app` | Laravel 13, Vue/Inertia, built frontend assets, PHP 8.4 and PostgreSQL client extensions |
| `db` | PostgreSQL 18 with a health check and named persistent volume at `/var/lib/postgresql` |

Registration is disabled. Create accounts through trusted administrative tooling; inactive users cannot authenticate. The local database credentials in `.env.example` are development-only.

Run the test suite against the separate PostgreSQL test database with `docker compose exec app php artisan test`. The database initialization script creates `repsol_test` on first initialization. To stop containers without deleting data, use `docker compose down`. Do not remove the named volume unless you intend to permanently delete local database data.

## Scope

The schema generator is deterministic and uses only Python's standard library: `python scripts/generate_schema.py --check` verifies checked-in migrations against the preserved DBML. To regenerate them, run `python scripts/generate_schema.py`. The Docker image runs Wayfinder generation in the PHP stage before the Node asset build. Public registration stays disabled, and stale registration-only links have been removed from the starter pages.
