<?php

use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CRM on top of leads: stages the agent moves a lead to by itself, the
 * history of stage changes, sales with their amount, and users who only see
 * the leads they own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_stages', function (Blueprint $table) {
            $table->string('trigger', 20)->nullable()->comment('calificado, pedido_tomado o derivado: lo que mueve un lead acá');
        });

        Schema::table('agents', function (Blueprint $table) {
            $table->unsignedBigInteger('crm_event_cursor')->default(0)->comment('Último evento de n8n aplicado a los leads');
        });

        Schema::table('agent_user', function (Blueprint $table) {
            $table->boolean('own_leads_only')->default(false);
        });

        Schema::create('lead_stage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('from_stage', 40)->nullable();
            $table->string('to_stage', 40);
            $table->string('to_kind', 10);
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('author', 120)->comment('Nombre de quien la movió, o "Agente"');
            $table->string('note', 500)->nullable();
            $table->timestampTz('created_at');

            $table->index(['lead_id', 'id']);
            $table->index(['tenant_id', 'created_at']);
        });

        Schema::create('lead_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('amount', 14, 2);
            $table->char('currency', 3)->default('PYG');
            $table->string('note', 500)->nullable();
            $table->timestampTz('created_at');

            $table->index(['tenant_id', 'created_at']);
            $table->index('lead_id');
        });

        RowLevelSecurity::enableForTable('lead_stage_changes');
        RowLevelSecurity::enableForTable('lead_sales');
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_sales');
        Schema::dropIfExists('lead_stage_changes');
        Schema::table('agent_user', fn (Blueprint $table) => $table->dropColumn('own_leads_only'));
        Schema::table('agents', fn (Blueprint $table) => $table->dropColumn('crm_event_cursor'));
        Schema::table('lead_stages', fn (Blueprint $table) => $table->dropColumn('trigger'));
    }
};
