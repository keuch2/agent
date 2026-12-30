<?php

namespace App\Domain\Leads\Actions;

use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Modules\ModuleStore;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives every agent its funnel (LeadStage::DEFAULTS) the first time it is
 * needed, and returns where new leads enter.
 */
final class EnsureLeadStages
{
    /**
     * @param  Collection<int, Agent>  $agents
     * @return array<int, int> agent ID => ID of its first stage
     */
    public function handle(Collection $agents): array
    {
        if ($agents->isEmpty()) {
            return [];
        }

        $entry = $this->entryStages(array_values($agents->map(fn (Agent $a): int => $a->id)->all()));

        foreach ($agents as $agent) {
            if (isset($entry[$agent->id])) {
                continue;
            }

            $entry[$agent->id] = DB::connection((new LeadStage)->getConnectionName())->transaction(function () use ($agent): int {
                // Two first visits at once must not create the funnel twice.
                DB::connection((new LeadStage)->getConnectionName())->select('SELECT pg_advisory_xact_lock(?, ?)', [8301, $agent->id]);

                $existing = $this->entryStages([$agent->id]);
                if (isset($existing[$agent->id])) {
                    return $existing[$agent->id];
                }

                $ids = [];
                $crm = app(ModuleStore::class)->isEnabled($agent->tenant, ApplyAgentEvents::MODULE);

                foreach ($crm ? LeadStage::CRM_DEFAULTS : LeadStage::DEFAULTS as $position => $default) {
                    $stage = new LeadStage(['agent_id' => $agent->id, 'name' => $default[0], 'position' => $position, 'kind' => $default[1], 'trigger' => $default[2] ?? null]);
                    $stage->tenant_id = $agent->tenant_id;
                    $stage->save();
                    $ids[] = $stage->id;
                }

                return $ids[0];
            });
        }

        return $entry;
    }

    /**
     * @param  list<int>  $agentIds
     * @return array<int, int>
     */
    private function entryStages(array $agentIds): array
    {
        $entry = [];

        foreach (LeadStage::query()->whereIn('agent_id', $agentIds)->orderBy('position')->orderBy('id')->get(['id', 'agent_id']) as $stage) {
            $entry[$stage->agent_id] ??= $stage->id;
        }

        return $entry;
    }
}
