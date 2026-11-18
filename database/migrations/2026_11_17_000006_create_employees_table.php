<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->bigInteger('user_id')->nullable();
            $table->string('employee_code', 40);
            $table->string('document_type', 12);
            $table->string('identity_document', 60);
            $table->string('identity_complement', 12)->nullable();
            $table->string('first_name', 100);
            $table->string('middle_name', 100)->nullable();
            $table->string('first_surname', 100);
            $table->string('second_surname', 100)->nullable();
            $table->string('married_surname', 100)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->date('hire_date');
            $table->date('seniority_date');
            $table->date('termination_date')->nullable();
            $table->string('status', 25);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['company_id', 'employee_code'], 'employees_company_id_employee_code_unique');
            $table->index(['company_id', 'document_type', 'identity_document', 'identity_complement'], 'employees_company_id_document_type_identity_document_i_d80adfeb');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employees');
    }
};
