<?php

namespace App\Domain\Leads\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Enums\LeadStageKind;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stage of an agent's sales funnel. The one with the lowest position is
 * where new leads enter.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property string $name
 * @property int $position
 * @property LeadStageKind $kind
 * @property string|null $trigger what the agent does that moves a lead here (CRM module)
 */
#[Fillable(['tenant_id', 'agent_id', 'name', 'position', 'kind', 'trigger'])]
class LeadStage extends Model
{
    use BelongsToTenant;

    /** Funnel every agent starts with. */
    public const array DEFAULTS = [
        ['Nuevo', LeadStageKind::Open],
        ['Contactado', LeadStageKind::Open],
        ['Calificado', LeadStageKind::Open],
        ['Propuesta enviada', LeadStageKind::Open],
        ['Ganado', LeadStageKind::Won],
        ['Perdido', LeadStageKind::Lost],
    ];

    /** Funnel of an agent whose tenant has the CRM module: name, kind, trigger. */
    public const array CRM_DEFAULTS = [
        ['Nuevo', LeadStageKind::Open, null],
        ['Calificado', LeadStageKind::Open, 'calificado'],
        ['Pedido tomado', LeadStageKind::Open, 'pedido_tomado'],
        ['Derivado', LeadStageKind::Open, 'derivado'],
        ['Vendido', LeadStageKind::Won, null],
        ['No concretado', LeadStageKind::Lost, null],
    ];

    protected function casts(): array
    {
        return ['kind' => LeadStageKind::class, 'position' => 'integer'];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return array{id: int, name: string, kind: string, trigger: string|null}
     */
    public function toOption(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'kind' => $this->kind->value, 'trigger' => $this->trigger];
    }
}
