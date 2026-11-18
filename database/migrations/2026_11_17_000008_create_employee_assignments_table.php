<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_assignments', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('branch_id');
            $table->bigInteger('department_id');
            $table->bigInteger('area_id')->nullable();
            $table->bigInteger('position_id');
            $table->bigInteger('supervisor_employee_id')->nullable();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_assignments');
    }
};
