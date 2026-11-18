<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacation_ledger', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('employee_id');
            $table->date('entry_date');
            $table->dateTime('recorded_at');
            $table->string('entry_type', 35);
            $table->decimal('delta_days', 10, 2);
            $table->bigInteger('grant_id')->nullable();
            $table->bigInteger('request_id')->nullable();
            $table->bigInteger('request_day_id')->nullable();
            $table->bigInteger('import_row_id')->nullable();
            $table->bigInteger('reversed_entry_id')->nullable();
            $table->text('note')->nullable();
            $table->bigInteger('actor_user_id')->nullable();
            $table->string('source_key', 160);
            $table->unique(['source_key'], 'vacation_ledger_source_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacation_ledger');
    }
};
