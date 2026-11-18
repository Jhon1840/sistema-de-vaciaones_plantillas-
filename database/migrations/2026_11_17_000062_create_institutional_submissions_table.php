<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutional_submissions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('export_id');
            $table->bigInteger('institution_id');
            $table->string('submission_type', 30);
            $table->string('submission_status', 30);
            $table->string('external_reference', 120)->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('payment_at')->nullable();
            $table->bigInteger('supporting_document_id')->nullable();
            $table->bigInteger('recorded_by_user_id');
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutional_submissions');
    }
};
