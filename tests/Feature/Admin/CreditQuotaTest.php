<?php

use App\Domain\Agents\Actions\SyncCreditQuota;
use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\Notification;

function tenantPayload(Tenant $tenant, array $overrides = []): array
{
    return [
        'name' => $tenant->name,
        'timezone' => $tenant->timezone,
        'business_hours' => ['days' => [1, 2, 3, 4, 5], 'start' => '09:00', 'end' => '18:00'],
        'status' => $tenant->status->value,
        ...$overrides,
    ];
}

it('creates a tenant with a monthly credit quota', function () {
    Notification::fake();

    $this->actingAs(superadmin())
        ->post(route('admin.tenants.store'), [
            'name' => 'Comercial Asunción',
            'timezone' => 'America/Asuncion',
            'business_hours' => ['days' => [1, 2, 3, 4, 5], 'start' => '08:00', 'end' => '17:00'],
            'ai_credits_monthly' => '1500',
            'admin_name' => 'Ana Benítez',
            'admin_email' => 'ana@comercial.com.py',
        ])
        ->assertSessionHasNoErrors();

    $tenant = Tenant::on(TenantContext::ADMIN_CONNECTION)->where('name', 'Comercial Asunción')->sole();

    expect(CreditQuota::monthlyLimit($tenant))->toBe(1500);
});

it('validates the credit quota', function (mixed $value) {
    $tenant = Tenant::factory()->create();

    $this->actingAs(superadmin())
        ->put(route('admin.tenants.update', $tenant), tenantPayload($tenant, ['ai_credits_monthly' => $value]))
        ->assertSessionHasErrors('ai_credits_monthly');
})->with([-1, 'mucho', 1.5]);

it('sets, changes and removes the quota, copying it to n8n and auditing it', function () {
    $tenant = Tenant::factory()->create(['timezone' => 'America/Asuncion']);
    agentFor($tenant, '111');
    agentFor($tenant, '222', 'Agente Soporte');
    agentFor(Tenant::factory()->create(), '999', 'Ajeno');
    $admin = superadmin();

    $this->actingAs($admin)
        ->put(route('admin.tenants.update', $tenant), tenantPayload($tenant, ['ai_credits_monthly' => 1000]))
        ->assertSessionHasNoErrors();

    expect(creditQuotaRows())->toBe([
        '111' => ['cupo' => (string) $tenant->id, 'creditos_mes' => 1000, 'zona' => 'America/Asuncion'],
        '222' => ['cupo' => (string) $tenant->id, 'creditos_mes' => 1000, 'zona' => 'America/Asuncion'],
    ]);

    $log = AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'tenant.updated')->sole();
    expect(json_decode($log->new_values['settings'], true)[CreditQuota::SETTING])->toBe(1000);

    $this->put(route('admin.tenants.update', $tenant), tenantPayload($tenant->fresh(), ['ai_credits_monthly' => 2000, 'timezone' => 'America/Montevideo']));

    expect(creditQuotaRows()['111'])->toBe(['cupo' => (string) $tenant->id, 'creditos_mes' => 2000, 'zona' => 'America/Montevideo']);

    $this->put(route('admin.tenants.update', $tenant), tenantPayload($tenant->fresh(), ['ai_credits_monthly' => '']));

    expect(creditQuotaRows())->toBe([])
        ->and(CreditQuota::monthlyLimit($tenant->fresh()))->toBeNull();
});

it('does not touch the settings when the quota does not change', function () {
    $tenant = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 500]]);

    $this->actingAs(superadmin())
        ->put(route('admin.tenants.update', $tenant), tenantPayload($tenant, [
            'ai_credits_monthly' => 500,
            'business_hours' => ['days' => [1, 2, 3, 4, 5], 'start' => '09:00', 'end' => '18:00'],
        ]))
        ->assertSessionHasNoErrors();

    $log = AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'tenant.updated')->first();
    expect($log?->new_values ?? [])->not->toHaveKey('settings');
});

it('follows the phone numbers when agents gain, lose or move numbers', function () {
    $a = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 100]]);
    $b = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 300]]);
    $agent = agentFor($a, '111');
    app(SyncCreditQuota::class)->handle($a);
    app(SyncCreditQuota::class)->handle($b);
    expect(array_keys(creditQuotaRows()))->toEqual(['111']);

    $this->actingAs(superadmin())
        ->put(route('admin.agents.update', $agent), [
            'tenant_id' => $a->id,
            'name' => $agent->name,
            'workflow_id' => $agent->workflow_id,
            'status' => 'active',
            'phone_numbers' => [['phone_number_id' => '111'], ['phone_number_id' => '112']],
        ])
        ->assertSessionHasNoErrors();

    expect(array_keys(creditQuotaRows()))->toEqual(['111', '112']);

    // Move the agent (and its numbers) to tenant B and drop number 111.
    $this->put(route('admin.agents.update', $agent), [
        'tenant_id' => $b->id,
        'name' => $agent->name,
        'workflow_id' => $agent->workflow_id,
        'status' => 'active',
        'phone_numbers' => [['phone_number_id' => '112']],
    ])->assertSessionHasNoErrors();

    expect(creditQuotaRows())->toBe([
        '112' => ['cupo' => (string) $b->id, 'creditos_mes' => 300, 'zona' => $b->timezone],
    ]);
});

it('registers a new agent under the tenant quota', function () {
    $tenant = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 50]]);

    $this->actingAs(superadmin())
        ->post(route('admin.agents.store'), [
            'tenant_id' => $tenant->id,
            'name' => 'Agente Nuevo',
            'workflow_id' => 'AgenteNuevo01',
            'status' => 'active',
            'phone_numbers' => [['phone_number_id' => '777']],
        ])
        ->assertSessionHasNoErrors();

    expect(creditQuotaRows()['777']['creditos_mes'])->toBe(50);
});

it('syncs every tenant from the console', function () {
    $limited = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 10]]);
    agentFor($limited, '111');
    agentFor(Tenant::factory()->create(), '222');

    $this->artisan('agents:sync-credit-quotas')->assertSuccessful();

    expect(array_keys(creditQuotaRows()))->toEqual(['111']);
});

it('shows each tenant consumption this month in the tenant list', function () {
    $this->travelTo('2026-11-20T12:00:00Z');
    $tenant = Tenant::factory()->create(['settings' => [CreditQuota::SETTING => 100]]);
    agentFor($tenant, '111');
    n8nUsage('111', 12.34, '2026-11-10T12:00:00Z');
    n8nUsage('111', 99, '2026-10-10T12:00:00Z');

    $this->actingAs(superadmin())
        ->get(route('admin.tenants.index'))
        ->assertInertia(fn ($page) => $page->where('tenants.data.0.credits', ['limit' => 100, 'used' => 12.3]));
});
