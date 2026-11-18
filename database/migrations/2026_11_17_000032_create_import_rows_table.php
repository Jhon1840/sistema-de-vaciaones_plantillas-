<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_rows', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('batch_id');
            $table->integer('row_number');
            $table->string('external_key', 120)->nullable();
            $table->jsonb('row_data_json');
            $table->jsonb('validation_errors_json')->nullable();
            $table->string('status', 25);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_rows');
    }
};
