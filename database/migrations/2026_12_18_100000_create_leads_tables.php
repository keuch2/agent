<?php

use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leads: every contact that writes to an agent becomes a lead (one per agent
 * and contact), with a card the team fills in and a stage of the agent's
 * sales funnel. The conversation itself stays in n8n; the lead keeps the
 * contact key (`telefono`, as in n8n's session_id) and a summary of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Each agent has its own funnel; the first stage (lowest position)
        // is where new leads enter.
        Schema::create('lead_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->unsignedSmallInteger('position');
            $table->string('kind', 10)->default('open')->comment('open, won o lost');
            $table->timestamps();

            $table->index(['agent_id', 'position']);
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('telefono', 64)->comment('Contacto en n8n: teléfono, fb-<PSID> o ig-<IGSID>');
            $table->foreignId('lead_stage_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();

            // Filled in by the team.
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('company')->nullable();
            $table->string('interest')->nullable();
            $table->text('notes')->nullable();
            $table->date('next_follow_up_on')->nullable();

            // Copied from n8n by SyncLeads.
            $table->string('profile_name')->nullable();
            $table->unsignedBigInteger('conversation_id')->nullable()->comment('ID del primer mensaje en n8n_chat_histories');
            $table->timestampTz('first_message_at')->nullable();
            $table->timestampTz('last_message_at')->nullable();
            $table->unsignedInteger('message_count')->default(0);
            $table->boolean('handed_over')->default(false);
            $table->timestamps();

            $table->unique(['agent_id', 'telefono']);
            $table->index(['tenant_id', 'last_message_at']);
        });

        Schema::table('agent_user', function (Blueprint $table) {
            $table->boolean('can_manage_leads')->default(false)->after('can_view_conversations');
        });

        RowLevelSecurity::enableForTable('lead_stages');
        RowLevelSecurity::enableForTable('leads');
    }

    public function down(): void
    {
        Schema::table('agent_user', fn (Blueprint $table) => $table->dropColumn('can_manage_leads'));
        Schema::dropIfExists('leads');
        Schema::dropIfExists('lead_stages');
    }
};
