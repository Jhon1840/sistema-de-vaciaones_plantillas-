<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attached_documents', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id')->nullable();
            $table->bigInteger('leave_request_id')->nullable();
            $table->bigInteger('attendance_incident_id')->nullable();
            $table->string('kind', 50);
            $table->string('disk', 40);
            $table->string('path', 500);
            $table->string('checksum', 80)->nullable();
            $table->bigInteger('uploaded_by_user_id');
            $table->dateTime('uploaded_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attached_documents');
    }
};
