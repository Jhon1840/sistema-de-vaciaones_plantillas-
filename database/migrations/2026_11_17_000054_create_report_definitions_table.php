<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_definitions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('institution_id')->nullable();
            $table->string('code', 50);
            $table->string('name', 180);
            $table->string('report_kind', 35);
            $table->boolean('active')->default(true);
            $table->unique(['code'], 'report_definitions_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_definitions');
    }
};
