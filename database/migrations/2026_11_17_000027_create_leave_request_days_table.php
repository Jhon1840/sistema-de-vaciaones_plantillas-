<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_request_days', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('request_id');
            $table->date('work_date');
            $table->string('portion', 15);
            $table->time('scheduled_start')->nullable();
            $table->time('scheduled_end')->nullable();
            $table->decimal('charge_days', 10, 2);
            $table->bigInteger('schedule_assignment_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_days');
    }
};
