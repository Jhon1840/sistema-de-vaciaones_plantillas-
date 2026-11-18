<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_devices', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('branch_id');
            $table->string('code', 40);
            $table->string('name', 130);
            $table->string('timezone', 70)->default('America/La_Paz');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_devices');
    }
};
