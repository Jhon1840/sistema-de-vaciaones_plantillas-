<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_events', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('import_row_id')->nullable();
            $table->bigInteger('device_id')->nullable();
            $table->bigInteger('employee_id')->nullable();
            $table->string('biometric_code_raw', 80);
            $table->dateTime('occurred_at');
            $table->string('direction', 15)->nullable();
            $table->string('event_fingerprint', 120);
            $table->jsonb('raw_payload_json')->nullable();
            $table->unique(['event_fingerprint'], 'attendance_events_event_fingerprint_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
    }
};
