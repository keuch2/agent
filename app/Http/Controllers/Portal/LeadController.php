<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Agents\Models\Agent;
use App\Domain\Audit\AuditLogger;
use App\Domain\Broadcasts\Actions\SyncBroadcastResults;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Support\LeadEngagement;
use App\Domain\Leads\Actions\ApplyAgentEvents;
use App\Domain\Leads\Actions\EnsureLeadStages;
use App\Domain\Leads\Actions\ImportLeads;
use App\Domain\Leads\Actions\MoveLead;
use App\Domain\Leads\Actions\SyncLeads;
use App\Domain\Leads\Enums\LeadStageKind;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadSale;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Domain\Leads\Models\LeadTag;
use App\Domain\Modules\FollowUps;
use App\Domain\Modules\ModuleStore;
use App\Domain\Modules\Orders;
use App\Domain\Modules\ProfileFields;
use App\Domain\Modules\Routing;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use App\Http\Requests\Portal\LeadBulkRequest;
use App\Http\Requests\Portal\LeadRequest;
use App\Http\Requests\Portal\LeadStoreRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Leads: one card per contact of each agent, with the conversation history
 * read from n8n. Visible with ViewConversations, editable with ManageLeads.
 */
class LeadController extends PortalController
{
    private const int PER_PAGE = 25;

    private const array STATUSES = ['handed_over', 'paused', 'follow_up'];

    public function index(Request $request, AgentData $data, SyncLeads $sync, EnsureLeadStages $stages, SyncBroadcastResults $results): Response
    {
        $user = $this->user($request);
        $all = $this->access->grantsWith($user, AgentAbility::ViewConversations);
        abort_if($all->isEmpty(), 403);

        $grants = $this->grants($request, AgentAbility::ViewConversations);
        $agents = $grants->map(fn (AgentGrant $g) => $g->agent)->values();
        $sync->handle($agents);

        $filters = $this->filters($request->query());
        if ($filters['broadcast'] !== null || $filters['engagement'] !== null) {
            $results->handle();
        }

        $pauses = $this->pauses($data, $grants);
        $query = $this->filtered($filters, $grants, $pauses, $data, $user, $this->timezone($request));
        $stageId = $filters['stage'];
        $search = $filters['q'];

        // The funnel is per agent: stage tabs only when one agent is shown.
        $funnelAgent = $agents->count() === 1 ? $agents->first() : null;
        $funnel = [];
        if ($funnelAgent instanceof Agent) {
            $stages->handle(collect([$funnelAgent]));
            $counts = (clone $query)->toBase()->selectRaw('lead_stage_id, count(*) AS total')->groupBy('lead_stage_id')->pluck('total', 'lead_stage_id');
            $funnel = LeadStage::query()->where('agent_id', $funnelAgent->id)->orderBy('position')->get()
                ->map(fn (LeadStage $s) => $s->toOption() + ['count' => (int) ($counts[$s->id] ?? 0)])->values()->all();
        }

        if ($stageId !== null) {
            $query->where('lead_stage_id', $stageId);
        }

        $today = CarbonImmutable::now($this->timezone($request))->toDateString();
        $leads = $query->with(['stage', 'owner:id,name', 'tags:id,name'])
            ->orderByRaw('last_message_at DESC NULLS LAST')->orderByDesc('id')
            ->paginate(self::PER_PAGE)->withQueryString()
            ->through(function (Lead $lead) use ($grants, $pauses, $today): array {
                $grant = $grants->get($lead->agent_id);

                return [
                    'id' => $lead->id,
                    'name' => $lead->displayName(),
                    'phone' => $this->phone($lead->telefono, $grant),
                    'agent' => $grant?->agent->name,
                    'company' => $lead->company,
                    'stage' => $lead->stage?->toOption(),
                    'tags' => $lead->tags->map(fn (LeadTag $t) => $t->only(['id', 'name']))->values(),
                    'owner' => $lead->owner?->name,
                    'last_at' => $lead->last_message_at?->toIso8601String(),
                    'messages' => $lead->message_count,
                    'handed_over' => $lead->handed_over,
                    'paused_until' => $pauses[$lead->agent_id.':'.$lead->telefono] ?? null,
                    'follow_up' => $lead->next_follow_up_on?->toDateString(),
                    'follow_up_due' => $lead->next_follow_up_on !== null && $lead->next_follow_up_on->toDateString() <= $today,
                ];
            });

        return Inertia::render('leads/index', [
            'leads' => $leads,
            'agents' => $this->agentOptions($all),
            'funnel' => $funnel,
            'funnelAgent' => $funnelAgent?->only(['id', 'name']),
            'owners' => $this->owners(),
            'filters' => [
                'agent' => $request->integer('agent') ?: null,
                'q' => $search === '' ? null : $search,
                'status' => $filters['status'],
                'owner' => $filters['owner'],
                'stage' => $stageId,
                'tags' => $filters['tags'],
                'broadcast' => $filters['broadcast'],
                'result' => $filters['result'],
                'engagement' => $filters['engagement'],
            ],
            'tags' => $this->tagOptions(),
            'broadcast' => $filters['broadcast'] === null ? null : Broadcast::query()->whereIn('agent_id', $all->keys()->all())->find($filters['broadcast'])?->only(['id', 'name']),
            'results' => BroadcastRecipient::RESULTS,
            'engagements' => LeadEngagement::KINDS,
            'manageableAgents' => $this->agentOptions($all->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ManageLeads))),
            'canExport' => $all->contains(fn (AgentGrant $g) => $g->allows(AgentAbility::Export)),
            'canManageFunnels' => $this->access->canManageFunnels($user),
            'stageKinds' => LeadStageKind::options(),
            'stageTriggers' => $this->crmEnabled($request)
                ? collect(ApplyAgentEvents::TRIGGER_LABELS)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values()->all()
                : [],
        ]);
    }

    public function show(Request $request, Lead $lead, AgentData $data, SyncLeads $sync, AuditLogger $audit): Response
    {
        $grant = $this->leadGrant($request, $lead);
        $sync->handle(collect([$grant->agent]));
        $lead->refresh()->load(['stage', 'tags:id,name']);

        $pids = $grant->phoneNumberIds();
        $pause = collect($data->activePauses($pids))->firstWhere('telefono', $lead->telefono);
        $fullPhone = $grant->allows(AgentAbility::ViewFullPhone);

        $actions = $grant->allows(AgentAbility::ViewActions)
            ? $data->actions($pids, ['telefono' => $lead->telefono], 100, 0)['rows']
            : [];

        $audit->record('lead.viewed', $lead);

        return Inertia::render('leads/show', [
            'lead' => [
                'id' => $lead->id,
                'display_name' => $lead->displayName(),
                'name' => $lead->name,
                'profile_name' => $lead->profile_name,
                'phone' => $this->phone($lead->telefono, $grant),
                'channel' => PhoneFormatter::channel($lead->telefono),
                'agent' => $grant->agent->name,
                'email' => $lead->email,
                'contact_phone' => $fullPhone ? $lead->contact_phone : null,
                'company' => $lead->company,
                'interest' => $lead->interest,
                'notes' => $lead->notes,
                'next_follow_up_on' => $lead->next_follow_up_on?->toDateString(),
                'lead_stage_id' => $lead->lead_stage_id,
                'owner_id' => $lead->owner_id,
                'first_message_at' => $lead->first_message_at?->toIso8601String(),
                'last_message_at' => $lead->last_message_at?->toIso8601String(),
                'message_count' => $lead->message_count,
                'handed_over' => $lead->handed_over,
                'paused_until' => $pause['hasta'] ?? null,
                'source' => $lead->source,
                'tags' => $lead->tags->pluck('name')->values(),
            ],
            'allTags' => LeadTag::query()->orderBy('name')->pluck('name'),
            'stages' => LeadStage::query()->where('agent_id', $lead->agent_id)->orderBy('position')->get()
                ->map(fn (LeadStage $s) => $s->toOption())->values(),
            'owners' => $this->owners(),
            'canEdit' => $grant->allows(AgentAbility::ManageLeads),
            'canEditContactPhone' => $fullPhone,
            'messages' => $data->messages($pids, $lead->telefono),
            'profile' => $this->profile($request, $pids, $lead->telefono),
            'orders' => $this->orders($request, $pids, $lead->telefono),
            'seller' => $this->seller($request, $pids, $lead->telefono),
            'crm' => $this->crm($request, $lead, $grant),
            'events' => array_values(array_map(fn (array $a) => [
                'type' => $a['tipo'],
                'at' => $a['creado'],
                'data' => $a['datos'],
            ], array_filter($actions, fn (array $a) => $a['tipo'] !== 'derivacion'))),
        ]);
    }

    /**
     * What the agent saved of the contact (modules of n8n). Null for tenants
     * without modules, when there is nothing, or if n8n cannot be read.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array<string, mixed>|null
     */
    private function profile(Request $request, array $phoneNumberIds, string $telefono): ?array
    {
        $tenant = $request->attributes->get('tenant');

        if (! $tenant instanceof Tenant || app(ModuleStore::class)->enabled($tenant) === []) {
            return null;
        }

        try {
            return app(ProfileFields::class)->profile($tenant, $phoneNumberIds, $telefono);
        } catch (Throwable $e) {
            Log::warning('No se pudo leer la ficha del contacto en n8n', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * CRM module: history of the lead's stages and its sales.
     *
     * @return array<string, mixed>|null
     */
    private function crm(Request $request, Lead $lead, AgentGrant $grant): ?array
    {
        $tenant = $request->attributes->get('tenant');

        if (! $tenant instanceof Tenant || ! app(ModuleStore::class)->isEnabled($tenant, ApplyAgentEvents::MODULE)) {
            return null;
        }

        $kinds = LeadStage::query()->where('agent_id', $lead->agent_id)->pluck('kind')->map(fn (LeadStageKind $k) => $k->value);

        return [
            'history' => LeadStageChange::query()->where('lead_id', $lead->id)->orderByDesc('id')->limit(50)->get()
                ->map(fn (LeadStageChange $c) => ['id' => $c->id, 'at' => $c->created_at->toIso8601String(), 'from' => $c->from_stage, 'to' => $c->to_stage, 'kind' => $c->to_kind, 'author' => $c->author, 'note' => $c->note])->all(),
            'sales' => LeadSale::query()->where('lead_id', $lead->id)->orderByDesc('id')->limit(50)->get()
                ->map(fn (LeadSale $s) => ['id' => $s->id, 'at' => $s->created_at->toIso8601String(), 'amount' => (float) $s->amount, 'currency' => $s->currency, 'note' => $s->note])->all(),
            'currency' => app(ModuleStore::class)->currency($tenant),
            'canSell' => $grant->allows(AgentAbility::ManageLeads) && $kinds->contains(LeadStageKind::Won->value),
            'canLose' => $grant->allows(AgentAbility::ManageLeads) && $kinds->contains(LeadStageKind::Lost->value),
        ];
    }

    /**
     * The seller marks the sale: its amount is saved and the lead goes to the
     * funnel's won stage. A lead can have several sales.
     */
    public function sale(Request $request, Lead $lead, MoveLead $move, AuditLogger $audit): RedirectResponse
    {
        [$tenant, $stage] = $this->closing($request, $lead, LeadStageKind::Won);
        $input = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [], ['amount' => 'monto', 'note' => 'nota']);

        $currency = app(ModuleStore::class)->currency($tenant);
        $sale = new LeadSale(['lead_id' => $lead->id, 'agent_id' => $lead->agent_id, 'user_id' => $this->user($request)->id,
            'amount' => $input['amount'], 'currency' => $currency, 'note' => $input['note'] ?? null, 'created_at' => now()]);
        $sale->tenant_id = $lead->tenant_id;
        $sale->save();

        $note = trim("Venta por {$currency} ".number_format((float) $input['amount'], $currency === 'PYG' ? 0 : 2, ',', '.').'. '.($input['note'] ?? ''));
        if (! $move->handle($lead, $stage, $this->user($request), $note)) {
            $move->record($lead, $stage->name, $stage, $this->user($request), $note);
        }

        // For the repurchase reminders, which n8n sends.
        $number = $lead->agent->phoneNumberIds()[0] ?? null;
        if ($number !== null) {
            app(FollowUps::class)->recordPurchase($tenant, $number, $lead->telefono, (float) $input['amount'], (string) ($input['note'] ?? ''));
        }

        $audit->record('lead.sold', $lead, new: ['amount' => $input['amount'], 'currency' => $currency]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Venta registrada.']);

        return back();
    }

    /**
     * The lead did not buy: it goes to the funnel's lost stage, with the reason.
     */
    public function lose(Request $request, Lead $lead, MoveLead $move, AuditLogger $audit): RedirectResponse
    {
        [, $stage] = $this->closing($request, $lead, LeadStageKind::Lost);
        $input = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'motivo']);

        $move->handle($lead, $stage, $this->user($request), $input['note']);
        $audit->record('lead.lost', $lead, new: ['note' => $input['note']]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead marcado como no concretado.']);

        return back();
    }

    /**
     * @return array{0: Tenant, 1: LeadStage}
     */
    private function closing(Request $request, Lead $lead, LeadStageKind $kind): array
    {
        $grant = $this->leadGrant($request, $lead);
        abort_unless($grant->allows(AgentAbility::ManageLeads), 403);

        $tenant = $request->attributes->get('tenant');
        abort_unless($tenant instanceof Tenant && app(ModuleStore::class)->isEnabled($tenant, ApplyAgentEvents::MODULE), 404);

        $stage = LeadStage::query()->where('agent_id', $lead->agent_id)->where('kind', $kind->value)->orderBy('position')->first();
        if ($stage === null) {
            throw ValidationException::withMessages(['amount' => 'El embudo de este agente no tiene una etapa de ese tipo: agregala en "Editar embudo".', 'note' => 'El embudo de este agente no tiene una etapa de ese tipo.']);
        }

        return [$tenant, $stage];
    }

    /**
     * The seller the agent assigned the contact to (module "reparto").
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{name: string, since: string}|null
     */
    private function seller(Request $request, array $phoneNumberIds, string $telefono): ?array
    {
        $tenant = $request->attributes->get('tenant');

        if (! $tenant instanceof Tenant || ! app(ModuleStore::class)->isEnabled($tenant, Routing::MODULE)) {
            return null;
        }

        try {
            return app(Routing::class)->sellerOf($tenant, $phoneNumberIds, $telefono);
        } catch (Throwable $e) {
            Log::warning('No se pudo leer el vendedor del contacto en n8n', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Orders the agent took from the contact; null when the tenant does not
     * have the module.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{label: string, rows: list<array<string, mixed>>}|null
     */
    private function orders(Request $request, array $phoneNumberIds, string $telefono): ?array
    {
        $tenant = $request->attributes->get('tenant');

        if (! $tenant instanceof Tenant || ! app(ModuleStore::class)->isEnabled($tenant, Orders::MODULE)) {
            return null;
        }

        try {
            $orders = app(Orders::class);

            return [
                'label' => $orders->label($tenant),
                'rows' => array_map(fn (array $o): array => array_diff_key($o, ['phone_number_id' => true, 'telefono' => true]), $orders->ofContact($tenant, $phoneNumberIds, $telefono)),
            ];
        } catch (Throwable $e) {
            Log::warning('No se pudieron leer los pedidos del contacto en n8n', ['error' => $e->getMessage()]);

            return null;
        }
    }

    public function update(LeadRequest $request, Lead $lead, AuditLogger $audit, MoveLead $move): RedirectResponse
    {
        $grant = $this->leadGrant($request, $lead);
        abort_unless($grant->allows(AgentAbility::ManageLeads), 403);

        $values = $request->validated();
        if (! $grant->allows(AgentAbility::ViewFullPhone)) {
            unset($values['contact_phone']);
        }

        // Who only sees their own leads cannot hand one to somebody else.
        if ($grant->ownLeadsOnly) {
            unset($values['owner_id']);
        }

        $from = $lead->stage?->name;
        $lead->fill($values);
        $moved = $lead->isDirty('lead_stage_id');
        $lead->save();
        $audit->recordChanges('lead.updated', $lead);

        if ($moved && ($stage = LeadStage::query()->find($lead->lead_stage_id)) !== null) {
            $move->record($lead, $from, $stage, $this->user($request));
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead guardado.']);

        return back();
    }

    /**
     * A lead created by hand: a WhatsApp number the team wants to follow or
     * include in broadcasts. If the contact already exists (even deleted),
     * that lead is the one opened.
     */
    public function store(LeadStoreRequest $request, EnsureLeadStages $stages, AuditLogger $audit): RedirectResponse
    {
        $grant = $this->access->grant($this->user($request), $request->integer('agent_id'));
        abort_unless($grant !== null && $grant->allows(AgentAbility::ManageLeads), 403);

        $values = $request->validated();
        $lead = Lead::withTrashed()->where('agent_id', $grant->agent->id)->where('telefono', $values['telefono'])->first();

        if ($lead !== null && ! $lead->trashed()) {
            Inertia::flash('toast', ['type' => 'warning', 'message' => 'Ese número ya era un lead: te lo abrimos.']);

            return to_route('leads.show', $lead);
        }

        $lead ??= (new Lead)->forceFill([
            'agent_id' => $grant->agent->id,
            'telefono' => $values['telefono'],
            'source' => 'manual',
            'lead_stage_id' => $stages->handle(collect([$grant->agent]))[$grant->agent->id] ?? null,
        ]);
        $lead->forceFill(['deleted_at' => null])->fill(array_filter([
            'name' => $values['name'] ?? null,
            'email' => $values['email'] ?? null,
            'company' => $values['company'] ?? null,
        ]))->save();
        $lead->tags()->syncWithPivotValues(LeadTag::idsFor($values['tags'] ?? []), ['tenant_id' => $lead->tenant_id], false);

        $audit->record('lead.created', $lead);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead creado.']);

        return to_route('leads.show', $lead);
    }

    /**
     * Leads from a CSV file, optionally with tags for all of them. The
     * summary (and the rows that could not be imported) goes back as flash.
     */
    public function import(Request $request, ImportLeads $import, AuditLogger $audit): RedirectResponse
    {
        $values = $request->validate([
            'agent_id' => ['required', 'integer'],
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
            'tags' => ['array', 'max:30'],
            'tags.*' => ['string', 'max:40'],
        ], [
            'file.max' => 'El archivo no puede pesar más de 2 MB.',
            'file.extensions' => 'El archivo tiene que ser un CSV (en Excel: Guardar como → CSV).',
        ], ['file' => 'archivo', 'agent_id' => 'agente']);

        $grant = $this->access->grant($this->user($request), (int) $values['agent_id']);
        abort_unless($grant !== null && $grant->allows(AgentAbility::ManageLeads), 403);

        try {
            $result = $import->handle($grant->agent, (string) $request->file('file')?->get(), array_values($values['tags'] ?? []));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $audit->record('leads.imported', $grant->agent, new: array_diff_key($result, ['details' => true]));
        Inertia::flash('leadImport', $result);

        return back();
    }

    /**
     * Deleting hides the lead (its conversations stay in n8n); it comes back
     * if the contact writes again.
     */
    public function destroy(Request $request, Lead $lead, AuditLogger $audit): RedirectResponse
    {
        $grant = $this->leadGrant($request, $lead);
        abort_unless($grant->allows(AgentAbility::ManageLeads), 403);

        $lead->delete();
        $audit->record('lead.deleted', $lead);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Lead borrado.']);

        return to_route('leads.index');
    }

    public function tags(Request $request, Lead $lead, AuditLogger $audit): RedirectResponse
    {
        $grant = $this->leadGrant($request, $lead);
        abort_unless($grant->allows(AgentAbility::ManageLeads), 403);

        /** @var array{tags?: list<string>} $values */
        $values = $request->validate(['tags' => ['present', 'array', 'max:30'], 'tags.*' => ['string', 'max:40']]);
        $lead->tags()->syncWithPivotValues(LeadTag::idsFor($values['tags'] ?? []), ['tenant_id' => $lead->tenant_id]);

        $audit->record('lead.tagged', $lead, new: ['tags' => $lead->tags()->pluck('name')->all()]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Etiquetas guardadas.']);

        return back();
    }

    /**
     * Tags, untags or deletes many leads at once: the ones ticked, or every
     * lead of the current filters (which is how the results of a broadcast
     * become a group). Only leads of agents the user may edit are touched.
     */
    public function bulk(LeadBulkRequest $request, AgentData $data, AuditLogger $audit, MoveLead $move): RedirectResponse
    {
        $user = $this->user($request);
        $input = (array) $request->validated('filters', []);
        $grants = $this->access->grantsWith($user, AgentAbility::ViewConversations)
            ->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ManageLeads));
        if ((int) ($input['agent'] ?? 0) > 0) {
            $grants = $grants->only([(int) $input['agent']]);
        }
        abort_if($grants->isEmpty(), 403);

        $filters = $this->filters($input);
        $query = $this->filtered($filters, $grants, $this->pauses($data, $grants), $data, $user, $this->timezone($request));
        if ($filters['stage'] !== null) {
            $query->where('lead_stage_id', $filters['stage']);
        }
        if (! $request->boolean('all')) {
            $query->whereKey($request->validated('ids', []));
        }

        $action = $request->validated('action');
        // A funnel belongs to one agent: the stage has to be of an agent this user manages.
        $stage = $action === 'move_stage' ? LeadStage::query()->whereIn('agent_id', $grants->keys()->all())->whereKey($request->integer('stage'))->first() : null;
        if ($action === 'move_stage' && $stage === null) {
            throw ValidationException::withMessages(['stage' => 'Elegí una etapa del embudo.']);
        }

        $ids = array_values(array_map(intval(...), $query->pluck('leads.id')->all()));
        $tenantId = app(TenantContext::class)->idOrFail();

        $message = DB::connection((new Lead)->getConnectionName())->transaction(function () use ($action, $ids, $request, $tenantId, $stage, $move, $user): string {
            if ($stage !== null) {
                $moved = $move->many($ids, $stage, $user);
                $rest = count($ids) - $moved;

                return "{$moved} leads pasaron a {$stage->name}.".($rest > 0 ? " Los otros {$rest} ya estaban ahí o son de otro agente." : '');
            }

            if ($action === 'delete') {
                foreach (array_chunk($ids, 1000) as $chunk) {
                    Lead::query()->whereKey($chunk)->delete();
                }

                return count($ids).' leads borrados.';
            }

            $tagId = LeadTag::idsFor([(string) $request->validated('tag')])[0];
            $pivot = DB::connection((new Lead)->getConnectionName())->table('lead_lead_tag');

            foreach (array_chunk($ids, 1000) as $chunk) {
                $action === 'add_tag'
                    ? $pivot->clone()->insertOrIgnore(array_map(fn (int $id) => ['tenant_id' => $tenantId, 'lead_id' => $id, 'lead_tag_id' => $tagId], $chunk))
                    : $pivot->clone()->where('lead_tag_id', $tagId)->whereIn('lead_id', $chunk)->delete();
            }

            return $action === 'add_tag' ? count($ids).' leads etiquetados.' : 'Etiqueta quitada de '.count($ids).' leads.';
        });

        $audit->record('leads.bulk_'.$action, new: ['count' => count($ids), 'tag' => $request->validated('tag'), 'stage' => $stage?->name, 'filters' => array_filter($input)]);
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    public function destroyTag(Request $request, LeadTag $tag, AuditLogger $audit): RedirectResponse
    {
        abort_unless($this->access->grantsWith($this->user($request), AgentAbility::ManageLeads)->isNotEmpty(), 403);

        $tag->delete();
        $audit->record('lead_tag.deleted', new: ['name' => $tag->name]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Etiqueta borrada. Los leads no se tocaron.']);

        return back();
    }

    public function export(Request $request, SyncLeads $sync, AuditLogger $audit): StreamedResponse
    {
        $grants = $this->grants($request, AgentAbility::Export)
            ->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ViewConversations));
        abort_if($grants->isEmpty(), 403);

        $sync->handle($grants->map(fn (AgentGrant $g) => $g->agent)->values());

        foreach ($grants as $grant) {
            $audit->record('leads.exported', $grant->agent);
        }

        $timezone = $this->timezone($request);
        $leads = $this->ownLeads(Lead::query()->whereIn('agent_id', $grants->keys()->all()), $grants, $this->user($request))
            ->with(['stage', 'owner:id,name'])->orderByDesc('last_message_at')->lazyById(500);

        return $this->csv('leads', [
            'Agente', 'Nombre', 'Teléfono / canal', 'Email', 'Teléfono de contacto', 'Empresa', 'Servicio de interés',
            'Etapa', 'Responsable', 'Próximo seguimiento', 'Primer mensaje', 'Último mensaje', 'Mensajes', 'Derivado', 'Notas',
        ], function () use ($leads, $grants, $timezone): iterable {
            foreach ($leads as $lead) {
                $grant = $grants->get($lead->agent_id);
                $full = $grant?->allows(AgentAbility::ViewFullPhone) ?? false;

                yield [
                    $grant?->agent->name,
                    $lead->displayName(),
                    $this->phone($lead->telefono, $grant),
                    $lead->email,
                    $full ? $lead->contact_phone : null,
                    $lead->company,
                    $lead->interest,
                    $lead->stage?->name,
                    $lead->owner?->name,
                    $lead->next_follow_up_on?->toDateString(),
                    $lead->first_message_at?->setTimezone($timezone)->format('Y-m-d H:i'),
                    $lead->last_message_at?->setTimezone($timezone)->format('Y-m-d H:i'),
                    $lead->message_count,
                    $lead->handed_over ? 'Sí' : 'No',
                    $lead->notes,
                ];
            }
        });
    }

    /**
     * Every message of the last N days (what the Conversations tab exported).
     */
    public function exportConversations(Request $request, AgentData $data, AuditLogger $audit): StreamedResponse
    {
        $grants = $this->grants($request, AgentAbility::Export)
            ->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ViewConversations));
        abort_if($grants->isEmpty(), 403);

        $byNumber = $this->byPhoneNumberId($grants);
        $days = in_array($request->integer('days'), [7, 30, 90, 365], true) ? $request->integer('days') : 30;
        $to = CarbonImmutable::now();
        $from = $to->subDays($days);

        foreach ($grants as $grant) {
            $audit->record('conversations.exported', $grant->agent, new: ['days' => $days]);
        }

        $timezone = $this->timezone($request);
        $own = $this->ownContacts($grants, $this->user($request));

        return $this->csv('conversaciones', ['Fecha', 'Agente', 'Contacto', 'Teléfono', 'Autor', 'Mensaje'], function () use ($data, $byNumber, $from, $to, $timezone, $own): iterable {
            foreach ($data->exportMessages(array_keys($byNumber), $from, $to) as $row) {
                if ($own !== null && in_array($row->pid, $own['numbers'], true) && ! isset($own['contacts']["{$row->pid}:{$row->telefono}"])) {
                    continue;
                }

                $grant = $byNumber[$row->pid] ?? null;
                $text = $row->tipo === 'ai' ? AgentData::splitHandover((string) $row->texto)[0] : (string) $row->texto;

                yield [
                    CarbonImmutable::parse($row->creado)->setTimezone($timezone)->format('Y-m-d H:i'),
                    $grant?->agent->name,
                    $row->nombre,
                    $this->phone($row->telefono, $grant),
                    $row->tipo === 'ai' ? 'Agente' : 'Cliente',
                    $text,
                ];
            }
        });
    }

    /**
     * Old conversation links (actions page, bookmarks): open the contact's lead.
     */
    public function fromConversation(Request $request, int $conversation, AgentData $data, SyncLeads $sync): RedirectResponse
    {
        $byNumber = $this->byPhoneNumberId($this->access->grantsWith($this->user($request), AgentAbility::ViewConversations));
        $found = $data->conversation($conversation, array_keys($byNumber));
        abort_if($found === null, 404);

        $agent = $byNumber[$found['pid']]->agent;
        $sync->handle(collect([$agent]));
        $lead = Lead::query()->where('agent_id', $agent->id)->where('telefono', $found['telefono'])->firstOrFail();

        return to_route('leads.show', $lead);
    }

    /**
     * The filters of the list, from the query string or from a bulk action.
     *
     * @param  array<array-key, mixed>  $input
     * @return array{q: string, status: string|null, owner: string|null, stage: int|null, tags: list<int>, broadcast: int|null, result: string|null, engagement: string|null}
     */
    private function filters(array $input): array
    {
        $string = fn (string $key): string => is_scalar($input[$key] ?? null) ? trim((string) $input[$key]) : '';
        $int = fn (string $key): ?int => ctype_digit($string($key)) && (int) $string($key) > 0 ? (int) $string($key) : null;

        // ?tags=3,8 (leads with every one of them); ?tag=3 still works.
        $tags = array_values(array_unique(array_filter(array_map(
            'intval',
            [...(is_array($input['tags'] ?? null) ? $input['tags'] : explode(',', $string('tags'))), $string('tag')],
        ), fn (int $id) => $id > 0)));

        return [
            'q' => mb_substr($string('q'), 0, 100),
            'status' => in_array($string('status'), self::STATUSES, true) ? $string('status') : null,
            'owner' => $string('owner') === '' ? null : $string('owner'),
            'stage' => $int('stage'),
            'tags' => $tags,
            'broadcast' => $int('broadcast'),
            'result' => isset(BroadcastRecipient::RESULTS[$string('result')]) ? $string('result') : null,
            'engagement' => isset(LeadEngagement::KINDS[$string('engagement')]) ? $string('engagement') : null,
        ];
    }

    /**
     * Leads of the given agents with every filter but the stage (the funnel
     * tabs count across stages).
     *
     * @param  array{q: string, status: string|null, owner: string|null, stage: int|null, tags: list<int>, broadcast: int|null, result: string|null, engagement: string|null}  $filters
     * @param  Collection<int, AgentGrant>  $grants
     * @param  array<string, string>  $pauses
     * @return Builder<Lead>
     */
    private function filtered(array $filters, Collection $grants, array $pauses, AgentData $data, User $user, string $timezone): Builder
    {
        $query = $this->ownLeads(Lead::query()->whereIn('agent_id', $grants->keys()->all()), $grants, $user);
        $this->applySearch($query, $filters['q'], $grants, $data);
        $this->applyStatus($query, $filters['status'], $pauses, $timezone);

        $owner = $filters['owner'];
        match (true) {
            $owner === 'me' => $query->where('owner_id', $user->id),
            $owner === 'none' => $query->whereNull('owner_id'),
            is_numeric($owner) => $query->where('owner_id', (int) $owner),
            default => null,
        };

        foreach (array_slice($filters['tags'], 0, 10) as $tag) {
            $query->whereHas('tags', fn (Builder $t) => $t->whereKey($tag));
        }

        if ($filters['broadcast'] !== null) {
            $recipients = BroadcastRecipient::query()->select('lead_id')->where('broadcast_id', $filters['broadcast'])->whereNotNull('lead_id');
            if ($filters['result'] !== null) {
                BroadcastRecipient::applyResult($recipients, $filters['result']);
            }
            $query->whereIn('leads.id', $recipients);
        }

        if ($filters['engagement'] !== null) {
            $query->whereIn('leads.id', LeadEngagement::leadIds($filters['engagement']));
        }

        return $query;
    }

    /**
     * @return list<array{id: int, name: string, count: int}>
     */
    private function tagOptions(): array
    {
        return array_values(LeadTag::query()->withCount('leads')->orderBy('name')->get()
            ->map(fn (LeadTag $t) => ['id' => $t->id, 'name' => $t->name, 'count' => (int) $t->leads_count])->all());
    }

    private function crmEnabled(Request $request): bool
    {
        $tenant = $request->attributes->get('tenant');

        return $tenant instanceof Tenant && app(ModuleStore::class)->isEnabled($tenant, ApplyAgentEvents::MODULE);
    }

    private function leadGrant(Request $request, Lead $lead): AgentGrant
    {
        $grant = $this->access->grant($this->user($request), $lead->agent_id);
        abort_unless($grant !== null && $grant->allows(AgentAbility::ViewConversations), 404);
        abort_if($grant->ownLeadsOnly && $lead->owner_id !== $this->user($request)->id, 404);

        return $grant;
    }

    /**
     * Name, card fields, the contact's phone where it may be seen, and the
     * text of the conversations.
     *
     * @param  Builder<Lead>  $query
     * @param  Collection<int, AgentGrant>  $grants
     */
    private function applySearch(Builder $query, string $search, Collection $grants, AgentData $data): void
    {
        if ($search === '') {
            return;
        }

        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';
        $digits = preg_replace('/\D/', '', $search) ?? '';
        $fullAgents = $grants->filter(fn (AgentGrant $g) => $g->allows(AgentAbility::ViewFullPhone))->keys()->all();

        $byNumber = $this->byPhoneNumberId($grants);
        $mentioning = array_map(
            fn (array $c) => $byNumber[$c['pid']]->agent->id.':'.$c['telefono'],
            $data->contactsMentioning(array_keys($byNumber), $search),
        );

        $query->where(function (Builder $w) use ($like, $digits, $fullAgents, $mentioning): void {
            foreach (['name', 'profile_name', 'email', 'company', 'interest', 'notes'] as $column) {
                $w->orWhere($column, 'ilike', $like);
            }

            if (strlen($digits) >= 3 && $fullAgents !== []) {
                $w->orWhere(fn (Builder $p) => $p->whereIn('agent_id', $fullAgents)
                    ->where(fn (Builder $x) => $x->where('telefono', 'like', '%'.$digits.'%')
                        ->orWhereRaw("regexp_replace(coalesce(contact_phone, ''), '\\D', '', 'g') LIKE ?", ['%'.$digits.'%'])));
            }

            if ($mentioning !== []) {
                $w->orWhereRaw("(agent_id::text || ':' || telefono) = ANY(CAST(? AS text[]))", [$this->pgArray($mentioning)]);
            }
        });
    }

    /**
     * @param  Builder<Lead>  $query
     * @param  array<string, string>  $pauses
     */
    private function applyStatus(Builder $query, ?string $status, array $pauses, string $timezone): void
    {
        match ($status) {
            'handed_over' => $query->where('handed_over', true),
            'paused' => $query->whereRaw("(agent_id::text || ':' || telefono) = ANY(CAST(? AS text[]))", [$this->pgArray(array_keys($pauses))]),
            'follow_up' => $query->whereNotNull('next_follow_up_on')
                ->where('next_follow_up_on', '<=', CarbonImmutable::now($timezone)->toDateString()),
            default => null,
        };
    }

    /**
     * Contacts with the team right now, keyed by "agent ID\0contact".
     *
     * @param  Collection<int, AgentGrant>  $grants
     * @return array<string, string>
     */
    private function pauses(AgentData $data, Collection $grants): array
    {
        $byNumber = $this->byPhoneNumberId($grants);
        $pauses = [];

        foreach ($data->activePauses(array_keys($byNumber)) as $pause) {
            $pauses[$byNumber[$pause['pid']]->agent->id.':'.$pause['telefono']] = $pause['hasta'];
        }

        return $pauses;
    }

    /**
     * Users of the tenant who can be in charge of a lead.
     *
     * @return list<array{value: int, label: string}>
     */
    private function owners(): array
    {
        return array_values(User::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->all());
    }

    /**
     * @param  list<string>  $header
     * @param  callable(): iterable<list<mixed>>  $rows
     */
    private function csv(string $name, array $header, callable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                throw new RuntimeException('No se pudo abrir la salida del CSV.');
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);

            foreach ($rows() as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $name.'-'.CarbonImmutable::now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /**
     * @param  list<string>  $values
     */
    private function pgArray(array $values): string
    {
        return '{'.implode(',', array_map(
            fn (string $v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $v).'"',
            $values,
        )).'}';
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
