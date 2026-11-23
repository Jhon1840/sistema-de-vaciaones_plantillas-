<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dateTime('archived_at')->nullable();
            $table->string('identity_document', 60)->nullable()->change();
            $table->date('hire_date')->nullable()->change();
            $table->date('seniority_date')->nullable()->change();
            if (! Schema::hasIndex('employees', ['employee_code'], 'unique')) {
                $table->unique('employee_code', 'employees_admin_code_unique');
            }
        });
        Schema::create('employee_profiles', function (Blueprint $table): void {
            $table->foreignId('employee_id')->primary()->constrained('employees');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->foreignId('position_id')->nullable()->constrained('positions');
            $table->string('full_name', 255)->nullable();
            $table->string('sex', 10)->nullable();
            $table->string('phone', 80)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('address', 255)->nullable();
            $table->decimal('reported_salary', 18, 2)->nullable();
        });
        if (Schema::hasTable('employee_opening_roster')) {
            $columns = ['employee_id', 'branch_id', 'position_id', 'full_name', 'sex', 'phone', 'email', 'address', 'reported_salary'];
            DB::table('employee_profiles')->insertUsing($columns, DB::table('employee_opening_roster')->select($columns));
        }
    }

    public function down(): void
    {
        if (DB::table('employee_profiles')->exists() || DB::table('employees')->whereNull('identity_document')->orWhereNotNull('archived_at')->exists()) {
            throw new RuntimeException('Cannot roll back employee administration without discarding employee data.');
        }
        Schema::dropIfExists('employee_profiles');
        $ownIndex = Schema::hasIndex('employees', 'employees_admin_code_unique');
        Schema::table('employees', function (Blueprint $table) use ($ownIndex): void {
            if ($ownIndex) {
                $table->dropUnique('employees_admin_code_unique');
            }
            $table->dropColumn('archived_at');
            $table->string('identity_document', 60)->nullable(false)->change();
        });
    }
};
