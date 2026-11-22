<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The agents moved to n8n (agentic.codexpy.com): this app no longer receives
 * WhatsApp messages nor bills by plan. Drops what production already had; on
 * a fresh database these tables never existed and every step is a no-op.
 * Also folds the old supervisor/advisor roles into the new "viewer" role.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['messages', 'conversations', 'contacts', 'channels'] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('tenants', 'plan_id')) {
            Schema::table('tenants', fn ($table) => $table->dropConstrainedForeignId('plan_id'));
        }

        Schema::dropIfExists('plans');

        $this->foldLegacyRoles();
    }

    public function down(): void
    {
        // Not reversible: the legacy channel and billing data is gone.
    }

    private function foldLegacyRoles(): void
    {
        $legacy = DB::table('roles')->whereIn('name', ['supervisor', 'advisor'])->pluck('id');

        if ($legacy->isEmpty()) {
            return;
        }

        $viewer = DB::table('roles')->whereNull('tenant_id')->where('name', 'viewer')->where('guard_name', 'web')->value('id')
            ?? DB::table('roles')->insertGetId(['name' => 'viewer', 'guard_name' => 'web', 'tenant_id' => null, 'created_at' => now(), 'updated_at' => now()]);

        DB::statement(
            'INSERT INTO model_has_roles (role_id, model_type, model_id, tenant_id)
             SELECT DISTINCT CAST(? AS bigint), model_type, model_id, tenant_id FROM model_has_roles WHERE role_id = ANY(?::bigint[])
             ON CONFLICT DO NOTHING',
            [$viewer, '{'.$legacy->implode(',').'}'],
        );

        DB::table('roles')->whereIn('id', $legacy)->delete();
        DB::table('permissions')->where('name', '!=', 'users.manage')->delete();
    }
};
