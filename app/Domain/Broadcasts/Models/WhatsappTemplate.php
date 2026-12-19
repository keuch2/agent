<?php

namespace App\Domain\Broadcasts\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Support\TemplateComponents;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message template of the agent's WhatsApp Business Account, as Meta has
 * it. Meta is the source of truth: SyncTemplates copies name, status and
 * components from there, including templates created outside the portal.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property string|null $meta_id
 * @property string $name
 * @property string $language
 * @property string $category
 * @property string $status
 * @property list<array<string, mixed>> $components
 * @property string|null $rejected_reason
 * @property int|null $created_by
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['agent_id', 'meta_id', 'name', 'language', 'category', 'status', 'components', 'rejected_reason', 'created_by', 'synced_at'])]
class WhatsappTemplate extends Model
{
    use BelongsToTenant;

    public const string APPROVED = 'APPROVED';

    public const array STATUS_LABELS = [
        'APPROVED' => 'Aprobada',
        'PENDING' => 'En revisión',
        'IN_APPEAL' => 'En apelación',
        'REJECTED' => 'Rechazada',
        'PAUSED' => 'Pausada por Meta',
        'DISABLED' => 'Deshabilitada',
        'PENDING_DELETION' => 'Eliminándose',
        'LIMIT_EXCEEDED' => 'Límite superado',
    ];

    public const array CATEGORY_LABELS = [
        'MARKETING' => 'Marketing',
        'UTILITY' => 'Utilidad',
        'AUTHENTICATION' => 'Autenticación',
    ];

    /** Why Meta rejected a template (its `rejected_reason`). */
    public const array REJECTION_LABELS = [
        'ABUSIVE_CONTENT' => 'Meta lo consideró contenido abusivo.',
        'INVALID_FORMAT' => 'El formato no es válido: revisá variables, saltos de línea y ejemplos.',
        'PROMOTIONAL' => 'Es promocional y se envió en una categoría que no es Marketing.',
        'TAG_CONTENT_MISMATCH' => 'El contenido no coincide con la categoría elegida.',
        'SCAM' => 'Meta lo consideró engañoso.',
    ];

    protected function casts(): array
    {
        return ['components' => 'array', 'synced_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function parts(): TemplateComponents
    {
        return new TemplateComponents($this->components);
    }

    /**
     * @return array<string, mixed>
     */
    public function toView(): array
    {
        $parts = $this->parts();

        return [
            'id' => $this->id,
            'agent_id' => $this->agent_id,
            'name' => $this->name,
            'language' => $this->language,
            'category' => $this->category,
            'category_label' => self::CATEGORY_LABELS[$this->category] ?? $this->category,
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status] ?? $this->status,
            'rejected_reason' => $this->rejected_reason === null ? null : (self::REJECTION_LABELS[$this->rejected_reason] ?? $this->rejected_reason),
            'preview' => $parts->preview(),
            'variables' => $parts->variables(),
            'unsupported' => $parts->unsupported(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
