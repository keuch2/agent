<?php

use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Leads\Actions\MoveLead;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadSale;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Actions\InviteTenantUser;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    DB::connection('pgsql_owner')->statement('TRUNCATE modulos.empresas CASCADE');
    Cache::flush();

    $this->tenant = Tenant::factory()->create();
    $this->agent = agentFor($this->tenant, '111');
    $this->admin = tenantUser($this->tenant);
    n8nMessage('111', '595991000001', 'human', 'Hola', '2026-12-20T10:00:00Z');
    n8nMessage('111', '595991000002', 'human', 'Buenas', '2026-12-20T11:00:00Z');
});

function crmOn(Tenant $tenant, string ...$more): void
{
    app(ModuleStore::class)->save($tenant, array_fill_keys(['crm', ...$more], ['active' => true, 'config' => []]));
}

function crmLead(string $telefono): Lead
{
    return Lead::on(TenantContext::ADMIN_CONNECTION)->with('stage')->where('telefono', $telefono)->firstOrFail();
}

/** @return list<array{0: string|null, 1: string, 2: string}> oldest first: from, to, author */
function historyOf(Lead $lead): array
{
    return LeadStageChange::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', $lead->id)->orderBy('id')->get()
        ->map(fn (LeadStageChange $c) => [$c->from_stage, $c->to_stage, $c->author])->all();
}

it('moves leads through the funnel by what the agent did, once, and keeps the history', function () {
    crmOn($this->tenant);
    $this->actingAs($this->admin)->get(route('leads.index'))->assertOk();

    expect(LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->orderBy('position')->pluck('trigger', 'name')->all())
        ->toBe(['Nuevo' => null, 'Calificado' => 'calificado', 'Pedido tomado' => 'pedido_tomado', 'Derivado' => 'derivado', 'Vendido' => null, 'No concretado' => null])
        ->and(crmLead('595991000001')->stage->name)->toBe('Nuevo');

    n8nEvent('111', '595991000001', 'calificado', [], '2026-12-20T10:05:00Z');
    n8nEvent('111', '595991000001', 'pedido_tomado', ['numero' => 1], '2026-12-20T10:10:00Z');
    n8nEvent('111', '595991000001', 'aviso_email', ['ok' => true], '2026-12-20T10:10:05Z');
    n8nEvent('111', '595991000001', 'calificado', [], '2026-12-20T10:11:00Z');     // never backwards
    n8nEvent('111', '595991000002', 'calificado', [], '2026-12-20T11:05:00Z');
    n8nEvent('111', '595990000000', 'calificado');                                  // nobody's lead

    $this->get(route('leads.index'));
    $this->get(route('leads.index'));                                               // the same events are not applied twice

    $lead = crmLead('595991000001');
    expect($lead->stage->name)->toBe('Derivado')
        ->and(historyOf($lead))->toBe([['Nuevo', 'Calificado', 'Agente'], ['Calificado', 'Pedido tomado', 'Agente'], ['Pedido tomado', 'Derivado', 'Agente']])
        ->and(LeadStageChange::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', $lead->id)->orderBy('id')->first()->created_at->toIso8601String())->toBe('2026-12-20T10:05:00+00:00')
        ->and(crmLead('595991000002')->stage->name)->toBe('Calificado');

    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page
        ->where('crm.history.0.to', 'Derivado')->where('crm.history.0.author', 'Agente')->where('crm.canSell', true)->where('crm.sales', []));
});

it('lets the seller mark the sale with its amount, or that it was not closed', function () {
    crmOn($this->tenant);
    $this->actingAs($this->admin)->get(route('leads.index'));
    $lead = crmLead('595991000001');
    $other = crmLead('595991000002');

    $this->post(route('leads.sale', $lead), ['amount' => ''])->assertSessionHasErrors('amount');
    $this->post(route('leads.sale', $lead), ['amount' => '210000', 'note' => 'Pagó por transferencia'])->assertSessionHasNoErrors();
    $this->post(route('leads.sale', $lead), ['amount' => '90000'])->assertSessionHasNoErrors();           // a second purchase
    $this->post(route('leads.lost', $other), ['note' => ''])->assertSessionHasErrors('note');
    $this->post(route('leads.lost', $other), ['note' => 'Compró en otro lado'])->assertSessionHasNoErrors();

    expect(crmLead('595991000001')->stage->name)->toBe('Vendido')
        ->and(LeadSale::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', $lead->id)->orderBy('id')->get()->map(fn ($s) => [(float) $s->amount, $s->currency, $s->user_id])->all())
        ->toBe([[210000.0, 'PYG', $this->admin->id], [90000.0, 'PYG', $this->admin->id]])
        ->and(historyOf($lead))->toBe([['Nuevo', 'Vendido', $this->admin->name], ['Vendido', 'Vendido', $this->admin->name]])
        ->and(LeadStageChange::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', $lead->id)->orderBy('id')->value('note'))->toBe('Venta por PYG 210.000. Pagó por transferencia')
        ->and(crmLead('595991000002')->stage->name)->toBe('No concretado');

    // A closed lead reopens when the agent takes a new order; an older event does not undo the sale.
    n8nEvent('111', '595991000001', 'aviso_email', [], now()->subDay()->toIso8601String());
    $this->get(route('leads.index'));
    expect(crmLead('595991000001')->stage->name)->toBe('Vendido');
    n8nEvent('111', '595991000001', 'pedido_tomado', [], now()->addSecond()->toIso8601String());
    $this->get(route('leads.index'));
    expect(crmLead('595991000001')->stage->name)->toBe('Pedido tomado');
});

it('writes down who changed the stage by hand, and lets the admin choose what moves a lead to each stage', function () {
    crmOn($this->tenant);
    $this->actingAs($this->admin)->get(route('leads.index'));
    $lead = crmLead('595991000001');
    $stages = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->orderBy('position')->get();

    $this->put(route('leads.update', $lead), ['lead_stage_id' => $stages[1]->id])->assertSessionHasNoErrors();
    $this->put(route('leads.update', $lead), ['lead_stage_id' => $stages[1]->id, 'notes' => 'Sin cambio de etapa'])->assertSessionHasNoErrors();
    expect(historyOf($lead))->toBe([['Nuevo', 'Calificado', $this->admin->name]]);

    // A time that comes with another offset (as n8n's database gives it) is the same instant in the history.
    app(MoveLead::class)->handle(crmLead('595991000002'), $stages[2], null, null, CarbonImmutable::parse('2026-12-20T10:05:00-03:00'));
    expect(LeadStageChange::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', crmLead('595991000002')->id)->value('created_at')->toIso8601String())->toBe('2026-12-20T13:05:00+00:00');

    $payload = $stages->map(fn (LeadStage $s) => ['id' => $s->id, 'name' => $s->name, 'kind' => $s->kind->value, 'trigger' => $s->trigger])->all();
    $payload[1]['trigger'] = null;
    $payload[2]['trigger'] = 'calificado';
    $payload[3]['trigger'] = 'calificado';
    $this->put(route('lead-stages.update', $this->agent), ['stages' => $payload])->assertSessionHasErrors('stages.2.trigger');
    $payload[3]['trigger'] = 'derivado';
    $this->put(route('lead-stages.update', $this->agent), ['stages' => $payload])->assertSessionHasNoErrors();

    expect(LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agent->id)->orderBy('position')->pluck('trigger')->all())
        ->toBe([null, null, 'calificado', 'derivado', null, null]);
    $this->get(route('leads.index', ['agent' => $this->agent->id]))->assertInertia(fn ($page) => $page->has('stageTriggers', 3)->where('funnel.2.trigger', 'calificado'));
});

it('changes nothing for a tenant without the module', function () {
    $this->actingAs($this->admin)->get(route('leads.index'));
    n8nEvent('111', '595991000001', 'calificado');
    $this->get(route('leads.index', ['agent' => $this->agent->id]))->assertInertia(fn ($page) => $page->where('stageTriggers', [])->where('funnel.1.name', 'Contactado'));
    $lead = crmLead('595991000001');

    expect($lead->stage->name)->toBe('Nuevo');
    $this->post(route('leads.sale', $lead), ['amount' => '10'])->assertNotFound();
    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page->where('crm', null));
});

it('makes the assigned seller the owner, and a seller who only sees their own leads sees nothing else', function () {
    $owner = DB::connection('pgsql_owner');
    crmOn($this->tenant, 'reparto', 'pedidos');
    $seller = viewerOf($this->tenant, [$this->agent]);
    $seller->syncRoles([]);
    app(InviteTenantUser::class)->assignRole($seller, TenantRole::Seller);
    AgentAssignment::on(TenantContext::ADMIN_CONNECTION)->where('user_id', $seller->id)->update(['own_leads_only' => true]);
    $owner->table('modulos.vendedores')->insert(['empresa_id' => $this->tenant->id, 'nombre' => 'Ana', 'email' => 'ana@ejemplo.com', 'usuario_id' => $seller->id]);

    foreach (['595991000001' => 'Torta', '595991000002' => 'Pan'] as $phone => $what) {
        $owner->statement("SELECT modulos.recibir('111', '{$phone}', 'a{$phone}', 'text', 'quiero')");
        $owner->statement("SELECT modulos.accion('111', '{$phone}', 'armar_pedido', '{\"items\":[{\"descripcion\":\"{$what}\"}]}')");
        $owner->statement("UPDATE modulos.pedidos SET actualizado = now() - interval '1 minute' WHERE telefono = '{$phone}'");
        $owner->statement("SELECT modulos.recibir('111', '{$phone}', 'b{$phone}', 'text', 'sí')");
        $owner->statement("SELECT modulos.accion('111', '{$phone}', 'confirmar_pedido', '{}')");
    }
    $owner->statement("SELECT modulos.derivar_a('111', '595991000001', 'Pedido N° 1')");   // assigned to Ana

    $this->actingAs($this->admin)->get(route('leads.index'))->assertInertia(fn ($page) => $page->has('leads.data', 2));
    $mine = crmLead('595991000001');
    $notMine = crmLead('595991000002');
    expect($mine->owner_id)->toBe($seller->id)->and($notMine->owner_id)->toBeNull();

    $this->actingAs($seller)->get(route('leads.index'))->assertInertia(fn ($page) => $page->has('leads.data', 1)->where('leads.data.0.id', $mine->id));
    $this->get(route('leads.show', $mine))->assertOk();
    $this->get(route('leads.show', $notMine))->assertNotFound();
    $this->post(route('leads.sale', $notMine), ['amount' => '10'])->assertNotFound();
    $this->put(route('leads.update', $mine), ['lead_stage_id' => $mine->lead_stage_id, 'owner_id' => $this->admin->id])->assertSessionHasNoErrors();
    expect(crmLead('595991000001')->owner_id)->toBe($seller->id);

    $this->get(route('orders.index'))->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.items.0.description', 'Torta'));
    expect($this->get(route('leads.export'))->streamedContent())->toContain('991 000 001')->not->toContain('991 000 002')
        ->and($this->get(route('leads.export-conversations', ['days' => 365]))->streamedContent())->toContain('Hola')->not->toContain('Buenas')
        ->and($this->get(route('orders.export'))->streamedContent())->toContain('Torta')->not->toContain('Pan');
    $this->get(route('actions.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.can.viewActions', false)->where('auth.can.viewStats', false)->where('auth.can.viewOrders', true));

    $csv = $this->actingAs($this->admin)->get(route('orders.export'))->streamedContent();
    expect($csv)->toContain('Número,Fecha,Agente,Contacto')->toContain('Torta')->toContain('Pan');
});

it('saves the own-leads-only switch from the users screen', function () {
    $user = tenantUser($this->tenant, TenantRole::Seller);
    $row = ['agent_id' => $this->agent->id, 'can_view_conversations' => true, 'can_manage_leads' => true, 'can_manage_broadcasts' => false,
        'can_view_actions' => false, 'can_view_stats' => false, 'can_view_full_phone' => true, 'can_export' => false, 'own_leads_only' => true];

    $this->actingAs($this->admin)->put(route('users.agents', $user), ['agents' => [$row]])->assertSessionHasNoErrors();

    expect(AgentAssignment::on(TenantContext::ADMIN_CONNECTION)->where('user_id', $user->id)->value('own_leads_only'))->toBeTrue();
    $this->get(route('users.index'))->assertInertia(fn ($page) => $page->where('roles.1', ['value' => 'seller', 'label' => 'Vendedor']));
});

it('shows the sales board with only the blocks of the modules the tenant has', function () {
    $owner = DB::connection('pgsql_owner');
    $other = Tenant::factory()->create();
    agentFor($other, '222');
    $otherAdmin = tenantUser($other);
    $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('board', null));

    app(ModuleStore::class)->save($this->tenant, ['tablero' => ['active' => true, 'config' => ['precio_conversacion' => 0.05, 'moneda_precio' => 'USD']]]);
    n8nMessage('111', '5491150000001', 'human', 'Hola desde Argentina', now()->subMinutes(5)->toIso8601String());
    n8nMessage('111', '5491150000001', 'human', 'Sigo acá', now()->subMinute()->toIso8601String());   // same conversation
    n8nMessage('111', '595991000001', 'ai', 'Respondido', now()->toIso8601String());
    DB::connection('agentes')->table('n8n_chat_histories')->where('session_id', '111:595991000002')->update(['creado' => now()->subHour()]);

    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('board.new.total', 3)
        ->has('board.new.by_day', 30)->where('board.new.by_day.29', ['date' => now($this->tenant->timezone)->toDateString(), 'count' => 2])
        ->where('board.new.by_day', fn ($days) => collect($days)->sum('count') === 3)
        ->where('board.new.by_country', [['label' => 'Paraguay', 'count' => 2], ['label' => 'Argentina', 'count' => 1]])
        ->where('board.new.by_origin', [['label' => 'Escribió directo', 'count' => 3]])
        ->where('board.new.by_type', null)->where('board.sellers', null)
        ->where('board.pending.unanswered', 1)->where('board.pending.follow_ups', null)->where('board.pending.repurchases', null)
        ->where('board.usage.conversations', 3)->where('board.usage.price', 0.05)->where('board.usage.total', 0.15));

    crmOn($this->tenant, 'tablero', 'calificacion', 'pedidos', 'reparto', 'seguimiento', 'recompra');
    $seller = tenantUser($this->tenant, TenantRole::Seller);
    $owner->table('modulos.vendedores')->insert(['empresa_id' => $this->tenant->id, 'nombre' => 'Ana', 'email' => 'ana@ejemplo.com', 'usuario_id' => $seller->id]);
    $owner->table('modulos.campos')->insert(['empresa_id' => $this->tenant->id, 'clave' => 'tipo', 'etiqueta' => 'Tipo de cliente', 'tipo' => 'opcion', 'opciones' => '["Mayorista","Minorista"]']);
    $owner->statement("SELECT modulos.recibir('111', '595991000001', 'a1', 'text', 'quiero', NULL, '{\"source_type\":\"ad\",\"headline\":\"Promo\"}')");
    $owner->statement("SELECT modulos.accion('111', '595991000001', 'guardar_datos', '{\"tipo\":\"mayorista\"}')");
    $owner->statement("SELECT modulos.accion('111', '595991000001', 'armar_pedido', '{\"items\":[{\"descripcion\":\"Torta\"}]}')");
    $owner->statement("UPDATE modulos.pedidos SET actualizado = now() - interval '1 minute', total = 90000");
    $owner->statement("SELECT modulos.recibir('111', '595991000001', 'a2', 'text', 'sí')");
    $owner->statement("SELECT modulos.accion('111', '595991000001', 'confirmar_pedido', '{}')");
    $owner->statement("SELECT modulos.derivar_a('111', '595991000001', 'Pedido')");
    $owner->statement("SELECT modulos.derivar_a('111', '595991000002', 'Consulta')");
    $owner->table('modulos.seguimientos')->insert(['phone_number_id' => '111', 'telefono' => '595991000002', 'empresa_id' => $this->tenant->id]);
    $owner->table('modulos.compras')->insert(['empresa_id' => $this->tenant->id, 'phone_number_id' => '111', 'telefono' => '595991000002', 'fecha' => now()->subDays(25)->toDateString()]);

    $this->get(route('leads.index'));
    $this->actingAs($seller)->post(route('leads.sale', crmLead('595991000001')), ['amount' => '90000'])->assertNotFound();   // no agent assigned to this user
    $this->actingAs($this->admin)->post(route('leads.sale', crmLead('595991000001')), ['amount' => '90000'])->assertSessionHasNoErrors();
    LeadSale::on(TenantContext::ADMIN_CONNECTION)->update(['user_id' => $seller->id]);

    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('board.new.by_origin', [['label' => 'Escribió directo', 'count' => 2], ['label' => 'Anuncio', 'count' => 1]])
        ->where('board.new.by_type.label', 'Tipo de cliente')
        ->where('board.new.by_type.rows', [['label' => 'Sin dato todavía', 'count' => 2], ['label' => 'Mayorista', 'count' => 1]])
        ->where('board.sellers', [['name' => 'Ana', 'assigned' => 2, 'orders' => 1, 'order_total' => 90000, 'sales' => 1, 'sales_total' => 90000, 'conversion' => 50]])
        ->where('board.with_orders', true)->where('board.pending.follow_ups', 1)->where('board.pending.repurchases', 1));

    // Another tenant's board never counts this tenant's contacts.
    app(ModuleStore::class)->save($other, ['tablero' => ['active' => true, 'config' => []]]);
    $this->actingAs($otherAdmin)->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('board.new.total', 0)->where('board.usage.conversations', 0));
});
