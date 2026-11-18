<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_approval_actions', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('request_id');
            $table->bigInteger('actor_user_id');
            $table->string('action', 30);
            $table->text('comment')->nullable();
            $table->dateTime('acted_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_approval_actions');
    }
};
