<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_request_types', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('company_id');
            $table->string('code', 35);
            $table->string('name', 100);
            $table->boolean('charges_vacation')->default(false);
            $table->boolean('requires_approval')->default(true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_request_types');
    }
};
