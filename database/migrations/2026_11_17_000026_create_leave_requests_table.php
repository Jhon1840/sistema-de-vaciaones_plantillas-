<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('request_no', 45);
            $table->bigInteger('employee_id');
            $table->bigInteger('request_type_id');
            $table->bigInteger('reason_id')->nullable();
            $table->bigInteger('approver_employee_id')->nullable();
            $table->bigInteger('submitted_by_user_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('requested_days', 10, 2);
            $table->text('applicant_comment')->nullable();
            $table->string('state', 25);
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->dateTime('updated_at')->nullable();
            $table->unique(['request_no'], 'leave_requests_request_no_unique');
            $table->index(['employee_id', 'start_date', 'end_date'], 'leave_requests_employee_id_start_date_end_date_index');
            $table->index(['approver_employee_id', 'state'], 'leave_requests_approver_employee_id_state_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
