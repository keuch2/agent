<?php

namespace App\Domain\Leads\Actions;

use App\Domain\Agents\Data\AgentData;
use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Enums\LeadStageKind;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Domain\Modules\ModuleStore;
use App\Domain\Modules\Routing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * CRM module: moves leads through the funnel by what the n8n agent did
 * (qualified the contact, took an order, handed the conversation over) and
 * makes the assigned seller the lead's owner. Reads n8n's events after the
 * agent's cursor, so each event is applied once.
 */
final class ApplyAgentEvents
{
    public const string MODULE = 'crm';

    /** n8n event => trigger of the stage it moves the lead to. */
    public const array TRIGGERS = ['calificado' => 'calificado', 'pedido_tomado' => 'pedido_tomado', 'aviso_email' => 'derivado'];

    public const array TRIGGER_LABELS = [
        'calificado' => 'Cuando el agente lo califica',
        'pedido_tomado' => 'Cuando el agente le toma un pedido',
        'derivado' => 'Cuando el agente lo deriva',
    ];

    private const int BATCH = 2000;

    public function __construct(
        private readonly AgentData $data,
        private readonly ModuleStore $modules,
        private readonly MoveLead $move,
    ) {}

    /**
     * @param  Collection<int, Agent>  $agents
     */
    public function handle(Collection $agents): void
    {
        foreach ($agents as $agent) {
            try {
                if ($agent->phoneNumberIds() !== [] && $this->modules->isEnabled($agent->tenant, self::MODULE)) {
                    $this->apply($agent);
                }
            } catch (Throwable $e) {
                Log::warning('No se pudieron aplicar los eventos del agente a sus leads', ['agent' => $agent->id, 'error' => $e->getMessage()]);
            }
        }
    }

    private function apply(Agent $agent): void
    {
        $events = $this->data->eventsAfter($agent->phoneNumberIds(), (int) $agent->crm_event_cursor, [...array_keys(self::TRIGGERS), 'asignado'], self::BATCH);
        if ($events === []) {
            return;
        }

        $stages = LeadStage::query()->where('agent_id', $agent->id)->orderBy('position')->get();
        $byTrigger = $stages->whereNotNull('trigger')->keyBy('trigger');
        $leads = Lead::query()->where('agent_id', $agent->id)->whereIn('telefono', array_unique(array_column($events, 'telefono')))->get()->keyBy('telefono');
        $lastChange = LeadStageChange::query()->whereIn('lead_id', $leads->pluck('id'))->selectRaw('lead_id, max(created_at) AS at')->groupBy('lead_id')->pluck('at', 'lead_id');
        $users = $this->sellerUsers($agent, $events);

        foreach ($events as $event) {
            $lead = $leads->get($event['telefono']);
            if ($lead === null) {
                continue;
            }

            if ($event['tipo'] === 'asignado') {
                $userId = $users[(int) ($event['datos']['vendedor'] ?? 0)] ?? null;
                if ($userId !== null && $lead->owner_id !== $userId) {
                    $lead->owner_id = $userId;
                    $lead->save();
                }

                continue;
            }

            $to = $byTrigger->get(self::TRIGGERS[$event['tipo']]);
            $from = $stages->firstWhere('id', $lead->lead_stage_id);
            $at = CarbonImmutable::parse($event['creado']);
            $changedAfter = isset($lastChange[$lead->id]) && CarbonImmutable::parse($lastChange[$lead->id])->greaterThan($at);

            // Forward only; a closed lead reopens when the agent takes a new order or hands it over.
            $forward = $from === null || ($from->kind === LeadStageKind::Open
                ? $to !== null && $to->position > $from->position
                : $event['tipo'] !== 'calificado');

            if ($to !== null && $forward && ! $changedAfter && $from?->id !== $to->id) {
                $lead->lead_stage_id = $to->id;
                $lead->save();
                $this->move->record($lead, $from?->name, $to, null, null, $at);
                $lastChange[$lead->id] = $at->toIso8601String();
            }
        }

        $agent->forceFill(['crm_event_cursor' => max(array_column($events, 'id'))])->save();
    }

    /**
     * Portal user of each seller named in the events.
     *
     * @param  list<array<string, mixed>>  $events
     * @return array<int, int> seller id => user id
     */
    private function sellerUsers(Agent $agent, array $events): array
    {
        if (! in_array('asignado', array_column($events, 'tipo'), true)) {
            return [];
        }

        $users = [];
        foreach (app(Routing::class)->sellers($agent->tenant) as $seller) {
            if ($seller['usuario_id'] !== null) {
                $users[$seller['id']] = $seller['usuario_id'];
            }
        }

        return $users;
    }
}
