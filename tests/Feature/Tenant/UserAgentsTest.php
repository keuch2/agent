<?php

use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->admin = tenantUser($this->tenant);
    $this->viewer = tenantUser($this->tenant, TenantRole::Viewer);
    $this->agent = agentFor($this->tenant, '111');
});

function abilities(array $overrides = []): array
{
    return ['can_view_conversations' => true, 'can_manage_leads' => false, 'can_manage_broadcasts' => false, 'can_view_actions' => true, 'can_view_stats' => true, 'can_view_full_phone' => false, 'can_export' => false, ...$overrides];
}

it('lets a tenant admin choose the agents a viewer can see', function () {
    $this->actingAs($this->admin)
        ->put(route('users.agents', $this->viewer), ['agents' => [['agent_id' => $this->agent->id, ...abilities()]]])
        ->assertSessionHasNoErrors();

    $assignment = AgentAssignment::on(TenantContext::ADMIN_CONNECTION)->where('user_id', $this->viewer->id)->sole();

    expect($assignment->agent_id)->toBe($this->agent->id)
        ->and($assignment->tenant_id)->toBe($this->tenant->id)
        ->and($assignment->can_view_full_phone)->toBeFalse();

    $this->actingAs($this->admin)
        ->put(route('users.agents', $this->viewer), ['agents' => []])
        ->assertSessionHasNoErrors();

    expect(AgentAssignment::on(TenantContext::ADMIN_CONNECTION)->where('user_id', $this->viewer->id)->count())->toBe(0);
});

it('does not accept agents of another tenant', function () {
    $foreign = agentFor(Tenant::factory()->create(), '999');

    $this->actingAs($this->admin)
        ->put(route('users.agents', $this->viewer), ['agents' => [['agent_id' => $foreign->id, ...abilities()]]])
        ->assertSessionHasErrors('agents.0.agent_id');
});

it('forbids viewers from changing access', function () {
    $this->actingAs($this->viewer)
        ->put(route('users.agents', $this->viewer), ['agents' => [['agent_id' => $this->agent->id, ...abilities()]]])
        ->assertForbidden();
});
