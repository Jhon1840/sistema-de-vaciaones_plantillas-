<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 30);
            $table->string('name', 180);
            $table->string('category', 30);
            $table->boolean('active')->default(true);
            $table->unique(['code'], 'institutions_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institutions');
    }
};
