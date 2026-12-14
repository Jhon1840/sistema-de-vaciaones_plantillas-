<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_pension_regimes', function (Blueprint $table): void {
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('effective_month');
            $table->boolean('retired');
            $table->boolean('contributes');
            $table->string('evidence')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->primary(['employee_id', 'effective_month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_pension_regimes');
    }
};
