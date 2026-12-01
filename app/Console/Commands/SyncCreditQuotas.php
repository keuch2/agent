<?php

namespace App\Console\Commands;

use App\Domain\Agents\Actions\SyncCreditQuota;
use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rewrites every tenant's credit quota in the n8n database (cupos_credito).
 * For the first deploy of the feature and to recover from a failed sync.
 */
#[Signature('agents:sync-credit-quotas')]
#[Description('Copia el cupo mensual de créditos de IA de cada empresa a la base de n8n')]
class SyncCreditQuotas extends Command
{
    public function handle(SyncCreditQuota $sync): int
    {
        $tenants = Tenant::on(TenantContext::ADMIN_CONNECTION)->orderBy('id')->get();

        foreach ($tenants as $tenant) {
            $sync->handle($tenant);
            $limit = CreditQuota::monthlyLimit($tenant);
            $this->line(sprintf('%s: %s', $tenant->name, $limit === null ? 'sin límite' : "{$limit} créditos por mes"));
        }

        $this->info("Cupos sincronizados: {$tenants->count()} empresas.");

        return self::SUCCESS;
    }
}
