<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('code', 30);
            $table->string('legal_name', 200);
            $table->string('trade_name', 150)->nullable();
            $table->string('nit', 40)->nullable();
            $table->string('timezone', 70)->default('America/La_Paz');
            $table->boolean('active')->default(true);
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['code'], 'companies_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companies');
    }
};
