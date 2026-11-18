<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_batches', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->string('import_type', 45);
            $table->string('original_filename', 255);
            $table->string('file_checksum', 80);
            $table->string('storage_path', 500)->nullable();
            $table->date('cutoff_date')->nullable();
            $table->jsonb('column_mapping_json')->nullable();
            $table->string('status', 25);
            $table->integer('total_rows')->default(0);
            $table->integer('accepted_rows')->default(0);
            $table->integer('rejected_rows')->default(0);
            $table->bigInteger('actor_user_id');
            $table->dateTime('committed_at')->nullable();
            $table->dateTime('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
    }
};
