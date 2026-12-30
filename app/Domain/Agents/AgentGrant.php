<?php

namespace App\Domain\Agents;

use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Agents\Models\Agent;

/**
 * One agent a user can access, with what they may see of it.
 */
final readonly class AgentGrant
{
    /**
     * @param  list<AgentAbility>  $abilities
     */
    public function __construct(
        public Agent $agent,
        public array $abilities,
        public bool $ownLeadsOnly = false,
    ) {}

    public function allows(AgentAbility $ability): bool
    {
        return in_array($ability, $this->abilities, true);
    }

    /**
     * @return list<string>
     */
    public function phoneNumberIds(): array
    {
        return $this->agent->phoneNumberIds();
    }
}
