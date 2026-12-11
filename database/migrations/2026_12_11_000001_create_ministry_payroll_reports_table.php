<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ministry_payroll_reports', function (Blueprint $table) {
            $table->foreignId('run_id')->primary()->constrained('payroll_runs');
            $table->foreignId('validated_by_user_id')->constrained('users');
            $table->timestamp('validated_at');
            $table->json('columns');
            $table->json('rows');
            $table->json('references');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ministry_payroll_reports');
    }
};
