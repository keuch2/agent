<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->agent = agentFor($this->tenant, '111');
    $this->other = agentFor($this->tenant, '222', 'Otro agente');
    agentFor(Tenant::factory()->create(), '999', 'De otra empresa');

    $this->first = n8nMessage('111', '595991837183', 'human', 'Hola, quiero un presupuesto', '2026-11-20T10:00:00Z');
    n8nMessage('111', '595991837183', 'ai', "Te paso con el equipo.\n##DERIVAR## Pide presupuesto de agente IA", '2026-11-20T10:00:05Z');
    n8nContact('111', '595991837183', 'Boris');
    n8nMessage('222', '595981000111', 'human', 'Consulta del otro agente');
    $this->foreign = n8nMessage('999', '595971222333', 'human', 'Secreto de otra empresa');
});

it('lists the conversations of every agent of the tenant for an admin, never another tenant', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('conversations.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('conversations/index')
            ->has('conversations.data', 2)
            ->where('conversations.data.1.contact', 'Boris')
            ->where('conversations.data.1.phone', '+595 991 837 183')
            ->where('conversations.data.1.handed_over', true)
            ->where('conversations.data.1.preview', 'Te paso con el equipo.'));
});

it('limits a viewer to their agents and masks phones without that permission', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]);

    $this->actingAs($viewer)
        ->get(route('conversations.index'))
        ->assertInertia(fn ($page) => $page
            ->has('conversations.data', 1)
            ->where('conversations.data.0.phone', '+595 991 ••• 183'));
});

it('does not search by phone number when the phone is masked', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]);

    $this->actingAs($viewer)->get(route('conversations.index', ['q' => '837183']))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 0));

    $this->actingAs($viewer)->get(route('conversations.index', ['q' => 'presupuesto']))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 1));
});

it('filters handed over conversations', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('conversations.index', ['status' => 'handed_over']))
        ->assertInertia(fn ($page) => $page->has('conversations.data', 1));
});

it('shows a conversation with the handover summary split from the reply and audits the view', function () {
    $admin = tenantUser($this->tenant);

    $this->actingAs($admin)
        ->get(route('conversations.show', $this->first))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('conversations/show')
            ->has('messages', 2)
            ->where('messages.1.text', 'Te paso con el equipo.')
            ->where('messages.1.handover', 'Pide presupuesto de agente IA'));

    expect(AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'conversation.viewed')->value('tenant_id'))->toBe($this->tenant->id);
});

it('does not open conversations of another tenant or of unassigned agents', function () {
    $this->actingAs(tenantUser($this->tenant))->get(route('conversations.show', $this->foreign))->assertNotFound();

    $viewer = viewerOf($this->tenant, [$this->other]);
    $this->actingAs($viewer)->get(route('conversations.show', $this->first))->assertNotFound();
});

it('forbids conversations to a viewer without that permission', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_conversations' => false]);

    $this->actingAs($viewer)->get(route('conversations.index'))->assertForbidden();
});

it('exports conversations as CSV only with the export permission', function () {
    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_export' => false]))
        ->get(route('conversations.export'))->assertForbidden();

    $response = $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]))
        ->get(route('conversations.export', ['days' => 365]))->assertOk();

    $csv = $response->streamedContent();
    expect($csv)->toContain('+595 991 ••• 183')
        ->toContain('Te paso con el equipo.')
        ->not->toContain('##DERIVAR##')
        ->not->toContain('Secreto de otra empresa');
});

it('redirects tenant users with no role to nothing they cannot see', function () {
    $viewer = tenantUser($this->tenant, TenantRole::Viewer);

    $this->actingAs($viewer)->get(route('dashboard'))->assertOk()
        ->assertInertia(fn ($page) => $page->where('hasAgents', false)->where('auth.can.viewConversations', false));
});
