<?php

namespace App\Domain\Agents\Actions;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copies a tenant's monthly credit quota to `cupos_credito` in the n8n
 * database, one row per phone number ID of its agents, so the agents can stop
 * calling Claude when the quota runs out. It is the only table the portal
 * writes in that database. Run it whenever the quota, the timezone or the
 * tenant's phone numbers change.
 */
final class SyncCreditQuota
{
    public const string FAILED_MESSAGE = 'No se pudo actualizar el cupo de créditos en n8n. Volvé a guardar o corré php artisan agents:sync-credit-quotas.';

    /**
     * For the admin panel: the n8n database may be unreachable, and saving the
     * tenant or agent must not fail because of it. Returns false on failure.
     */
    public function trySync(Tenant ...$tenants): bool
    {
        try {
            foreach ($tenants as $tenant) {
                $this->handle($tenant);
            }

            return true;
        } catch (Throwable $e) {
            Log::error('No se pudo copiar el cupo de créditos a n8n', ['tenants' => array_map(fn (Tenant $t) => $t->id, $tenants), 'error' => $e->getMessage()]);

            return false;
        }
    }

    public function handle(Tenant $tenant): void
    {
        $limit = CreditQuota::monthlyLimit($tenant);
        $phoneNumberIds = AgentPhoneNumber::on(TenantContext::ADMIN_CONNECTION)
            ->where('tenant_id', $tenant->id)
            ->pluck('phone_number_id')
            ->all();

        DB::connection(AgentData::CONNECTION)->transaction(function ($db) use ($tenant, $limit, $phoneNumberIds): void {
            $db->table('cupos_credito')->where('cupo', (string) $tenant->id)->delete();

            if ($limit === null || $phoneNumberIds === []) {
                return;
            }

            $db->table('cupos_credito')->upsert(
                array_map(fn (string $id): array => [
                    'phone_number_id' => $id,
                    'cupo' => (string) $tenant->id,
                    'creditos_mes' => $limit,
                    'zona' => $tenant->timezone,
                    'actualizado' => now(),
                ], array_values($phoneNumberIds)),
                ['phone_number_id'],
                ['cupo', 'creditos_mes', 'zona', 'actualizado'],
            );
        });
    }
}
