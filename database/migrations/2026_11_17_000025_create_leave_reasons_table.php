<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_reasons', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('request_type_id');
            $table->string('code', 35);
            $table->string('name', 160);
            $table->boolean('active')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_reasons');
    }
};
