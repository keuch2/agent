<?php

namespace App\Domain\Agents\Models;

use App\Domain\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * What a viewer may see of one agent (table agent_user).
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $agent_id
 * @property int $user_id
 * @property bool $can_view_conversations
 * @property bool $can_manage_leads
 * @property bool $can_manage_broadcasts
 * @property bool $can_view_actions
 * @property bool $can_view_stats
 * @property bool $can_view_full_phone
 * @property bool $can_export
 * @property bool $own_leads_only only the leads the user owns; then no actions, statistics or broadcasts
 */
#[Fillable(['tenant_id', 'agent_id', 'user_id', 'can_view_conversations', 'can_manage_leads', 'can_manage_broadcasts', 'can_view_actions', 'can_view_stats', 'can_view_full_phone', 'can_export', 'own_leads_only'])]
class AgentAssignment extends Pivot
{
    use BelongsToTenant;

    public const array PERMISSIONS = ['can_view_conversations', 'can_manage_leads', 'can_manage_broadcasts', 'can_view_actions', 'can_view_stats', 'can_view_full_phone', 'can_export'];

    protected $table = 'agent_user';

    public $incrementing = true;

    protected function casts(): array
    {
        return array_fill_keys([...self::PERMISSIONS, 'own_leads_only'], 'boolean');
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
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
