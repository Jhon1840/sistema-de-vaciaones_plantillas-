<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_calendar_coverage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->unsignedSmallInteger('year');
            $table->string('source_checksum', 64);
            $table->timestamps();
            $table->unique(['company_id', 'branch_id', 'year'], 'leave_calendar_coverage_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_calendar_coverage');
    }
};
