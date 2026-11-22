<?php

use App\Domain\Tenancy\Models\Tenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create(['timezone' => 'America/Asuncion']);
    $this->agent = agentFor($this->tenant, '111');
    agentFor(Tenant::factory()->create(), '999', 'Ajeno');

    // Monday 2026-11-16 11:00 in Asunción (UTC-3): inside business hours.
    n8nMessage('111', '595991000001', 'human', 'Hola', '2026-11-16T14:00:00Z');
    n8nMessage('111', '595991000001', 'ai', 'Hola, ¿en qué te ayudo?', '2026-11-16T14:00:03Z');
    // Saturday 2026-11-21 22:00 in Asunción: outside business hours, handed over.
    n8nMessage('111', '595991000002', 'human', 'Quiero un presupuesto', '2026-11-22T01:00:00Z');
    n8nMessage('111', '595991000002', 'ai', "Te contactamos.\n##DERIVAR## Presupuesto web", '2026-11-22T01:00:04Z');
    n8nEvent('111', '595991000002', 'aviso_email', ['ok' => true], '2026-11-22T01:00:05Z');
    n8nEvent('111', '595991000002', 'aviso_whatsapp', ['ok' => false, 'error' => 'Plantilla no aprobada'], '2026-11-22T01:00:05Z');
    n8nEvent('111', '595991000001', 'respuesta', ['demora_ms' => 3000], '2026-11-16T14:00:03Z');
    n8nEvent('111', '595991000002', 'respuesta', ['demora_ms' => 5000], '2026-11-22T01:00:04Z');

    n8nMessage('999', '595971000000', 'ai', '##DERIVAR## de otra empresa', '2026-11-22T01:00:00Z');
    n8nEvent('999', '595971000000', 'aviso_email', ['ok' => false], '2026-11-22T01:00:00Z');

    $this->travelTo('2026-11-22T12:00:00Z');
});

it('lists handovers from the memory and alert events, only of the tenant', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('actions.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('actions/index')
            ->has('actions.data', 3)
            ->where('actions.data', fn ($rows) => collect($rows)->pluck('type')->sort()->values()->all() === ['aviso_email', 'aviso_whatsapp', 'derivacion'])
            ->where('actions.data', fn ($rows) => collect($rows)->firstWhere('type', 'derivacion')['summary'] === 'Presupuesto web'
                && collect($rows)->firstWhere('type', 'aviso_whatsapp')['ok'] === false));
});

it('filters actions by type', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('actions.index', ['type' => 'derivacion']))
        ->assertInertia(fn ($page) => $page->has('actions.data', 1));
});

it('summarizes the period on the dashboard', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('dashboard', ['days' => 7]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard')
            ->where('totals.conversations', 2)
            ->where('totals.new_contacts', 2)
            ->where('totals.received', 2)
            ->where('totals.handovers', 1)
            ->where('totals.outside_hours', 1)
            ->where('totals.avg_delay_ms', fn ($v) => (float) $v === 4000.0)
            ->where('totals.failed_alerts', 1)
            ->has('daily', 7));
});

it('hides the statistics from a viewer without that permission', function () {
    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_view_stats' => false]))
        ->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->where('hasStats', false)->where('hasAgents', true));
});
