<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The shared agent (App\Domain\Modules\ModuleStore::SHARED_WORKFLOW) is one n8n
 * workflow for many tenants. Every other workflow still belongs to one agent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agents', fn (Blueprint $table) => $table->dropUnique(['workflow_id']));
        DB::statement("CREATE UNIQUE INDEX agents_workflow_id_unique ON agents (workflow_id) WHERE workflow_id <> 'AgenteComun00001'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX agents_workflow_id_unique');
        Schema::table('agents', fn (Blueprint $table) => $table->unique('workflow_id'));
    }
};
