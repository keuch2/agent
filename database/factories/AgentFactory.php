<?php

namespace Database\Factories;

use App\Domain\Agents\Enums\AgentStatus;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Agents are created on the platform connection, as in the superadmin panel.
 *
 * @extends Factory<Agent>
 */
class AgentFactory extends Factory
{
    protected $model = Agent::class;

    public function configure(): static
    {
        return $this->connection(TenantContext::ADMIN_CONNECTION);
    }

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'name' => 'Agente '.fake()->unique()->company(),
            'workflow_id' => 'Agente'.fake()->unique()->bothify('????##??'),
            'status' => AgentStatus::Active,
        ];
    }

    /**
     * Registers a Meta phone number ID for the agent.
     */
    public function withNumber(string $phoneNumberId, ?string $displayPhone = null): static
    {
        return $this->afterCreating(function (Agent $agent) use ($phoneNumberId, $displayPhone): void {
            (new AgentPhoneNumber)->setConnection(TenantContext::ADMIN_CONNECTION)->forceFill([
                'tenant_id' => $agent->tenant_id,
                'agent_id' => $agent->id,
                'phone_number_id' => $phoneNumberId,
                'display_phone' => $displayPhone,
            ])->save();
        });
    }
}
