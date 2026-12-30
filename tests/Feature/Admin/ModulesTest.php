<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => DB::connection('pgsql_owner')->statement('TRUNCATE modulos.empresas CASCADE'));

/**
 * The form as the screen sends it: every module off with its defaults, and
 * "Mensajes seguidos" as asked.
 *
 * @return array<string, mixed>
 */
function modulesPayload(bool $active, int $wait = 8, int $max = 30): array
{
    $modules = [];

    foreach (DB::connection('pgsql_owner')->table('modulos.catalogo_modulos')->where('disponible', true)->get() as $module) {
        $modules[$module->clave] = ['active' => '0', 'config' => array_column(json_decode($module->campos, true), 'defecto', 'clave')];
    }

    $modules['mensajes_seguidos'] = ['active' => $active ? '1' : '0', 'config' => ['segundos_espera' => $wait, 'segundos_maximo' => $max]];

    return ['modules' => $modules];
}

/** @return array<string, array{int, string|null}> */
function moduleNumbers(): array
{
    return DB::connection('pgsql_owner')->table('modulos.numeros')->orderBy('phone_number_id')->get()
        ->mapWithKeys(fn ($r) => [$r->phone_number_id => [$r->empresa_id, $r->workflow_id]])->all();
}

it('starts with every module off and leaves n8n untouched', function () {
    $tenant = Tenant::factory()->create();
    agentFor($tenant, '111');

    $this->actingAs(superadmin())
        ->get(route('admin.tenants.modules.edit', $tenant))
        ->assertInertia(fn ($page) => $page->component('admin/tenants/modules')
            ->where('modules.0.key', 'mensajes_seguidos')
            ->where('modules.0.active', false)
            ->where('modules.0.config.segundos_espera', 8));

    $this->put(route('admin.tenants.modules.update', $tenant), modulesPayload(false))->assertSessionHasNoErrors();

    expect(moduleNumbers())->toBe([])->and(agentModules('111'))->toBe(['usa_motor' => false]);
});

it('turns a module on and off for one tenant only, and audits it', function () {
    $tenant = Tenant::factory()->create();
    $other = Tenant::factory()->create();
    agentFor($tenant, '111');
    agentFor($other, '222', 'Ajeno');

    $this->actingAs(superadmin())
        ->put(route('admin.tenants.modules.update', $tenant), modulesPayload(true, 5))
        ->assertSessionHasNoErrors();

    expect(agentModules('111'))->toMatchArray(['usa_motor' => true, 'empresa_id' => $tenant->id])
        ->and(agentModules('111')['modulos']['mensajes_seguidos']['segundos_espera'])->toBe(5)
        ->and(agentModules('222'))->toBe(['usa_motor' => false]);

    $log = AuditLog::on(TenantContext::ADMIN_CONNECTION)->where('action', 'tenant.modules_updated')->sole();
    expect($log->tenant_id)->toBe($tenant->id)->and($log->new_values['mensajes_seguidos']['active'])->toBeTrue();

    $this->get(route('admin.tenants.modules.edit', $other))
        ->assertInertia(fn ($page) => $page->where('modules.0.active', false));

    $this->put(route('admin.tenants.modules.update', $tenant), modulesPayload(false, 5));
    expect(agentModules('111')['usa_motor'])->toBeFalse();
});

it('validates the limits each module declares', function (int $wait) {
    $this->actingAs(superadmin())
        ->put(route('admin.tenants.modules.update', Tenant::factory()->create()), modulesPayload(true, $wait))
        ->assertSessionHasErrors('modules.mensajes_seguidos.config.segundos_espera');
})->with([0, 31]);

it('saves text settings as text and numbers as numbers', function () {
    $tenant = Tenant::factory()->create();
    agentFor($tenant, '111');
    $payload = modulesPayload(false);
    $payload['modules']['audios'] = ['active' => '1', 'config' => ['minutos_maximo' => '3', 'mensaje_no_entendido' => '  No le entendí, ¿me escribe?  ']];

    $this->actingAs(superadmin())
        ->get(route('admin.tenants.modules.edit', $tenant))
        ->assertInertia(fn ($page) => $page->where('modules.1.key', 'audios')
            ->where('modules.1.config.mensaje_no_entendido', 'No pude escuchar tu audio. ¿Me lo escribís, por favor?'));

    $this->put(route('admin.tenants.modules.update', $tenant), $payload)->assertSessionHasNoErrors();

    expect(agentModules('111')['modulos'])->toBe(['audios' => ['minutos_maximo' => 3, 'mensaje_no_entendido' => 'No le entendí, ¿me escribe?']]);

    $payload['modules']['audios']['config']['mensaje_no_entendido'] = str_repeat('a', 301);
    $this->put(route('admin.tenants.modules.update', $tenant), $payload)
        ->assertSessionHasErrors('modules.audios.config.mensaje_no_entendido');
});

it('is only for the superadmin', function () {
    $tenant = Tenant::factory()->create();

    $this->actingAs(tenantUser($tenant))->get(route('admin.tenants.modules.edit', $tenant))->assertForbidden();
    $this->put(route('admin.tenants.modules.update', $tenant), modulesPayload(true))->assertForbidden();
});

it('follows the numbers when an agent gains them or moves to another tenant', function () {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $agent = agentFor($a, '111');
    $store = app(ModuleStore::class);
    $store->save($a, ['mensajes_seguidos' => ['active' => true, 'config' => []]]);
    $store->save($b, []);
    DB::connection('pgsql_owner')->table('modulos.numeros')->update(['datos' => '{"negocio":"A"}']);

    $payload = ['name' => $agent->name, 'workflow_id' => $agent->workflow_id, 'status' => 'active'];
    $this->actingAs(superadmin())
        ->put(route('admin.agents.update', $agent), [...$payload, 'tenant_id' => $a->id, 'phone_numbers' => [['phone_number_id' => '111'], ['phone_number_id' => '112']]])
        ->assertSessionHasNoErrors();

    expect(moduleNumbers())->toBe(['111' => [$a->id, null], '112' => [$a->id, null]])
        ->and(agentModules('111')['datos'])->toBe(['negocio' => 'A']);

    // Messages already received stay with the tenant that had the number.
    DB::connection('pgsql_owner')->statement("SELECT modulos.recibir('111', '595', 'w1', 'text', 'hola')");
    $this->put(route('admin.agents.update', $agent), [...$payload, 'tenant_id' => $b->id, 'phone_numbers' => [['phone_number_id' => '111']]])
        ->assertSessionHasNoErrors();

    expect(moduleNumbers())->toBe(['111' => [$b->id, null]])
        ->and(agentModules('111')['usa_motor'])->toBeFalse()
        ->and(agentModules('111')['datos'])->toBe([])
        ->and(DB::connection('pgsql_owner')->table('modulos.mensajes')->value('empresa_id'))->toBe($a->id);
});

it('lets several tenants use the shared agent, but no other workflow', function () {
    $admin = superadmin();
    $tenants = Tenant::factory()->count(2)->create();

    foreach ($tenants as $i => $tenant) {
        $this->actingAs($admin)->post(route('admin.agents.store'), [
            'tenant_id' => $tenant->id, 'name' => 'Agente', 'workflow_id' => ModuleStore::SHARED_WORKFLOW, 'status' => 'active',
            'phone_numbers' => [['phone_number_id' => "30{$i}"]],
        ])->assertSessionHasNoErrors();
    }

    expect(moduleNumbers())->toBe(['300' => [$tenants[0]->id, ModuleStore::SHARED_WORKFLOW], '301' => [$tenants[1]->id, ModuleStore::SHARED_WORKFLOW]]);

    $own = Agent::factory()->for($tenants[0])->create();
    $this->post(route('admin.agents.store'), [
        'tenant_id' => $tenants[1]->id, 'name' => 'Otro', 'workflow_id' => $own->workflow_id, 'status' => 'active', 'phone_numbers' => [],
    ])->assertSessionHasErrors('workflow_id');
});

it('warns when an active module lacks what it needs', function () {
    $tenant = Tenant::factory()->create();
    $catalog = DB::connection('pgsql_owner')->table('modulos.catalogo_modulos');
    $catalog->insert(['clave' => 'prueba', 'nombre' => 'De prueba', 'descripcion' => '', 'orden' => 999, 'requiere' => '[["mensajes_seguidos"]]', 'disponible' => true]);

    try {
        $payload = modulesPayload(false);
        $payload['modules']['prueba'] = ['active' => '1'];
        $last = count($payload['modules']) - 1;
        $this->actingAs(superadmin())->put(route('admin.tenants.modules.update', $tenant), $payload)->assertSessionHasNoErrors();

        $this->get(route('admin.tenants.modules.edit', $tenant))
            ->assertInertia(fn ($page) => $page->where("modules.{$last}.active", true)->where("modules.{$last}.missing", ['Mensajes seguidos']));
    } finally {
        DB::connection('pgsql_owner')->table('modulos.modulos_activos')->where('modulo', 'prueba')->delete();
        DB::connection('pgsql_owner')->table('modulos.catalogo_modulos')->where('clave', 'prueba')->delete();
    }
});

it('keeps saving agents and shows a notice when n8n is unreachable', function () {
    $tenant = Tenant::factory()->create();
    config(['database.connections.modulos.port' => 1]);
    DB::purge('modulos');

    $this->actingAs(superadmin())
        ->get(route('admin.tenants.modules.edit', $tenant))
        ->assertInertia(fn ($page) => $page->where('modules', null));

    $this->put(route('admin.tenants.modules.update', $tenant), modulesPayload(true))->assertRedirect();
    $this->post(route('admin.agents.store'), [
        'tenant_id' => $tenant->id, 'name' => 'Agente', 'workflow_id' => 'AgenteX01', 'status' => 'active', 'phone_numbers' => [['phone_number_id' => '900']],
    ])->assertSessionHasNoErrors();

    expect(Agent::on(TenantContext::ADMIN_CONNECTION)->where('workflow_id', 'AgenteX01')->exists())->toBeTrue();
});

it('isolates tenants in the database itself', function () {
    [$a, $b] = Tenant::factory()->count(2)->create()->all();
    $store = app(ModuleStore::class);
    $store->save($a, []);
    $store->save($b, []);

    $visible = DB::connection(ModuleStore::CONNECTION)->transaction(function ($db) use ($a) {
        $db->select("SELECT set_config('app.empresa_id', ?, true)", [(string) $a->id]);

        return $db->table('modulos.empresas')->pluck('id')->all();
    });

    expect($visible)->toBe([$a->id])
        ->and(DB::connection(ModuleStore::CONNECTION)->table('modulos.empresas')->count())->toBe(0);
});
