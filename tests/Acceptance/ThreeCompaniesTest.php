<?php

/*
 * Acceptance of the modules against the database of an n8n test run
 * (var/www/agentic/pruebas/aceptacion.py), where three companies were just served:
 * A without modules, B (wholesale, every module, 300 new contacts) and C
 * (services). The portal reads that database as it would read production.
 *
 *   ACEPTACION_DB=agentes_pruebas_0 ./vendor/bin/pest tests/Acceptance
 *
 * The n8n script runs it by itself; alone it has nothing to read.
 */

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentAssignment;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

const LUCIA = '595971000001';

beforeEach(function () {
    $database = getenv('ACEPTACION_DB');
    if (! $database) {
        $this->markTestSkipped('Lo corre pruebas/aceptacion.py de n8n, con ACEPTACION_DB.');
    }

    // n8n's database of the run: read as the portal reads production.
    $n8n = ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => '5432', 'database' => $database, 'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => 'prefer'];
    config([
        'database.connections.agentes' => [...$n8n, 'username' => 'agentes', 'password' => 'x'],
        'database.connections.modulos' => [...$n8n, 'username' => 'portal_modulos', 'password' => '', 'timezone' => 'UTC'],
    ]);
    DB::purge('agentes');
    DB::purge('modulos');
    Cache::flush();

    // The companies, with the ids the n8n run used.
    $this->b = Tenant::factory()->create(['id' => 9002, 'name' => 'Mayorista B', 'timezone' => 'America/Asuncion']);
    $this->c = Tenant::factory()->create(['id' => 9003, 'name' => 'Estudio C', 'timezone' => 'America/Asuncion']);
    $this->agentB = Agent::factory()->for($this->b)->withNumber('2002')->create(['name' => 'Agente B', 'workflow_id' => 'AgenteEmpresaB01']);
    $this->agentC = Agent::factory()->for($this->c)->withNumber('3003')->create(['name' => 'Agente C', 'workflow_id' => 'AgenteComun00001']);
    $this->adminB = tenantUser($this->b);
    $this->adminC = tenantUser($this->c);

    // Ana, seller of B, enters the portal and sees only her own leads.
    $this->ana = tenantUser($this->b, TenantRole::Seller);
    (new AgentAssignment)->setConnection(TenantContext::ADMIN_CONNECTION)->forceFill([
        'tenant_id' => $this->b->id, 'agent_id' => $this->agentB->id, 'user_id' => $this->ana->id,
        'can_view_conversations' => true, 'can_manage_leads' => true, 'can_view_full_phone' => true, 'can_export' => true, 'own_leads_only' => true,
    ])->save();
    DB::connection('agentes')->table('modulos.vendedores')->where('empresa_id', 9002)->where('nombre', 'Ana')->update(['usuario_id' => $this->ana->id]);
});

function leadB(string $telefono): Lead
{
    return Lead::on(TenantContext::ADMIN_CONNECTION)->with('stage')->where('agent_id', test()->agentB->id)->where('telefono', $telefono)->firstOrFail();
}

it('follows company B from the order the agent took to the sale and the board', function () {
    // Opening Leads brings in every contact and applies what the agent did.
    $this->actingAs($this->adminB)->get(route('leads.index'))->assertOk();

    $lucia = leadB(LUCIA);
    $history = LeadStageChange::on(TenantContext::ADMIN_CONNECTION)->where('lead_id', $lucia->id)->orderBy('id')->get()->map(fn ($c) => [$c->to_stage, $c->author])->all();
    expect(Lead::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agentB->id)->count())->toBeGreaterThanOrEqual(300)
        ->and($lucia->stage->name)->toBe('Derivado')
        ->and($history)->toBe([['Calificado', 'Agente'], ['Pedido tomado', 'Agente'], ['Derivado', 'Agente']])
        ->and($lucia->owner_id)->toBe($this->ana->id);

    $this->get(route('leads.show', $lucia))->assertInertia(fn ($page) => $page
        ->where('profile.fields', [['label' => 'Nombre y apellido', 'value' => 'Lucía Benítez'], ['label' => 'Tipo de cliente', 'value' => 'Mayorista']])
        ->where('seller.name', 'Ana')->where('orders.rows.0.number', 1)->where('orders.rows.0.total', 1050000)
        ->where('messages.0.text', '[audio] Hola, ¿cuál es el precio de las remeras?'));

    // The seller sees only her leads, and marks the sale.
    $mine = Lead::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agentB->id)->where('owner_id', $this->ana->id)->count();
    $beto = leadB('595971000006');
    $this->actingAs($this->ana)->get(route('leads.index'))->assertInertia(fn ($page) => $page->where('leads.total', $mine));
    $this->get(route('leads.show', $beto))->assertNotFound();
    $this->get(route('orders.index'))->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.contact', 'Lucía'));
    $this->post(route('leads.sale', $lucia), ['amount' => '1050000', 'note' => 'Pagó por transferencia'])->assertSessionHasNoErrors();

    expect($mine)->toBeGreaterThanOrEqual(2)->toBeLessThan(20)
        ->and(leadB(LUCIA)->stage->name)->toBe('Vendido')
        ->and(DB::connection('agentes')->table('modulos.compras')->where('telefono', LUCIA)->where('origen', 'venta')->value('monto'))->toBe('1050000.00');

    // The board of B, with what every module fed.
    $this->actingAs($this->adminB)->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('board.new.total', fn ($n) => $n >= 300)
        ->where('board.new.by_day', fn ($days) => collect($days)->last()['count'] >= 300)
        ->where('board.new.by_country.0.label', 'Paraguay')->where('board.new.by_country.1', ['label' => 'Argentina', 'count' => 1])
        ->where('board.new.by_type.label', 'Tipo de cliente')
        ->where('board.new.by_type.rows', fn ($rows) => collect($rows)->contains(fn ($r) => $r['label'] === 'Mayorista' && $r['count'] === 1))
        ->where('board.sellers.0', ['name' => 'Ana', 'assigned' => 2, 'orders' => 1, 'order_total' => 1050000, 'sales' => 1, 'sales_total' => 1050000, 'conversion' => 50])
        ->where('board.sellers', fn ($rows) => collect($rows)->pluck('name')->sort()->values()->all() === ['Ana', 'Beto', 'Caro'])
        ->where('board.usage.conversations', fn ($n) => $n >= 300)->where('board.usage.price', 0.05)
        ->where('board.usage.total', fn ($total) => $total >= 15)
        ->where('board.pending.follow_ups', fn ($n) => $n >= 150)
        ->where('totals.new_contacts', fn ($n) => $n >= 300));

    $csv = $this->get(route('orders.export'))->streamedContent();
    expect($csv)->toContain('REM-AZ-M')->toContain('Lucía')->toContain('1050000');
});

it('keeps company C apart, with its own stages, data and modules', function () {
    $this->actingAs($this->adminB)->get(route('leads.index'))->assertOk();   // B's leads exist too
    $ofB = leadB(LUCIA);

    // C renames its funnel before anything else: a services company does not "take orders".
    $this->actingAs($this->adminC)->get(route('leads.index', ['agent' => $this->agentC->id]))->assertOk();
    $stages = LeadStage::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agentC->id)->orderBy('position')->get();
    $names = ['Consulta', 'Datos completos', 'Presupuesto pedido', 'Con el equipo', 'Contratado', 'Descartado'];
    $this->put(route('lead-stages.update', $this->agentC), ['stages' => $stages->map(fn (LeadStage $s, int $i) => ['id' => $s->id, 'name' => $names[$i], 'kind' => $s->kind->value, 'trigger' => $s->trigger])->all()])
        ->assertSessionHasNoErrors();

    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->with('stage')->where('agent_id', $this->agentC->id)->where('telefono', '595971000005')->firstOrFail();
    expect($lead->stage->name)->toBe('Con el equipo')
        ->and(Lead::on(TenantContext::ADMIN_CONNECTION)->where('agent_id', $this->agentC->id)->count())->toBeLessThan(10);

    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page
        ->where('profile.fields', [['label' => 'Empresa', 'value' => 'Bar El Cruce'], ['label' => 'Rubro', 'value' => 'Gastronomía']])
        ->where('orders.label', 'presupuesto')->where('orders.rows.0.number', 1)->where('orders.rows.0.total', null)
        ->where('seller.name', 'Dora')->where('crm.currency', 'USD'));

    // Only the modules C has: no catalogue, no follow-ups, and a board without their blocks.
    $this->get(route('catalog.index'))->assertNotFound();
    $this->get(route('follow-ups.index'))->assertNotFound();
    $this->get(route('lead-fields.index'))->assertInertia(fn ($page) => $page->has('fields', 3)->where('fields.1.clave', 'rubro'));
    $this->get(route('sellers.index'))->assertInertia(fn ($page) => $page->has('sellers', 1)->where('sellers.0.nombre', 'Dora'));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page
        ->where('board.new.total', fn ($n) => $n >= 2 && $n < 10)->where('board.pending.follow_ups', null)->where('board.pending.repurchases', null)
        ->where('board.sellers', fn ($rows) => collect($rows)->pluck('name')->all() === ['Dora'])
        ->where('auth.can.manageCatalog', false)->where('auth.can.viewOrders', true));

    // Nothing of B is within reach of C, and the other way round.
    $this->get(route('leads.show', $ofB))->assertNotFound();
    $this->get(route('orders.index'))->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.items.0.description', 'Diseño de logo'));
    $this->actingAs($this->adminB)->get(route('leads.show', $lead))->assertNotFound();
    $this->get(route('sellers.index'))->assertInertia(fn ($page) => $page->has('sellers', 3));
});
