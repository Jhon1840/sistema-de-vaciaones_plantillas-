<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_incidents', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('attendance_day_id');
            $table->string('incident_type', 40);
            $table->integer('minutes')->nullable();
            $table->string('state', 30);
            $table->text('justification')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_incidents');
    }
};
