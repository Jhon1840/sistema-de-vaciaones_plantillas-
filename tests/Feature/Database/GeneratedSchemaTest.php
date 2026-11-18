<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GeneratedSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_dbml_tables_and_foreign_keys_exist_in_postgresql_catalog(): void
    {
        $tables = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = current_schema()");
        $names = array_column(array_map(static fn ($row) => (array) $row, $tables), 'tablename');

        foreach (['companies', 'branches', 'employees', 'payroll_items', 'audit_logs'] as $name) {
            $this->assertContains($name, $names);
        }

        $foreignKeys = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        // Includes four forward-only DB-01 constraints in addition to the 137 baseline keys.
        $this->assertSame(141, (int) $foreignKeys[0]->count);
    }

    public function test_foreign_key_migration_rolls_back_and_can_be_reapplied(): void
    {
        $migration = require database_path('migrations/2026_11_18_000001_add_dbml_foreign_keys.php');

        $migration->down();
        $count = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        // The four DB-01 constraints are from a separate forward migration and remain installed.
        $this->assertSame(5, (int) $count[0]->count);

        $migration->up();
        $count = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        $this->assertSame(141, (int) $count[0]->count);
    }
}
