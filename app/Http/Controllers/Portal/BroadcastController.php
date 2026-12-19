<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Audit\AuditLogger;
use App\Domain\Broadcasts\Actions\BroadcastAudience;
use App\Domain\Broadcasts\Actions\StartBroadcast;
use App\Domain\Broadcasts\Actions\SyncBroadcastResults;
use App\Domain\Broadcasts\Jobs\SendBroadcast;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Models\WhatsappTemplate;
use App\Domain\Broadcasts\Support\BroadcastVariables;
use App\Domain\Broadcasts\Support\LeadEngagement;
use App\Domain\Broadcasts\Support\SentimentClassifier;
use App\Domain\Leads\Actions\SyncLeads;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadTag;
use App\Http\Requests\Portal\BroadcastRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Broadcasts: send an approved template to a segment of an agent's leads
 * and see what happened with each message.
 */
class BroadcastController extends PortalController
{
    use BroadcastSection;

    private const int PER_PAGE = 50;

    /** Counters of a broadcast, from its recipients. */
    private const string COUNTS = "
        count(*) AS total,
        count(*) FILTER (WHERE status <> 'pending') AS processed,
        count(*) FILTER (WHERE status = 'failed') AS failed,
        count(*) FILTER (WHERE status IN ('sent', 'delivered', 'read')) AS sent,
        count(*) FILTER (WHERE status IN ('delivered', 'read') OR replied_at IS NOT NULL) AS delivered,
        count(*) FILTER (WHERE status = 'read' OR replied_at IS NOT NULL) AS read,
        count(*) FILTER (WHERE status = 'delivered' AND replied_at IS NULL) AS unread,
        count(*) FILTER (WHERE replied_at IS NOT NULL) AS replied,
        count(*) FILTER (WHERE status IN ('sent', 'delivered', 'read') AND replied_at IS NULL) AS no_reply,
        count(*) FILTER (WHERE sentiment = 'positive') AS positive,
        count(*) FILTER (WHERE sentiment = 'neutral') AS neutral,
        count(*) FILTER (WHERE sentiment = 'negative') AS negative";

    public function index(Request $request, SyncBroadcastResults $results): Response
    {
        $grants = $this->broadcastGrants($request);
        $results->handle();

        $broadcasts = Broadcast::query()->whereIn('agent_id', $grants->keys()->all())
            ->with('creator:id,name')->orderByDesc('id')->paginate(20)->withQueryString();
        $counts = $this->counts(array_values($broadcasts->getCollection()->map(fn (Broadcast $b): int => $b->id)->all()));

        $leads = Lead::query()->whereIn('agent_id', $grants->keys()->all());

        return Inertia::render('broadcasts/index', [
            'broadcasts' => $broadcasts->through(fn (Broadcast $b) => $this->row($b, $grants) + ['counts' => $counts[$b->id] ?? $this->emptyCounts()]),
            'engagement' => array_map(fn (string $kind, string $label) => [
                'kind' => $kind,
                'label' => $label,
                'count' => (clone $leads)->whereIn('id', LeadEngagement::leadIds($kind))->count(),
            ], array_keys(LeadEngagement::KINDS), LeadEngagement::KINDS),
            'canViewLeads' => $this->canViewLeads($request),
        ]);
    }

    public function create(Request $request, BroadcastAudience $audience, SyncLeads $sync): Response
    {
        $grants = $this->broadcastGrants($request);
        $agent = ($grants->get($request->integer('agent')) ?? $grants->first(fn (AgentGrant $g) => $g->agent->canBroadcast()))?->agent;

        $count = null;
        if ($agent !== null) {
            $sync->handle(collect([$agent]));
            $count = $audience->query($agent, $this->segment($request->query()))->count();
        }

        return Inertia::render('broadcasts/create', [
            'agents' => $this->broadcastAgents($grants),
            'templates' => WhatsappTemplate::query()->whereIn('agent_id', $grants->keys()->all())
                ->where('status', WhatsappTemplate::APPROVED)->orderBy('name')->get()
                ->map(fn (WhatsappTemplate $t) => $t->toView())->values(),
            'tags' => LeadTag::query()->orderBy('name')->get(['id', 'name']),
            'sources' => BroadcastVariables::SOURCES,
            'audience' => ['agent' => $agent?->id, 'count' => $count],
        ]);
    }

    public function store(BroadcastRequest $request, BroadcastAudience $audience, StartBroadcast $start, AuditLogger $audit): RedirectResponse
    {
        $agent = $this->broadcastAgent($request, $request->integer('agent_id'));
        $values = $request->validated();

        $template = WhatsappTemplate::query()->where('agent_id', $agent->id)->where('status', WhatsappTemplate::APPROVED)->whereKey((int) $values['template_id'])->first();
        if ($template === null) {
            throw ValidationException::withMessages(['template_id' => 'Elegí una plantilla aprobada de este agente.']);
        }

        $parts = $template->parts();
        $needs = $parts->variables();
        $header = array_values($values['header_variables'] ?? []);
        $body = array_values($values['body_variables'] ?? []);

        $errors = array_filter([
            'agent_id' => $agent->canBroadcast() ? null : 'Este agente todavía no tiene configurada su cuenta de WhatsApp Business.',
            'template_id' => $parts->unsupported(),
            'phone_number_id' => in_array($values['phone_number_id'], $agent->phoneNumberIds(), true) ? null : 'Ese número no es de este agente.',
            'body_variables' => count($body) === $needs['body'] && count($header) === $needs['header'] ? null : 'Completá de dónde sale cada variable de la plantilla.',
            'media_url' => $needs['media'] !== null && blank($values['media_url'] ?? null) ? 'La plantilla lleva un archivo en el encabezado: pegá su enlace público (https).' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $segment = $this->segment($values);
        $count = $audience->query($agent, $segment)->count();

        // The user confirmed a number of recipients: do not send to a different one.
        if ($count === 0 || $count !== (int) $values['expected']) {
            throw ValidationException::withMessages(['expected' => $count === 0
                ? 'No hay leads de WhatsApp que cumplan con esa selección.'
                : "La selección cambió: ahora son {$count} leads. Revisá y confirmá de nuevo."]);
        }

        /** @var User $user */
        $user = $request->user();
        $broadcast = $start->handle($user, $agent, $template, $values['phone_number_id'], $values['name'], $segment, [
            'header' => $header,
            'body' => $body,
            'media_url' => $needs['media'] !== null ? $values['media_url'] : null,
        ]);

        $audit->record('broadcast.created', $broadcast, new: ['name' => $broadcast->name, 'template' => $template->name, 'recipients' => $broadcast->total]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Difusión en marcha para {$broadcast->total} leads."]);

        return to_route('broadcasts.show', $broadcast);
    }

    public function show(Request $request, Broadcast $broadcast, SyncBroadcastResults $results, SentimentClassifier $classifier): Response
    {
        $grants = $this->broadcastGrants($request);
        $grant = $grants->get($broadcast->agent_id);
        abort_if($grant === null, 404);

        $results->handle();
        $broadcast->refresh();

        $result = isset(BroadcastRecipient::RESULTS[$request->query('result')]) ? (string) $request->query('result') : null;
        $recipients = BroadcastRecipient::query()->where('broadcast_id', $broadcast->id);
        if ($result !== null) {
            BroadcastRecipient::applyResult($recipients, $result);
        }

        $canViewLeads = $grant->allows(AgentAbility::ViewConversations);
        $segment = $broadcast->segment;
        $tagNames = LeadTag::query()->whereKey([...$segment['tags'], ...$segment['exclude']])->pluck('name', 'id');

        return Inertia::render('broadcasts/show', [
            'broadcast' => $this->row($broadcast, $grants) + [
                'counts' => $this->counts([$broadcast->id])[$broadcast->id] ?? $this->emptyCounts(),
                'error' => $broadcast->error,
                'preview' => $broadcast->parts()->preview(),
                'segment' => [
                    'tags' => array_values(array_filter(array_map(fn (int $id) => $tagNames[$id] ?? null, $segment['tags']))),
                    'match' => $segment['match'],
                    'exclude' => array_values(array_filter(array_map(fn (int $id) => $tagNames[$id] ?? null, $segment['exclude']))),
                ],
            ],
            'recipients' => $recipients->orderBy('id')->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (BroadcastRecipient $r) => [
                    'id' => $r->id,
                    'lead_id' => $canViewLeads ? $r->lead_id : null,
                    'name' => $r->name,
                    'phone' => $this->phone($r->telefono, $grant),
                    'status' => $r->status,
                    'error' => $r->error,
                    'error_code' => $r->error_code,
                    'at' => ($r->read_at ?? $r->delivered_at ?? $r->failed_at ?? $r->sent_at)?->toIso8601String(),
                    'reply' => $canViewLeads ? $r->reply : null,
                    'replied' => $r->replied_at !== null,
                    'sentiment' => $r->sentiment,
                ]),
            'results' => BroadcastRecipient::RESULTS,
            'filters' => ['result' => $result],
            'canViewLeads' => $canViewLeads,
            'canManageLeads' => $canViewLeads && $grant->allows(AgentAbility::ManageLeads),
            'sentimentEnabled' => $classifier->isConfigured(),
            'tags' => LeadTag::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function cancel(Request $request, Broadcast $broadcast, AuditLogger $audit): RedirectResponse
    {
        $this->broadcastAgent($request, $broadcast->agent_id);

        if ($broadcast->isRunning() || $broadcast->status === Broadcast::FAILED) {
            $broadcast->update(['status' => Broadcast::CANCELED, 'finished_at' => now()]);
            $audit->record('broadcast.canceled', $broadcast);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Difusión cancelada: los mensajes pendientes no se envían.']);
        }

        return back();
    }

    /**
     * Continues a broadcast that stopped on an error (token, limit, payment).
     */
    public function resume(Request $request, Broadcast $broadcast, AuditLogger $audit): RedirectResponse
    {
        $this->broadcastAgent($request, $broadcast->agent_id);

        if ($broadcast->status === Broadcast::FAILED) {
            $broadcast->update(['status' => Broadcast::QUEUED, 'error' => null]);
            SendBroadcast::dispatch($broadcast->id);
            $audit->record('broadcast.resumed', $broadcast);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Difusión reanudada.']);
        }

        return back();
    }

    /**
     * @param  array<array-key, mixed>  $input
     * @return array{tags: list<int>, match: string, exclude: list<int>}
     */
    private function segment(array $input): array
    {
        $ids = fn (string $key): array => array_values(array_unique(array_filter(array_map('intval', (array) ($input[$key] ?? [])))));

        return ['tags' => $ids('tags'), 'match' => ($input['match'] ?? 'any') === 'all' ? 'all' : 'any', 'exclude' => $ids('exclude')];
    }

    /**
     * @param  Collection<int, AgentGrant>  $grants
     * @return array<string, mixed>
     */
    private function row(Broadcast $broadcast, Collection $grants): array
    {
        return [
            'id' => $broadcast->id,
            'name' => $broadcast->name,
            'agent_id' => $broadcast->agent_id,
            'agent' => $grants->get($broadcast->agent_id)?->agent->name,
            'template' => $broadcast->template_name,
            'status' => $broadcast->status,
            'status_label' => Broadcast::STATUS_LABELS[$broadcast->status] ?? $broadcast->status,
            'created_by' => $broadcast->creator?->name,
            'created_at' => $broadcast->created_at?->toIso8601String(),
            'finished_at' => $broadcast->finished_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, int>>
     */
    private function counts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return BroadcastRecipient::query()->toBase()->whereIn('broadcast_id', $ids)
            ->selectRaw('broadcast_id, '.self::COUNTS)->groupBy('broadcast_id')->get()
            ->mapWithKeys(fn ($row) => [(int) $row->broadcast_id => array_map('intval', array_diff_key((array) $row, ['broadcast_id' => true]))])
            ->all();
    }

    /**
     * @return array<string, int>
     */
    private function emptyCounts(): array
    {
        return array_fill_keys(['total', 'processed', 'failed', 'sent', 'delivered', 'read', 'unread', 'replied', 'no_reply', 'positive', 'neutral', 'negative'], 0);
    }

    private function canViewLeads(Request $request): bool
    {
        /** @var User $user */
        $user = $request->user();

        return $this->access->grantsWith($user, AgentAbility::ViewConversations)->isNotEmpty();
    }
}
