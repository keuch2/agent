<?php

use App\Domain\Agents\AgentAccess;
use App\Domain\Agents\Enums\AgentAbility;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->ventas = agentFor($this->tenant, '111', 'Ventas');
    $this->soporte = agentFor($this->tenant, '222', 'Soporte');
    $this->ajeno = agentFor(Tenant::factory()->create(), '999', 'Ajeno');
});

function grantsOf($user, Tenant $tenant): array
{
    return asTenant($tenant, fn () => app(AgentAccess::class)->grants($user)
        ->map(fn ($g) => array_map(fn ($a) => $a->value, $g->abilities))->all());
}

it('gives tenant admins every agent of their tenant with every ability', function () {
    $admin = tenantUser($this->tenant, TenantRole::Admin);
    setPermissionsTeamId($this->tenant->id);

    $grants = grantsOf($admin, $this->tenant);

    expect(array_keys($grants))->toEqualCanonicalizing([$this->ventas->id, $this->soporte->id])
        ->and($grants[$this->ventas->id])->toHaveCount(count(AgentAbility::cases()));
});

it('gives viewers only their assigned agents with the assigned abilities', function () {
    $viewer = viewerOf($this->tenant, [$this->ventas], ['can_manage_leads' => false, 'can_view_full_phone' => false, 'can_export' => false]);
    setPermissionsTeamId($this->tenant->id);

    expect(grantsOf($viewer, $this->tenant))->toBe([
        $this->ventas->id => ['can_view_conversations', 'can_view_actions', 'can_view_stats'],
    ]);
});

it('gives a viewer without assignments no agents', function () {
    $viewer = tenantUser($this->tenant, TenantRole::Viewer);
    setPermissionsTeamId($this->tenant->id);

    expect(grantsOf($viewer, $this->tenant))->toBe([]);
});
