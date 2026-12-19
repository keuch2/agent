<?php

use App\Support\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp broadcasts: lead tags, Meta message templates and mass sends of a
 * template to a segment of leads, with the result of each recipient.
 *
 * Unlike the agents' conversations (which stay in n8n), templates and
 * broadcasts are sent from here with each agent's WhatsApp Business Account
 * (agents.waba_id + agents.meta_token). Delivery statuses arrive at n8n's
 * webhook and are read from its `estados_mensaje` table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', function (Blueprint $table) {
            $table->string('waba_id', 32)->nullable()->comment('WhatsApp Business Account ID de Meta');
            $table->text('meta_token')->nullable()->comment('Token de Meta, cifrado');
        });

        Schema::table('agent_user', function (Blueprint $table) {
            $table->boolean('can_manage_broadcasts')->default(false)->after('can_manage_leads');
        });

        // Leads can be created by hand and deleted; a deleted lead comes back
        // if the contact writes again (see SyncLeads).
        Schema::table('leads', function (Blueprint $table) {
            $table->string('source', 10)->default('agent')->comment('agent o manual');
            $table->softDeletesTz();
        });

        Schema::create('lead_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->timestamps();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('lead_lead_tag', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_tag_id')->constrained()->cascadeOnDelete();

            $table->unique(['lead_id', 'lead_tag_id']);
            $table->index('lead_tag_id');
        });

        Schema::create('whatsapp_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('meta_id', 32)->nullable();
            $table->string('name', 512);
            $table->string('language', 12);
            $table->string('category', 20);
            $table->string('status', 24)->comment('PENDING, APPROVED, REJECTED, PAUSED, DISABLED… (como en Meta)');
            $table->json('components');
            $table->string('rejected_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['agent_id', 'name', 'language']);
        });

        Schema::create('broadcasts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->foreignId('whatsapp_template_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 120);
            $table->string('phone_number_id', 32);
            // Snapshot of the template, so the history survives its deletion.
            $table->string('template_name', 512);
            $table->string('template_language', 12);
            $table->json('template_components');
            $table->json('segment')->comment('tags, match, exclude');
            $table->json('variables')->comment('de dónde sale cada variable de la plantilla');
            $table->string('status', 12)->default('queued')->index()->comment('queued, sending, completed, canceled, failed');
            $table->string('error')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('broadcast_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('broadcast_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->nullable()->constrained()->nullOnDelete();
            $table->string('telefono', 64);
            $table->string('name')->nullable();
            $table->string('status', 12)->default('pending')->comment('pending, sent, delivered, read, failed');
            $table->string('wamid', 191)->nullable()->index();
            $table->integer('error_code')->nullable();
            $table->string('error', 500)->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->timestampTz('replied_at')->nullable();
            $table->text('reply')->nullable();
            $table->string('sentiment', 10)->nullable()->comment('positive, neutral o negative');
            $table->timestamps();

            $table->unique(['broadcast_id', 'telefono']);
            $table->index(['broadcast_id', 'status']);
            $table->index('lead_id');
        });

        foreach (['lead_tags', 'lead_lead_tag', 'whatsapp_templates', 'broadcasts', 'broadcast_recipients'] as $table) {
            RowLevelSecurity::enableForTable($table);
        }
    }

    public function down(): void
    {
        foreach (['broadcast_recipients', 'broadcasts', 'whatsapp_templates', 'lead_lead_tag', 'lead_tags'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn(['source', 'deleted_at']));
        Schema::table('agent_user', fn (Blueprint $table) => $table->dropColumn('can_manage_broadcasts'));
        Schema::table('agents', fn (Blueprint $table) => $table->dropColumn(['waba_id', 'meta_token']));
    }
};
