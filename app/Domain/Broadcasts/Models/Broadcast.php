<?php

namespace App\Domain\Broadcasts\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Support\TemplateComponents;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One mass send of a template to a segment of an agent's leads.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property int|null $whatsapp_template_id
 * @property string $name
 * @property string $phone_number_id
 * @property string $template_name
 * @property string $template_language
 * @property list<array<string, mixed>> $template_components
 * @property array{tags: list<int>, match: string, exclude: list<int>} $segment
 * @property array<string, mixed> $variables
 * @property string $status
 * @property string|null $error
 * @property int $total
 * @property int|null $created_by
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable|null $created_at
 */
#[Fillable(['agent_id', 'whatsapp_template_id', 'name', 'phone_number_id', 'template_name', 'template_language', 'template_components', 'segment', 'variables', 'status', 'error', 'total', 'created_by', 'started_at', 'finished_at'])]
class Broadcast extends Model
{
    use BelongsToTenant;

    public const string QUEUED = 'queued';

    public const string SENDING = 'sending';

    public const string COMPLETED = 'completed';

    public const string CANCELED = 'canceled';

    public const string FAILED = 'failed';

    public const array STATUS_LABELS = [
        self::QUEUED => 'En cola',
        self::SENDING => 'Enviando',
        self::COMPLETED => 'Enviada',
        self::CANCELED => 'Cancelada',
        self::FAILED => 'Detenida por un error',
    ];

    protected function casts(): array
    {
        return [
            'template_components' => 'array',
            'segment' => 'array',
            'variables' => 'array',
            'total' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<BroadcastRecipient, $this>
     */
    public function recipients(): HasMany
    {
        return $this->hasMany(BroadcastRecipient::class);
    }

    public function parts(): TemplateComponents
    {
        return new TemplateComponents($this->template_components);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::QUEUED, self::SENDING], true);
    }
}
