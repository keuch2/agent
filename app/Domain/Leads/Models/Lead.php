<?php

namespace App\Domain\Leads\Models;

use App\Domain\Agents\Models\Agent;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contact of an agent, as a CRM card. Created by SyncLeads from the n8n
 * memory (one per agent and contact); the team fills in the rest.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property string $telefono contact key in n8n: phone, fb-<PSID> or ig-<IGSID>
 * @property int|null $lead_stage_id
 * @property int|null $owner_id
 * @property string|null $name
 * @property string|null $email
 * @property string|null $contact_phone
 * @property string|null $company
 * @property string|null $interest
 * @property string|null $notes
 * @property CarbonImmutable|null $next_follow_up_on
 * @property string|null $profile_name
 * @property int|null $conversation_id
 * @property CarbonImmutable|null $first_message_at
 * @property CarbonImmutable|null $last_message_at
 * @property int $message_count
 * @property bool $handed_over
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'contact_phone', 'company', 'interest', 'notes', 'next_follow_up_on', 'lead_stage_id', 'owner_id'])]
class Lead extends Model
{
    use BelongsToTenant;

    /** Fields the team edits, in the order of the card. */
    public const array EDITABLE = ['name', 'email', 'contact_phone', 'company', 'interest', 'notes', 'next_follow_up_on', 'lead_stage_id', 'owner_id'];

    protected function casts(): array
    {
        return [
            'next_follow_up_on' => 'date',
            'first_message_at' => 'datetime',
            'last_message_at' => 'datetime',
            'message_count' => 'integer',
            'handed_over' => 'boolean',
            'conversation_id' => 'integer',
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
     * @return BelongsTo<LeadStage, $this>
     */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(LeadStage::class, 'lead_stage_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function displayName(): ?string
    {
        return $this->name ?: $this->profile_name;
    }
}
