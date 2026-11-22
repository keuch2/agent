<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;

it('registers an n8n agent for a tenant with its phone numbers', function () {
    $tenant = Tenant::factory()->create();

    $this->actingAs(superadmin())
        ->post(route('admin.agents.store'), [
            'tenant_id' => $tenant->id,
            'name' => 'Agente Mister Co.',
            'workflow_id' => 'AgenteMisterCo01',
            'status' => 'active',
            'phone_numbers' => [['phone_number_id' => '1406045772596299', 'display_phone' => '+1 555-767-1075'], ['phone_number_id' => '']],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $agent = Agent::on(TenantContext::ADMIN_CONNECTION)->where('workflow_id', 'AgenteMisterCo01')->sole();

    expect($agent->tenant_id)->toBe($tenant->id)
        ->and(AgentPhoneNumber::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $agent->id)->pluck('phone_number_id')->all())->toBe(['1406045772596299']);
});

it('rejects a phone number already used by another agent', function () {
    agentFor(Tenant::factory()->create(), '111');

    $this->actingAs(superadmin())
        ->post(route('admin.agents.store'), [
            'tenant_id' => Tenant::factory()->create()->id,
            'name' => 'Otro',
            'workflow_id' => 'Otro01',
            'status' => 'active',
            'phone_numbers' => [['phone_number_id' => '111']],
        ])
        ->assertSessionHasErrors('phone_numbers.0.phone_number_id');
});

it('revokes the old tenant access when an agent moves to another tenant', function () {
    $old = Tenant::factory()->create();
    $agent = agentFor($old, '111');
    viewerOf($old, [$agent]);
    $new = Tenant::factory()->create();

    $this->actingAs(superadmin())
        ->put(route('admin.agents.update', $agent), [
            'tenant_id' => $new->id,
            'name' => $agent->name,
            'workflow_id' => $agent->workflow_id,
            'status' => 'active',
            'phone_numbers' => [['phone_number_id' => '111']],
        ])
        ->assertSessionHasNoErrors();

    expect(AgentAssignment::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $agent->id)->count())->toBe(0)
        ->and(AgentPhoneNumber::on(TenantContext::ADMIN_CONNECTION)->where('phone_number_id', '111')->value('tenant_id'))->toBe($new->id);
});

it('lists agents with their last activity and the unregistered numbers', function () {
    agentFor(Tenant::factory()->create(), '111');
    n8nMessage('111', '595991000001', 'human', 'Hola');
    n8nMessage('555', '595991000009', 'human', 'Número sin agente');

    $this->actingAs(superadmin())
        ->get(route('admin.agents.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/agents/index')
            ->has('agents', 1)
            ->where('agents.0.silent', false)
            ->where('unknownNumbers.0.phone_number_id', '555'));
});

it('forbids the agents panel to tenant users', function () {
    $this->actingAs(tenantUser())->get(route('admin.agents.index'))->assertForbidden();
});
