<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pay_stub_issues', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('payroll_item_id');
            $table->bigInteger('payroll_document_id');
            $table->string('issue_number', 80);
            $table->integer('issue_version')->default(1);
            $table->dateTime('issued_at');
            $table->bigInteger('issued_by_user_id');
            $table->bigInteger('replaces_issue_id')->nullable();
            $table->unique(['issue_number'], 'pay_stub_issues_issue_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_stub_issues');
    }
};
