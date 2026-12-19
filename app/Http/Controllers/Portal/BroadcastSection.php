<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\AgentGrant;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Shared by the "Difusiones WhatsApp" pages: every action needs the
 * ManageBroadcasts ability on the agent, because it sends messages from the
 * tenant's WhatsApp number.
 */
trait BroadcastSection
{
    /**
     * @return Collection<int, AgentGrant>
     */
    private function broadcastGrants(Request $request): Collection
    {
        /** @var User $user */
        $user = $request->user();
        $grants = $this->access->grantsWith($user, AgentAbility::ManageBroadcasts);
        abort_if($grants->isEmpty(), 403);

        return $grants;
    }

    private function broadcastAgent(Request $request, int $agentId): Agent
    {
        $grant = $this->broadcastGrants($request)->get($agentId);
        abort_if($grant === null, 404);

        return $grant->agent;
    }

    /**
     * @param  Collection<int, AgentGrant>  $grants
     * @return list<array{id: int, name: string, configured: bool, numbers: list<array{id: string, label: string}>}>
     */
    private function broadcastAgents(Collection $grants): array
    {
        return array_values($grants->map(fn (AgentGrant $g) => [
            'id' => $g->agent->id,
            'name' => $g->agent->name,
            'configured' => $g->agent->canBroadcast(),
            'numbers' => array_values($g->agent->phoneNumbers->sortByDesc('id')
                ->map(fn (AgentPhoneNumber $n) => ['id' => $n->phone_number_id, 'label' => $n->display_phone ?? $n->phone_number_id])->all()),
        ])->all());
    }
}
