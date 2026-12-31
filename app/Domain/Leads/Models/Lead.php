<?php

namespace App\Domain\Leads\Models;

use App\Domain\Agents\Data\PhoneFormatter;
use App\Domain\Agents\Models\Agent;
use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A contact of an agent, as a CRM card. Created by SyncLeads from the n8n
 * memory (one per agent and contact) or by hand; the team fills in the rest
 * and classifies it with tags. A deleted lead comes back if it writes again.
 * A new lead starts with its WhatsApp number as contact phone.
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
 * @property string $source agent (wrote to the agent) or manual (created by the team)
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'contact_phone', 'company', 'interest', 'notes', 'next_follow_up_on', 'lead_stage_id', 'owner_id'])]
class Lead extends Model
{
    use BelongsToTenant, SoftDeletes;

    /** Fields the team edits, in the order of the card. */
    public const array EDITABLE = ['name', 'email', 'contact_phone', 'company', 'interest', 'notes', 'next_follow_up_on', 'lead_stage_id', 'owner_id'];

    protected static function booted(): void
    {
        static::creating(function (Lead $lead): void {
            if (blank($lead->contact_phone)) {
                $lead->contact_phone = PhoneFormatter::contactPhone($lead->telefono);
            }
        });
    }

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

    /**
     * @return BelongsToMany<LeadTag, $this>
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(LeadTag::class, 'lead_lead_tag')->orderBy('name');
    }

    /**
     * Only WhatsApp contacts can receive a broadcast.
     */
    public function isWhatsApp(): bool
    {
        return ctype_digit($this->telefono);
    }

    public function displayName(): ?string
    {
        return $this->name ?: $this->profile_name;
    }
}
