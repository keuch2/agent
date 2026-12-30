<?php

namespace App\Domain\Agents;

use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Tenancy\Enums\TenantPermission;
use App\Domain\Tenancy\Support\SupportMode;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Which agents of the active tenant a user can see, and what of each.
 *
 * The n8n database has no tenants nor Row Level Security, so this is the only
 * barrier between tenants when reading conversations and events: every read
 * of the `agentes` connection must be limited to the phone number IDs of the
 * grants returned here.
 *
 *  - Tenant admins (and superadmins in support mode): every agent of the
 *    tenant with every ability.
 *  - Viewers: only agents assigned in agent_user, with those abilities.
 *
 * Agents are read on the runtime connection, so the tenant scope and RLS
 * already limit them to the active tenant.
 */
final class AgentAccess
{
    /** @var array<int, Collection<int, AgentGrant>> */
    private array $cache = [];

    public function __construct(
        private readonly Request $request,
        private readonly SupportMode $support,
    ) {}

    /**
     * @return Collection<int, AgentGrant> keyed by agent ID, ordered by name
     */
    public function grants(User $user): Collection
    {
        return $this->cache[$user->id] ??= $this->resolve($user);
    }

    /**
     * @return Collection<int, AgentGrant>
     */
    public function grantsWith(User $user, AgentAbility $ability): Collection
    {
        return $this->grants($user)->filter(fn (AgentGrant $grant) => $grant->allows($ability));
    }

    public function grant(User $user, int $agentId): ?AgentGrant
    {
        return $this->grants($user)->get($agentId);
    }

    /**
     * Phone number ID => grant, for the agents the user can see with that ability.
     *
     * @return array<string, AgentGrant>
     */
    public function byPhoneNumberId(User $user, AgentAbility $ability): array
    {
        $map = [];

        foreach ($this->grantsWith($user, $ability) as $grant) {
            foreach ($grant->phoneNumberIds() as $id) {
                $map[$id] = $grant;
            }
        }

        return $map;
    }

    /**
     * Tenant admins (and superadmins in support mode) edit the funnels of the
     * tenant's agents.
     */
    public function canManageFunnels(User $user): bool
    {
        return $this->hasFullAccess($user);
    }

    /**
     * @return Collection<int, AgentGrant>
     */
    private function resolve(User $user): Collection
    {
        $query = Agent::query()->with('phoneNumbers')->orderBy('name');

        if ($this->hasFullAccess($user)) {
            return $query->get()
                ->mapWithKeys(fn (Agent $agent) => [$agent->id => new AgentGrant($agent, AgentAbility::cases())]);
        }

        if ($user->tenant_id === null) {
            return collect();
        }

        $assignments = AgentAssignment::query()
            ->where('user_id', $user->id)
            ->get()
            ->keyBy('agent_id');

        return $query->whereIn('id', $assignments->keys())->get()
            ->mapWithKeys(function (Agent $agent) use ($assignments): array {
                $assignment = $assignments[$agent->id];
                $ownOnly = (bool) $assignment->own_leads_only;
                // Actions, statistics and broadcasts cover every contact of the agent.
                $hidden = $ownOnly ? [AgentAbility::ViewActions, AgentAbility::ViewStats, AgentAbility::ManageBroadcasts] : [];
                $abilities = array_values(array_filter(
                    AgentAbility::cases(),
                    fn (AgentAbility $ability) => (bool) $assignment->getAttribute($ability->value) && ! in_array($ability, $hidden, true),
                ));

                return [$agent->id => new AgentGrant($agent, $abilities, $ownOnly)];
            });
    }

    private function hasFullAccess(User $user): bool
    {
        if ($user->is_superadmin) {
            return $this->support->isApplied($this->request);
        }

        return $user->can(TenantPermission::ManageUsers->value);
    }
}
