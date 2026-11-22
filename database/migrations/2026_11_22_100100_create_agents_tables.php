<?php

use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agents run in n8n; here they are only registered, assigned to a tenant and
 * granted to users. Their data (conversations, events) is read from the n8n
 * "agentes" database through the read-only `agentes` connection.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('workflow_id', 64)->unique()->comment('ID del workflow del agente en n8n');
            $table->string('status')->default('active')->index();
            $table->timestamps();
        });

        // An agent keeps its history when Meta's phone number changes (test
        // number -> definitive one): every number it ever used stays here.
        Schema::create('agent_phone_numbers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('phone_number_id', 32)->unique()->comment('Phone Number ID de Meta');
            $table->string('display_phone', 32)->nullable();
            $table->timestamps();
        });

        // What a viewer user may see of an agent. Tenant admins see every
        // agent of their tenant with every permission, without rows here.
        Schema::create('agent_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->boolean('can_view_conversations')->default(true);
            $table->boolean('can_view_actions')->default(true);
            $table->boolean('can_view_stats')->default(true);
            $table->boolean('can_view_full_phone')->default(false);
            $table->boolean('can_export')->default(false);
            $table->timestamps();

            $table->unique(['agent_id', 'user_id']);
        });

        foreach (['agents', 'agent_phone_numbers', 'agent_user'] as $table) {
            RowLevelSecurity::enableForTable($table);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_user');
        Schema::dropIfExists('agent_phone_numbers');
        Schema::dropIfExists('agents');
    }
};
