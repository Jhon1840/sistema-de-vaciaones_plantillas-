<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->bigInteger('actor_user_id')->nullable();
            $table->string('entity_type', 100);
            $table->bigInteger('entity_id');
            $table->string('action', 50);
            $table->jsonb('old_values_json')->nullable();
            $table->jsonb('new_values_json')->nullable();
            $table->string('request_id', 100)->nullable();
            $table->dateTime('created_at');
            $table->index(['entity_type', 'entity_id', 'created_at'], 'audit_logs_entity_type_entity_id_created_at_index');
            $table->index(['actor_user_id', 'created_at'], 'audit_logs_actor_user_id_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
