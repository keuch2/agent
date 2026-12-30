<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Agents\Actions\SyncCreditQuota;
use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AgentRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Agents built in n8n, registered here to assign them to a tenant. Runs on
 * the platform connection (EnsureSuperadmin), across tenants.
 */
class AgentController extends Controller
{
    /** Hours without messages after which an active agent is flagged. */
    public const int SILENCE_HOURS = 48;

    public function index(AgentData $data): Response
    {
        $agents = Agent::query()->with(['tenant:id,name', 'phoneNumbers'])->orderBy('name')->get();
        $known = array_values($agents->flatMap(fn (Agent $a) => $a->phoneNumberIds())->all());

        [$health, $unknown, $dataError] = $this->readHealth($data, $known);

        return Inertia::render('admin/agents/index', [
            'agents' => $agents->map(function (Agent $agent) use ($health): array {
                $last = collect($agent->phoneNumberIds())->map(fn ($id) => $health[$id]['last_message'] ?? null)->filter()->max();
                $failed = collect($agent->phoneNumberIds())->sum(fn ($id) => $health[$id]['failed_alerts_24h'] ?? 0);

                return [
                    'id' => $agent->id,
                    'name' => $agent->name,
                    'workflow_id' => $agent->workflow_id,
                    'tenant' => $agent->tenant->name,
                    'status' => $agent->status->value,
                    'status_label' => $agent->status->label(),
                    'phone_numbers' => $agent->phoneNumbers->map(fn (AgentPhoneNumber $n) => $n->display_phone ?? $n->phone_number_id)->values(),
                    'last_message' => $last,
                    'failed_alerts_24h' => $failed,
                    // Without a number there is nothing to hear from yet.
                    'silent' => $agent->status === AgentStatus::Active
                        && $agent->phoneNumberIds() !== []
                        && ($last === null || now()->diffInHours($last) >= self::SILENCE_HOURS),
                ];
            }),
            'unknownNumbers' => $unknown,
            'dataError' => $dataError,
            'silenceHours' => self::SILENCE_HOURS,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/agents/form', $this->formOptions());
    }

    public function store(AgentRequest $request, AuditLogger $audit, SyncCreditQuota $syncQuota): RedirectResponse
    {
        $agent = DB::transaction(function () use ($request): Agent {
            $agent = Agent::query()->create($this->attributes($request));
            $this->syncPhoneNumbers($agent, $request->validated('phone_numbers'));

            return $agent;
        });

        $audit->record('agent.created', $agent, new: $agent->only(['name', 'workflow_id', 'status']), tenantId: $agent->tenant_id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agente registrado.']);
        $this->syncQuota($syncQuota, $agent->tenant_id);

        return to_route('admin.agents.edit', $agent);
    }

    public function edit(Agent $agent): Response
    {
        $agent->load('phoneNumbers');

        return Inertia::render('admin/agents/form', [
            ...$this->formOptions(),
            'agent' => $agent->only(['id', 'tenant_id', 'name', 'workflow_id', 'waba_id']) + [
                'has_meta_token' => filled($agent->meta_token),
                'status' => $agent->status->value,
                'phone_numbers' => $agent->phoneNumbers->map(fn (AgentPhoneNumber $n) => $n->only(['phone_number_id', 'display_phone']))->values(),
            ],
            // Where its behaviour is edited: the shared agent here, any other in its n8n workflow.
            'shared' => $agent->workflow_id === ModuleStore::SHARED_WORKFLOW,
            'n8nUrl' => rtrim((string) config('services.n8n.url'), '/').'/workflow/'.$agent->workflow_id,
        ]);
    }

    public function update(AgentRequest $request, Agent $agent, AuditLogger $audit, SyncCreditQuota $syncQuota): RedirectResponse
    {
        $previousTenantId = $agent->tenant_id;

        DB::transaction(function () use ($request, $agent): void {
            $agent->fill($this->attributes($request));

            // Moving an agent to another tenant revokes the old tenant's access.
            if ($agent->isDirty('tenant_id')) {
                AgentAssignment::query()->where('agent_id', $agent->id)->delete();
            }

            $agent->save();
            $this->syncPhoneNumbers($agent, $request->validated('phone_numbers'));
        });

        $audit->recordChanges('agent.updated', $agent, tenantId: $agent->tenant_id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agente actualizado.']);
        $this->syncQuota($syncQuota, $previousTenantId, $agent->tenant_id);

        return back();
    }

    /**
     * The Meta token is write-only: an empty field keeps the stored one, and
     * removing the WABA ID removes it.
     *
     * @return array<string, mixed>
     */
    private function attributes(AgentRequest $request): array
    {
        $values = $request->safe()->only(['tenant_id', 'name', 'workflow_id', 'status', 'waba_id']);

        if ($request->filled('meta_token')) {
            $values['meta_token'] = $request->validated('meta_token');
        } elseif (blank($values['waba_id'] ?? null)) {
            $values['meta_token'] = null;
        }

        return $values;
    }

    /**
     * The agent's phone numbers carry the tenant's credit quota in n8n; moving
     * a number or the agent changes whose quota it uses.
     */
    private function syncQuota(SyncCreditQuota $syncQuota, int ...$tenantIds): void
    {
        $byId = Tenant::query()->whereIn('id', array_unique($tenantIds))->get()->keyBy('id');
        $tenants = array_values(array_filter(array_map(fn (int $id) => $byId->get($id), array_unique($tenantIds))));

        if (! $syncQuota->trySync(...$tenants)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => SyncCreditQuota::FAILED_MESSAGE]);
        }

        // In the given order: the previous tenant releases the numbers first.
        if (! app(ModuleStore::class)->trySync(...$tenants)) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => ModuleStore::FAILED_MESSAGE]);
        }
    }

    /**
     * @param  list<array{phone_number_id: string, display_phone: string|null}>  $numbers
     */
    private function syncPhoneNumbers(Agent $agent, array $numbers): void
    {
        $ids = array_column($numbers, 'phone_number_id');
        AgentPhoneNumber::query()->where('agent_id', $agent->id)->whereNotIn('phone_number_id', $ids)->delete();

        foreach ($numbers as $number) {
            AgentPhoneNumber::query()->updateOrCreate(
                ['phone_number_id' => $number['phone_number_id']],
                ['agent_id' => $agent->id, 'tenant_id' => $agent->tenant_id, 'display_phone' => $number['display_phone']],
            );
        }
    }

    /**
     * The n8n database may be unreachable; the panel still lists the agents.
     *
     * @param  list<string>  $known
     * @return array{0: array<string, array{last_message: string|null, failed_alerts_24h: int}>, 1: list<array<string, mixed>>, 2: bool}
     */
    private function readHealth(AgentData $data, array $known): array
    {
        try {
            return [$data->health($known), $data->unknownPhoneNumbers($known), false];
        } catch (Throwable $e) {
            Log::warning('No se pudo leer la base de agentes de n8n', ['error' => $e->getMessage()]);

            return [[], [], true];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'tenants' => Tenant::query()->orderBy('name')->get(['id', 'name']),
            'statuses' => AgentStatus::options(),
        ];
    }
}
