<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_affiliations', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->bigInteger('institution_id');
            $table->string('affiliation_type', 30);
            $table->string('affiliation_number', 100);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->dateTime('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_affiliations');
    }
};
