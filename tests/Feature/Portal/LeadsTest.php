<?php

use App\Domain\Audit\Models\AuditLog;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->agent = agentFor($this->tenant, '111');
    $this->other = agentFor($this->tenant, '222', 'Otro agente');
    $this->foreignAgent = agentFor(Tenant::factory()->create(), '999', 'De otra empresa');

    $this->first = n8nMessage('111', '595991837183', 'human', 'Hola, quiero un presupuesto', '2026-11-20T10:00:00Z');
    n8nMessage('111', '595991837183', 'ai', "Te paso con el equipo.\n##DERIVAR## Pide presupuesto de agente IA", '2026-11-20T10:00:05Z');
    n8nContact('111', '595991837183', 'Boris');
    n8nMessage('222', '595981000111', 'human', 'Consulta del otro agente');
    $this->foreign = n8nMessage('999', '595971222333', 'human', 'Secreto de otra empresa');
});

/**
 * The lead of a contact, read on the platform connection (no tenant context in tests).
 */
function leadOf(string $telefono): Lead
{
    return Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', $telefono)->firstOrFail();
}

function stagesOf(int $agentId): array
{
    return LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $agentId)->orderBy('position')->pluck('name')->all();
}

it('turns every contact of the tenant agents into a lead in the first stage, never another tenant', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('leads.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('leads/index')
            ->has('leads.data', 2)
            ->where('leads.data.1.name', 'Boris')
            ->where('leads.data.1.phone', '+595 991 837 183')
            ->where('leads.data.1.handed_over', true)
            ->where('leads.data.1.stage.name', 'Nuevo')
            ->where('leads.data.1.messages', 2));

    $lead = leadOf('595991837183');
    expect($lead->name)->toBe('Boris')
        ->and($lead->conversation_id)->toBe($this->first)
        ->and(Lead::on(TenantContext::ADMIN_CONNECTION)->count())->toBe(2)
        ->and(stagesOf($this->agent->id))->toBe(['Nuevo', 'Contactado', 'Calificado', 'Propuesta enviada', 'Ganado', 'Perdido']);
});

it('keeps what the team filled in when the conversation goes on', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));

    $lead = leadOf('595991837183');
    DB::connection(TenantContext::ADMIN_CONNECTION)->table('leads')->where('id', $lead->id)->update(['name' => 'Boris Dedoff', 'company' => 'Mister Co.']);
    // n8n dates a message when it writes it: only conversations with something new are read again.
    $at = now()->startOfSecond();
    n8nMessage('111', '595991837183', 'human', 'Sigo interesado', $at->toIso8601String());

    $this->actingAs($admin)->get(route('leads.index'));

    $lead = leadOf('595991837183');
    expect($lead->name)->toBe('Boris Dedoff')
        ->and($lead->company)->toBe('Mister Co.')
        ->and($lead->message_count)->toBe(3)
        ->and($lead->last_message_at?->utc()->toIso8601String())->toBe($at->utc()->toIso8601String());
});

it('fills the card of a new lead with the WhatsApp name and number, and leaves what the team changed', function () {
    n8nMessage('111', 'fb-27123456789', 'human', 'Hola desde Facebook');
    n8nMessage('111', '5491122334455', 'human', 'Hola desde Argentina');
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));

    expect(leadOf('595991837183')->name)->toBe('Boris')
        ->and(leadOf('595991837183')->contact_phone)->toBe('+595 991 837 183')
        ->and(leadOf('5491122334455')->contact_phone)->toBe('+5491122334455')
        ->and(leadOf('5491122334455')->name)->toBeNull()
        ->and(leadOf('fb-27123456789')->contact_phone)->toBeNull();

    $this->actingAs($admin)
        ->get(route('leads.show', leadOf('595991837183')))
        ->assertInertia(fn ($page) => $page->where('lead.name', 'Boris')->where('lead.contact_phone', '+595 991 837 183'));

    // Who has the phone masked does not get it through the card.
    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]))
        ->get(route('leads.show', leadOf('595991837183')))
        ->assertInertia(fn ($page) => $page->where('lead.phone', '+595 991 ••• 183')->where('lead.contact_phone', null));

    // The team writes another phone on one card and empties another: the next messages change neither.
    $leads = DB::connection(TenantContext::ADMIN_CONNECTION)->table('leads');
    (clone $leads)->where('telefono', '595991837183')->update(['contact_phone' => '021 555 000']);
    (clone $leads)->where('telefono', '5491122334455')->update(['contact_phone' => null]);
    $at = now()->startOfSecond()->toIso8601String();
    n8nMessage('111', '595991837183', 'human', 'Sigo acá', $at);
    n8nMessage('111', '5491122334455', 'human', 'Yo también', $at);
    // The name of the profile arrives after the lead was created: it becomes the name of the card.
    n8nContact('111', '5491122334455', 'Caro');

    $this->actingAs($admin)->get(route('leads.index'));

    expect(leadOf('595991837183')->contact_phone)->toBe('021 555 000')
        ->and(leadOf('5491122334455')->contact_phone)->toBeNull()
        ->and(leadOf('5491122334455')->name)->toBe('Caro')
        ->and(leadOf('5491122334455')->message_count)->toBe(2);

    // The team empties the name: the profile name does not come back as the name.
    (clone $leads)->where('telefono', '5491122334455')->update(['name' => null]);
    n8nMessage('111', '5491122334455', 'human', 'Otra consulta', $at);
    $this->actingAs($admin)->get(route('leads.index'));

    expect(leadOf('5491122334455')->name)->toBeNull()
        ->and(leadOf('5491122334455')->profile_name)->toBe('Caro');
});

it('reads again only the conversations with new messages, until a full resync is asked for', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));

    // A message that shows up dated in the past (a backfill) is not seen…
    n8nMessage('111', '595991837183', 'human', 'Cargado a mano', '2026-11-21T09:00:00Z');
    n8nMessage('111', '595970000009', 'human', 'Contacto nuevo');
    $this->get(route('leads.index'));

    expect(leadOf('595991837183')->message_count)->toBe(2)
        ->and(leadOf('595970000009')->message_count)->toBe(1);

    // …until the agents are read from scratch.
    $this->artisan('leads:resync')->assertSuccessful();
    $this->actingAs(tenantUser($this->tenant))->get(route('leads.index'));   // another user: the agents are read again, as in a new request

    expect(leadOf('595991837183')->message_count)->toBe(3);
});

it('merges the numbers of one agent into one lead per contact', function () {
    DB::connection(TenantContext::ADMIN_CONNECTION)->table('agent_phone_numbers')->insert([
        'tenant_id' => $this->tenant->id, 'agent_id' => $this->agent->id, 'phone_number_id' => '112',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    n8nMessage('112', '595991837183', 'human', 'Escribo al número nuevo', '2026-11-22T10:00:00Z');

    $this->actingAs(tenantUser($this->tenant))->get(route('leads.index'));

    expect(leadOf('595991837183')->message_count)->toBe(3);
});

it('limits a viewer to their agents and masks phones without that permission', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]);

    $this->actingAs($viewer)
        ->get(route('leads.index'))
        ->assertInertia(fn ($page) => $page
            ->has('leads.data', 1)
            ->where('leads.data.0.phone', '+595 991 ••• 183'));
});

it('searches card fields and conversation text, but not masked phones', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]);

    $this->actingAs($viewer)->get(route('leads.index', ['q' => '837183']))
        ->assertInertia(fn ($page) => $page->has('leads.data', 0));

    $this->actingAs($viewer)->get(route('leads.index', ['q' => 'presupuesto']))
        ->assertInertia(fn ($page) => $page->has('leads.data', 1));

    $this->actingAs(tenantUser($this->tenant))->get(route('leads.index', ['q' => '837183']))
        ->assertInertia(fn ($page) => $page->has('leads.data', 1));
});

it('filters handed over leads and by stage, with the funnel counts of one agent', function () {
    $admin = tenantUser($this->tenant);

    $this->actingAs($admin)
        ->get(route('leads.index', ['status' => 'handed_over']))
        ->assertInertia(fn ($page) => $page->has('leads.data', 1));

    $this->actingAs($admin)
        ->get(route('leads.index', ['agent' => $this->agent->id]))
        ->assertInertia(fn ($page) => $page
            ->has('funnel', 6)
            ->where('funnel.0.name', 'Nuevo')
            ->where('funnel.0.count', 1));

    $won = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->where('name', 'Ganado')->value('id');
    $this->actingAs($admin)
        ->get(route('leads.index', ['agent' => $this->agent->id, 'stage' => $won]))
        ->assertInertia(fn ($page) => $page->has('leads.data', 0));
});

it('shows a lead with its history, the handover split from the reply, and audits the view', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));

    $this->actingAs($admin)
        ->get(route('leads.show', leadOf('595991837183')))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('leads/show')
            ->where('lead.display_name', 'Boris')
            ->where('canEdit', true)
            ->has('stages', 6)
            ->has('messages', 2)
            ->where('messages.1.text', 'Te paso con el equipo.')
            ->where('messages.1.handover', 'Pide presupuesto de agente IA'));

    expect(AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'lead.viewed')->value('tenant_id'))->toBe($this->tenant->id);
});

it('opens old conversation links as the lead', function () {
    $this->actingAs(tenantUser($this->tenant))
        ->get(route('conversations.show', $this->first))
        ->assertRedirect(route('leads.show', leadOf('595991837183')));

    $this->actingAs(tenantUser($this->tenant))->get(route('conversations.show', $this->foreign))->assertNotFound();
});

it('does not open leads of another tenant or of unassigned agents', function () {
    $this->actingAs(tenantUser($this->tenant))->get(route('leads.index'));
    $foreignAdmin = tenantUser($this->foreignAgent->tenant);
    $this->actingAs($foreignAdmin)->get(route('leads.index'));

    $this->actingAs(tenantUser($this->tenant))->get(route('leads.show', leadOf('595971222333')))->assertNotFound();

    $viewer = viewerOf($this->tenant, [$this->other]);
    $this->actingAs($viewer)->get(route('leads.show', leadOf('595991837183')))->assertNotFound();
});

it('saves the card of a lead', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));
    $lead = leadOf('595991837183');
    $stage = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->where('name', 'Calificado')->value('id');

    $this->actingAs($admin)->put(route('leads.update', $lead), [
        'name' => 'Boris Dedoff',
        'email' => 'boris@example.com',
        'contact_phone' => '+595 991 000 000',
        'company' => 'Mister Co.',
        'interest' => 'Agente de WhatsApp',
        'notes' => 'Quiere una demo',
        'next_follow_up_on' => '2026-12-20',
        'lead_stage_id' => $stage,
        'owner_id' => $admin->id,
    ])->assertRedirect()->assertSessionHasNoErrors();

    $lead = leadOf('595991837183');
    expect($lead->name)->toBe('Boris Dedoff')
        ->and($lead->lead_stage_id)->toBe($stage)
        ->and($lead->owner_id)->toBe($admin->id)
        ->and($lead->next_follow_up_on?->toDateString())->toBe('2026-12-20')
        ->and(AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'lead.updated')->exists())->toBeTrue();
});

it('rejects a stage of another agent and owners of another tenant', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));
    $lead = leadOf('595991837183');
    $otherStage = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->other->id)->value('id');

    $this->actingAs($admin)->put(route('leads.update', $lead), [
        'lead_stage_id' => $otherStage,
        'owner_id' => tenantUser($this->foreignAgent->tenant)->id,
    ])->assertSessionHasErrors(['lead_stage_id', 'owner_id']);
});

it('lets viewers edit leads only with that permission, and never the masked phone', function () {
    $this->actingAs(tenantUser($this->tenant))->get(route('leads.index'));
    $lead = leadOf('595991837183');

    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_manage_leads' => false]))
        ->put(route('leads.update', $lead), ['lead_stage_id' => $lead->lead_stage_id, 'name' => 'X'])
        ->assertForbidden();

    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]))
        ->put(route('leads.update', $lead), ['lead_stage_id' => $lead->lead_stage_id, 'name' => 'Boris', 'contact_phone' => '123'])
        ->assertSessionHasNoErrors();

    expect(leadOf('595991837183')->contact_phone)->toBe('+595 991 837 183');
});

it('lets tenant admins edit the funnel of an agent, moving leads of removed stages to the first one', function () {
    $admin = tenantUser($this->tenant);
    $this->actingAs($admin)->get(route('leads.index'));
    $lead = leadOf('595991837183');
    $stages = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->orderBy('position')->get();
    DB::connection(TenantContext::ADMIN_CONNECTION)->table('leads')->where('id', $lead->id)->update(['lead_stage_id' => $stages[2]->id]);

    $this->actingAs($admin)->put(route('lead-stages.update', $this->agent), ['stages' => [
        ['id' => $stages[0]->id, 'name' => 'Entrante', 'kind' => 'open'],
        ['id' => null, 'name' => 'Demo agendada', 'kind' => 'open'],
        ['id' => $stages[4]->id, 'name' => 'Ganado', 'kind' => 'won'],
    ]])->assertSessionHasNoErrors();

    expect(stagesOf($this->agent->id))->toBe(['Entrante', 'Demo agendada', 'Ganado'])
        ->and(leadOf('595991837183')->lead_stage_id)->toBe($stages[0]->id);

    $this->actingAs($admin)->put(route('lead-stages.update', $this->agent), ['stages' => [
        ['id' => $stages[4]->id, 'name' => 'Ganado', 'kind' => 'won'],
    ]])->assertSessionHasErrors('stages');

    $this->actingAs(viewerOf($this->tenant, [$this->agent]))
        ->put(route('lead-stages.update', $this->agent), ['stages' => [['name' => 'X', 'kind' => 'open']]])
        ->assertForbidden();

    $this->actingAs($admin)
        ->put(route('lead-stages.update', $this->foreignAgent), ['stages' => [['name' => 'X', 'kind' => 'open']]])
        ->assertNotFound();
});

it('forbids leads to a viewer without that permission', function () {
    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_conversations' => false]);

    $this->actingAs($viewer)->get(route('leads.index'))->assertForbidden();
});

it('exports leads and conversations as CSV only with the export permission', function () {
    $this->actingAs(viewerOf($this->tenant, [$this->agent], ['can_export' => false]))
        ->get(route('leads.export'))->assertForbidden();

    $viewer = viewerOf($this->tenant, [$this->agent], ['can_view_full_phone' => false]);

    $leads = $this->actingAs($viewer)->get(route('leads.export'))->assertOk()->streamedContent();
    expect($leads)->toContain('Boris')->toContain('+595 991 ••• 183')->toContain('Nuevo')
        ->not->toContain('837 183')
        ->not->toContain('595971222333');

    $csv = $this->actingAs($viewer)->get(route('leads.export-conversations', ['days' => 365]))->assertOk()->streamedContent();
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
