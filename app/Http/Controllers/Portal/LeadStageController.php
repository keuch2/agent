<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\Models\Agent;
use App\Domain\Audit\AuditLogger;
use App\Domain\Leads\Actions\EnsureLeadStages;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Http\Requests\Portal\LeadStagesRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Tenant admins edit the funnel of each agent. Leads of a removed stage go
 * back to the first stage. {agent} is bound under the tenant scope and RLS.
 */
class LeadStageController extends PortalController
{
    public function update(LeadStagesRequest $request, Agent $agent, EnsureLeadStages $ensure, AuditLogger $audit): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->canManageFunnels($user), 403);

        $ensure->handle(collect([$agent]));
        $existing = LeadStage::query()->where('agent_id', $agent->id)->orderBy('position')->get()->keyBy('id');
        $old = $existing->map(fn (LeadStage $s) => $s->only(['id', 'name', 'kind']))->values()->all();

        /** @var array<int, array{id?: int|null, name: string, kind: string, trigger?: string|null}> $stages */
        $stages = $request->validated('stages');

        foreach ($stages as $stage) {
            if (($stage['id'] ?? null) !== null && ! $existing->has($stage['id'])) {
                throw ValidationException::withMessages(['stages' => 'Una de las etapas no es de este agente.']);
            }
        }

        DB::connection((new LeadStage)->getConnectionName())->transaction(function () use ($agent, $stages, $existing): void {
            $kept = [];

            foreach (array_values($stages) as $position => $data) {
                $stage = isset($data['id']) ? $existing[$data['id']] : new LeadStage(['agent_id' => $agent->id]);
                $stage->fill(['name' => trim($data['name']), 'kind' => $data['kind'], 'position' => $position]);
                if (array_key_exists('trigger', $data)) {
                    $stage->trigger = $data['kind'] === 'open' ? $data['trigger'] : null;
                }
                $stage->tenant_id = $agent->tenant_id;
                $stage->save();
                $kept[] = $stage->id;
            }

            $removed = $existing->keys()->diff($kept)->values()->all();
            if ($removed !== []) {
                Lead::query()->whereIn('lead_stage_id', $removed)->update(['lead_stage_id' => $kept[0]]);
                LeadStage::query()->whereIn('id', $removed)->delete();
            }
        });

        $audit->record('lead_stages.updated', $agent, ['stages' => $old], ['stages' => $stages]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Embudo actualizado.']);

        return back();
    }
}
