<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('f110_submissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('period_id');
            $table->decimal('declared_credit', 18, 2)->default(0);
            $table->decimal('accepted_credit', 18, 2)->default(0);
            $table->dateTime('submitted_at')->nullable();
            $table->bigInteger('reviewed_by_user_id')->nullable();
            $table->string('status', 25);
            $table->bigInteger('supporting_document_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('f110_submissions');
    }
};
