<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->foreignId('approver_user_id')->nullable()->constrained('users');
            $table->foreignId('branch_id')->nullable()->constrained('branches');
            $table->string('employee_name', 200)->nullable();
            $table->string('position_name')->nullable();
            $table->string('area_name')->nullable();
            $table->string('branch_name')->nullable();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->text('approver_comment')->nullable();
            $table->json('calendar_summary')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('approver_user_id');
            $table->dropConstrainedForeignId('branch_id');
            $table->dropColumn(['employee_name', 'position_name', 'area_name', 'branch_name', 'start_time', 'end_time', 'approver_comment', 'calendar_summary']);
        });
    }
};
