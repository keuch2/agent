<?php

namespace App\Domain\Agents\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property string $phone_number_id Meta's Phone Number ID
 * @property string|null $display_phone
 */
#[Fillable(['tenant_id', 'agent_id', 'phone_number_id', 'display_phone'])]
class AgentPhoneNumber extends Model
{
    use BelongsToTenant;

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
