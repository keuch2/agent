<?php

use App\Domain\Agents\Support\CreditQuota;
use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['timezone' => 'America/Asuncion', 'settings' => [CreditQuota::SETTING => 100]]);
    $this->ventas = agentFor($this->tenant, '111');
    $this->soporte = agentFor($this->tenant, '222', 'Agente Soporte');
    agentFor(Tenant::factory()->create(), '999', 'Ajeno');

    // Asunción is UTC-3: November starts at 2026-11-01T03:00:00Z.
    $this->travelTo('2026-11-20T12:00:00Z');
});

it('shows the credits of the month on the dashboard, only of the tenant', function () {
    n8nUsage('111', 30.25, '2026-11-01T03:30:00Z');   // Nov 1, 00:30 local: counts
    n8nUsage('111', 50, '2026-11-01T02:30:00Z');      // Oct 31, 23:30 local: previous month
    n8nUsage('222', 10, '2026-11-15T12:00:00Z');
    n8nUsage('999', 500, '2026-11-15T12:00:00Z');     // another tenant

    $this->actingAs(tenantUser($this->tenant))
        ->get(route('dashboard', ['days' => 7]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('credits.limit', 100)
            ->where('credits.used', 40.3)
            ->where('credits.available', 59.7)
            ->where('credits.percent', 40.3)
            ->where('credits.level', 'ok')
            ->where('credits.period_start', '2026-11-01')
            ->where('credits.renews_on', '2026-12-01')
            ->where('credits.agents', fn ($agents) => collect($agents)->pluck('used', 'name')->sortKeys()->all() == [
                'Agente Soporte' => 10,
                'Agente Ventas' => 30.3,
            ]));
});

it('warns from 80 percent and flags an exhausted quota', function () {
    n8nUsage('111', 85, '2026-11-10T12:00:00Z');

    $this->actingAs(tenantUser($this->tenant))->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('credits.level', 'warning'));

    n8nUsage('222', 20, '2026-11-11T12:00:00Z');

    $this->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('credits.level', 'exhausted')
            ->where('credits.available', 0)
            ->where('credits.percent', 100));
});

it('shows the consumption without a limit when the tenant has no quota', function () {
    $this->tenant->forceFill(['settings' => []])->save();
    n8nUsage('111', 7, '2026-11-10T12:00:00Z');

    $this->actingAs(tenantUser($this->tenant))->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('credits.limit', null)
            ->where('credits.used', 7)
            ->where('credits.available', null)
            ->where('credits.level', 'unlimited'));
});

it('counts the whole company quota for a viewer but breaks down only their agents', function () {
    n8nUsage('111', 30, '2026-11-10T12:00:00Z');
    n8nUsage('222', 10, '2026-11-10T12:00:00Z');

    $this->actingAs(viewerOf($this->tenant, [$this->ventas], ['can_view_stats' => false]))
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page
            ->where('hasStats', false)
            ->where('credits.used', 40)
            ->where('credits.agents', [['id' => $this->ventas->id, 'name' => 'Agente Ventas', 'used' => 30]]));
});
