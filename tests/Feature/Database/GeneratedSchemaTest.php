<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GeneratedSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_dbml_tables_and_foreign_keys_exist_in_postgresql_catalog(): void
    {
        $tables = DB::select('SELECT tablename FROM pg_tables WHERE schemaname = current_schema()');
        $names = array_column(array_map(static fn ($row) => (array) $row, $tables), 'tablename');

        foreach (['companies', 'branches', 'employees', 'employee_profiles', 'roles', 'payroll_items', 'audit_logs', 'leave_calendar_coverage', 'employee_payroll_profiles', 'monthly_payroll_inputs', 'employee_pension_regimes'] as $name) {
            $this->assertContains($name, $names);
        }

        $foreignKeys = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        // Includes constraints added by employee, leave, attendance, and payroll migrations.
        $this->assertSame(170 + $this->openingRosterKeys(), (int) $foreignKeys[0]->count);
        $this->assertContains('import_batches_payroll_period_id_foreign', array_column(Schema::getForeignKeys('import_batches'), 'name'));
    }

    public function test_foreign_key_migration_rolls_back_and_can_be_reapplied(): void
    {
        $migration = require database_path('migrations/2026_11_18_000001_add_dbml_foreign_keys.php');

        $migration->down();
        $count = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        // Foreign keys from other migrations remain installed.
        $this->assertSame(34 + $this->openingRosterKeys(), (int) $count[0]->count);

        $migration->up();
        $count = DB::select("SELECT count(*) AS count FROM pg_constraint WHERE contype = 'f' AND connamespace = current_schema()::regnamespace");
        $this->assertSame(170 + $this->openingRosterKeys(), (int) $count[0]->count);
    }

    private function openingRosterKeys(): int
    {
        return Schema::hasTable('employee_opening_roster') ? 3 : 0;
    }
}
