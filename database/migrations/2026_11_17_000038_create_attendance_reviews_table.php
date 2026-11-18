<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_reviews', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('incident_id');
            $table->bigInteger('reviewer_user_id');
            $table->string('previous_state', 30);
            $table->string('new_state', 30);
            $table->text('comment')->nullable();
            $table->dateTime('reviewed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_reviews');
    }
};
