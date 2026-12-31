<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Leads\Models\Lead;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Enums\TenantRole;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    DB::connection('pgsql_owner')->statement('TRUNCATE modulos.empresas CASCADE');
    Cache::flush();
    Storage::fake('public');

    $this->tenant = Tenant::factory()->create();
    $this->agent = agentFor($this->tenant, '111');
    $this->admin = tenantUser($this->tenant);
});

function turnOn(Tenant $tenant, string ...$modules): void
{
    app(ModuleStore::class)->save($tenant, array_fill_keys($modules, ['active' => true, 'config' => []]));
}

/** @return array<string, mixed> */
function productPayload(array $overrides = []): array
{
    return [...['codigo' => 'REM-AZ-M', 'nombre' => 'Remera básica', 'variante' => 'Azul M', 'categoria' => 'Ropa', 'descripcion' => '', 'precio' => '85000', 'stock' => '12', 'activo' => '1'], ...$overrides];
}

function products(): array
{
    return DB::connection('pgsql_owner')->table('modulos.productos')->orderBy('codigo')->get()->map(fn ($p) => (array) $p)->all();
}

function csv(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('catalogo.csv', $contents);
}

it('hides the catalogue and the data to ask for until Mister Co. turns the module on', function () {
    $this->actingAs($this->admin)->get(route('catalog.index'))->assertNotFound();
    $this->get(route('lead-fields.index'))->assertNotFound();
    $this->post(route('catalog.store'), productPayload())->assertNotFound();
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.can.manageCatalog', false)->where('auth.can.manageLeadFields', false));

    turnOn($this->tenant, 'catalogo');

    $this->get(route('catalog.index'))->assertOk()->assertInertia(fn ($page) => $page->component('catalog/index')->where('products', []));
    $this->get(route('lead-fields.index'))->assertNotFound();
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.can.manageCatalog', true)->where('auth.can.manageLeadFields', false));
});

it('is only for the administrators of the tenant', function () {
    turnOn($this->tenant, 'catalogo', 'calificacion');

    $this->actingAs(tenantUser($this->tenant, TenantRole::Viewer))->get(route('catalog.index'))->assertForbidden();
    $this->post(route('catalog.store'), productPayload())->assertForbidden();
    $this->get(route('lead-fields.index'))->assertForbidden();
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.can.manageCatalog', false));
});

it('adds a product with its photo, and from then on the agent has a catalogue', function () {
    turnOn($this->tenant, 'catalogo');
    expect(agentModules('111')['modulos'])->toBe([]);

    $this->actingAs($this->admin)
        ->post(route('catalog.store'), productPayload(['imagen' => UploadedFile::fake()->image('remera.jpg')]))
        ->assertSessionHasNoErrors();

    $product = products()[0];
    expect($product)->toMatchArray(['empresa_id' => $this->tenant->id, 'codigo' => 'REM-AZ-M', 'nombre' => 'Remera básica', 'precio' => '85000.00', 'stock' => 12, 'activo' => true])
        ->and($product['imagen_url'])->toStartWith(Storage::disk('public')->url("catalogo/{$this->tenant->id}/"))
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1)
        ->and(agentModules('111')['modulos'])->toHaveKey('catalogo');

    $this->post(route('catalog.store'), productPayload(['codigo' => 'rem-az-m']))->assertSessionHasErrors('codigo');
    $this->post(route('catalog.store'), productPayload(['codigo' => 'X', 'imagen' => UploadedFile::fake()->create('virus.exe', 10)]))->assertSessionHasErrors('imagen');
});

it('updates and deletes a product, with its files', function () {
    turnOn($this->tenant, 'catalogo');
    $this->actingAs($this->admin)->post(route('catalog.store'), productPayload(['imagen' => UploadedFile::fake()->image('a.png')]));
    $id = products()[0]['id'];

    $this->post(route('catalog.update', $id), productPayload(['precio' => '', 'stock' => '', 'activo' => '0', 'quitar_imagen' => '1', 'archivo' => UploadedFile::fake()->create('ficha.pdf', 20, 'application/pdf')]))
        ->assertSessionHasNoErrors();

    expect(products()[0])->toMatchArray(['precio' => null, 'stock' => null, 'activo' => false, 'imagen_url' => null])
        ->and(products()[0]['archivo_url'])->toEndWith('.pdf')
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);

    $this->delete(route('catalog.destroy', $id))->assertSessionHasNoErrors();
    expect(products())->toBe([])->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('never shows or touches the products of another tenant', function () {
    $other = Tenant::factory()->create();
    turnOn($this->tenant, 'catalogo');
    turnOn($other, 'catalogo');
    $this->actingAs(tenantUser($other))->post(route('catalog.store'), productPayload(['nombre' => 'Ajeno']));
    $foreign = products()[0]['id'];

    $this->actingAs($this->admin)->get(route('catalog.index'))->assertInertia(fn ($page) => $page->where('products', []));
    $this->post(route('catalog.update', $foreign), productPayload(['nombre' => 'Robado']))->assertNotFound();
    $this->delete(route('catalog.destroy', $foreign))->assertNotFound();
    $this->post(route('catalog.store'), productPayload())->assertSessionHasNoErrors();   // the same code, in its own tenant

    expect(array_column(products(), 'nombre'))->toEqualCanonicalizing(['Ajeno', 'Remera básica']);
});

it('imports a spreadsheet: creates, updates by code and reports the rows it could not read', function () {
    turnOn($this->tenant, 'catalogo');
    $this->actingAs($this->admin)->post(route('catalog.store'), productPayload(['codigo' => 'VIEJO', 'nombre' => 'Fuera de la planilla']));
    $this->post(route('catalog.store'), productPayload(['descripcion' => 'Se conserva']));

    $file = "Código;Producto;Talle;Rubro;Precio;Stock\n"
        ."REM-AZ-M;Remera básica;Azul M;Ropa;Gs. 90.000;8\n"
        .";Gorra;;Accesorios;40000;\n"
        ."CAM-1;Campera;;Ropa;1.234,50;3\n"
        ."MAL-1;Sin precio válido;;Ropa;consultar;1\n"
        .";;;;;5\n";

    $this->post(route('catalog.import'), ['file' => csv($file), 'retire_missing' => '1'])
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('productImport.created', 2)->assertInertiaFlash('productImport.updated', 1)
        ->assertInertiaFlash('productImport.retired', 1)->assertInertiaFlash('productImport.skipped', 2)
        ->assertInertiaFlash('productImport.details.0.line', 5);

    $rows = collect(products())->keyBy('codigo');
    expect($rows['REM-AZ-M'])->toMatchArray(['precio' => '90000.00', 'stock' => 8, 'descripcion' => 'Se conserva'])
        ->and($rows['GORRA'])->toMatchArray(['nombre' => 'Gorra', 'precio' => '40000.00', 'stock' => null, 'categoria' => 'Accesorios'])
        ->and($rows['CAM-1']['precio'])->toBe('1234.50')
        ->and($rows['VIEJO']['activo'])->toBeFalse()
        ->and($rows)->toHaveCount(4);

    $this->post(route('catalog.import'), ['file' => csv("precio,stock\n1,2\n")])->assertSessionHasErrors('file');
});

it('defines what the agent asks for, with a key that never changes', function () {
    turnOn($this->tenant, 'calificacion');
    $field = ['etiqueta' => 'Tipo de cliente', 'tipo' => 'opcion', 'opciones' => "Mayorista\nMinorista\n\nMayorista", 'obligatorio' => '1', 'ayuda' => '', 'orden' => '1', 'activo' => '1'];

    $this->actingAs($this->admin)->post(route('lead-fields.store'), $field)->assertSessionHasNoErrors();
    $this->post(route('lead-fields.store'), [...$field, 'opciones' => 'Solo una'])->assertSessionHasErrors('opciones');
    $this->post(route('lead-fields.store'), [...$field, 'etiqueta' => '¿Tipo de cliente?', 'tipo' => 'texto'])->assertSessionHasNoErrors();
    $this->put(route('lead-fields.update', 'tipo_de_cliente'), [...$field, 'etiqueta' => 'Clase de cliente', 'obligatorio' => '0'])->assertSessionHasNoErrors();
    $this->put(route('lead-fields.update', 'no_existe'), $field)->assertNotFound();

    $this->get(route('lead-fields.index'))->assertInertia(fn ($page) => $page->component('lead-fields/index')
        ->where('fields.0.clave', 'tipo_de_cliente')->where('fields.0.etiqueta', 'Clase de cliente')->where('fields.0.opciones', ['Mayorista', 'Minorista'])
        ->where('fields.0.obligatorio', false)->where('fields.1.clave', 'tipo_de_cliente_2'));
    expect(agentModules('111')['modulos'])->toHaveKey('calificacion');

    $this->delete(route('lead-fields.destroy', 'tipo_de_cliente_2'))->assertSessionHasNoErrors();
    expect(DB::connection('pgsql_owner')->table('modulos.campos')->pluck('clave')->all())->toBe(['tipo_de_cliente']);
});

it('shows on the lead what the agent saved and the ad the contact came from', function () {
    turnOn($this->tenant, 'calificacion');
    $this->actingAs($this->admin)->post(route('lead-fields.store'), ['etiqueta' => 'Tipo de cliente', 'tipo' => 'opcion', 'opciones' => "Mayorista\nMinorista", 'obligatorio' => '1', 'orden' => '1', 'activo' => '1']);
    n8nMessage('111', '595991837183', 'human', 'Hola');
    $owner = DB::connection('pgsql_owner');
    $owner->statement("SELECT modulos.recibir('111', '595991837183', 'w1', 'text', 'Hola', NULL, '{\"source_type\":\"ad\",\"headline\":\"Promo mayoristas\",\"source_url\":\"https://fb.me/x\"}')");
    $owner->statement("SELECT modulos.accion('111', '595991837183', 'guardar_datos', '{\"tipo_de_cliente\":\"mayorista\"}')");

    $this->get(route('leads.index'));
    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', '595991837183')->firstOrFail();

    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page
        ->where('profile.fields', [['label' => 'Tipo de cliente', 'value' => 'Mayorista']])
        ->where('profile.origin', ['type' => 'Anuncio', 'title' => 'Promo mayoristas', 'url' => 'https://fb.me/x']));
});

it('lets the superadmin load what the shared agent knows of a business', function () {
    $agent = Agent::factory()->for($this->tenant)->withNumber('300')->create(['workflow_id' => ModuleStore::SHARED_WORKFLOW]);
    $data = ['negocio' => 'Panadería Ana', 'info_negocio' => 'Abrimos de 7 a 20.', 'email_derivacion' => 'ana@ejemplo.com', 'whatsapp_derivacion' => '', 'instrucciones' => 'Tratar de usted.'];

    $this->actingAs($this->admin)->get(route('admin.agents.business.edit', $agent))->assertForbidden();
    $this->actingAs(superadmin())->put(route('admin.agents.business.update', $agent), $data)->assertSessionHasNoErrors();

    expect(agentModules('300')['datos'])->toBe(['negocio' => 'Panadería Ana', 'info_negocio' => 'Abrimos de 7 a 20.', 'instrucciones' => 'Tratar de usted.', 'email_derivacion' => 'ana@ejemplo.com']);

    $this->put(route('admin.agents.business.update', $agent), [...$data, 'instrucciones' => '', 'email_derivacion' => 'mal'])->assertSessionHasErrors('email_derivacion');
    $this->put(route('admin.agents.business.update', $agent), [...$data, 'instrucciones' => ''])->assertSessionHasNoErrors();
    $this->get(route('admin.agents.business.edit', $agent))->assertInertia(fn ($page) => $page->where('shared', true)->where('data.negocio', 'Panadería Ana')->missing('data.instrucciones'));

    // An agent with its own workflow only takes the instructions.
    $this->put(route('admin.agents.business.update', $this->agent), ['negocio' => 'No se guarda', 'instrucciones' => 'Solo esto.'])->assertSessionHasNoErrors();
    expect(agentModules('111')['datos'])->toBe(['instrucciones' => 'Solo esto.']);
});

it('lists the orders the agent took, only of the agents the user can see', function () {
    $owner = DB::connection('pgsql_owner');
    $other = agentFor($this->tenant, '222', 'Otro agente');
    turnOn($this->tenant, 'pedidos');
    n8nMessage('111', '595991837183', 'human', 'Quiero dos');
    n8nContact('111', '595991837183', 'Boris');

    foreach (['111' => '595991837183', '222' => '595981000111'] as $number => $phone) {
        $owner->statement("SELECT modulos.recibir('{$number}', '{$phone}', 'a{$number}', 'text', 'quiero')");
        $owner->statement("SELECT modulos.accion('{$number}', '{$phone}', 'armar_pedido', '{\"items\":[{\"descripcion\":\"Torta de chocolate\",\"cantidad\":2}],\"notas\":\"Para el sábado\"}')");
        $owner->statement("UPDATE modulos.pedidos SET actualizado = now() - interval '1 minute' WHERE telefono = '{$phone}'");
        $owner->statement("SELECT modulos.recibir('{$number}', '{$phone}', 'b{$number}', 'text', 'sí')");
        $owner->statement("SELECT modulos.accion('{$number}', '{$phone}', 'confirmar_pedido', '{}')");
    }
    $owner->statement("SELECT modulos.accion('111', '595000000000', 'armar_pedido', '{\"items\":[{\"descripcion\":\"Sin confirmar\"}]}')");

    $this->actingAs($this->admin)->get(route('orders.index'))->assertInertia(fn ($page) => $page->component('orders/index')
        ->where('label', 'pedido')->has('orders.data', 2)
        ->where('orders.data.1.number', 1)->where('orders.data.1.contact', 'Boris')->where('orders.data.1.items.0.description', 'Torta de chocolate')
        ->where('orders.data.1.items.0.quantity', 2)->where('orders.data.1.notes', 'Para el sábado')->whereNot('orders.data.1.lead_id', null));
    $this->get(route('orders.index', ['status' => 'borrador']))->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.number', null));
    $this->get(route('dashboard'))->assertInertia(fn ($page) => $page->where('auth.can.viewOrders', true));

    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', '595991837183')->firstOrFail();
    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page->where('orders.label', 'pedido')->has('orders.rows', 1)->where('orders.rows.0.number', 1));

    $this->actingAs(viewerOf($this->tenant, [$other]))->get(route('orders.index'))
        ->assertInertia(fn ($page) => $page->has('orders.data', 1)->where('orders.data.0.number', 2));
    $this->actingAs(tenantUser(Tenant::factory()->create()))->get(route('orders.index'))->assertNotFound();
});

it('loads sellers, rules and topics, and the agent assigns by them', function () {
    $owner = DB::connection('pgsql_owner');
    turnOn($this->tenant, 'reparto', 'temas');
    $seller = ['nombre' => 'Ana', 'email' => 'ana@ejemplo.com', 'whatsapp' => '+595 981 000 001', 'con_horario' => '0', 'activo' => '1'];

    $this->actingAs($this->admin)->post(route('sellers.store'), $seller)->assertSessionHasNoErrors();
    $this->post(route('sellers.store'), [...$seller, 'nombre' => 'Beto', 'email' => '', 'whatsapp' => ''])->assertSessionHasErrors('email');
    $this->post(route('sellers.store'), [...$seller, 'nombre' => 'Beto', 'con_horario' => '1', 'dias' => ['1', '5'], 'desde' => '18:00', 'hasta' => '09:00'])->assertSessionHasErrors('hasta');
    $this->post(route('sellers.store'), [...$seller, 'nombre' => 'Beto', 'con_horario' => '1', 'dias' => ['5', '1'], 'desde' => '09:00', 'hasta' => '18:00'])->assertSessionHasNoErrors();
    $this->post(route('topics.store'), ['nombre' => 'Reclamos', 'descripcion' => 'Quejas', 'email' => 'soporte@ejemplo.com', 'orden' => '1', 'activo' => '1'])->assertSessionHasNoErrors();

    [$ana, $beto] = $owner->table('modulos.vendedores')->orderBy('id')->pluck('id')->all();
    $rule = ['nombre' => 'Reclamos a Beto', 'orden' => '1', 'tema' => 'reclamos', 'pais' => '', 'campo' => '', 'valores' => '', 'vendedores' => [$beto, 999999], 'activo' => '1'];
    $this->post(route('routing-rules.store'), [...$rule, 'vendedores' => []])->assertSessionHasErrors('vendedores');
    $this->post(route('routing-rules.store'), $rule)->assertSessionHasNoErrors();

    $this->get(route('sellers.index'))->assertInertia(fn ($page) => $page->component('sellers/index')
        ->where('sellers.0.whatsapp', '595981000001')->where('sellers.0.horario', null)
        ->where('sellers.1.horario', ['dias' => [1, 5], 'desde' => '09:00', 'hasta' => '18:00'])
        ->where('rules.0.vendedores', [$beto])->where('topics', [['value' => 'reclamos', 'label' => 'Reclamos']]));
    $this->get(route('topics.index'))->assertInertia(fn ($page) => $page->where('topics.0.clave', 'reclamos')->where('withRouting', true));
    expect(agentModules('111')['modulos'])->toHaveKeys(['reparto', 'temas']);

    // The agent hands over a conversation: n8n assigns it and the lead shows it.
    n8nMessage('111', '595991837183', 'human', 'Quiero hablar con alguien');
    $to = json_decode($owner->scalar("SELECT modulos.derivar_a('111', '595991837183', 'Consulta de precios')"), true);
    expect($to['vendedor']['nombre'])->toBe('Ana')->and($to['email'])->toBe('ana@ejemplo.com');

    $this->get(route('leads.index'));
    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', '595991837183')->firstOrFail();
    $this->get(route('leads.show', $lead))->assertInertia(fn ($page) => $page->where('seller.name', 'Ana'));

    // Deleting cleans up what pointed at it.
    $this->delete(route('sellers.destroy', $beto))->assertSessionHasNoErrors();
    expect(json_decode($owner->table('modulos.reglas_reparto')->value('vendedores')))->toBe([]);
    $this->delete(route('topics.destroy', 'reclamos'))->assertSessionHasNoErrors();
    expect($owner->table('modulos.reglas_reparto')->count())->toBe(0);

    $other = Tenant::factory()->create();
    turnOn($other, 'reparto');
    $this->actingAs(tenantUser($other))->put(route('sellers.update', $ana), $seller)->assertNotFound();
    $this->get(route('sellers.index'))->assertInertia(fn ($page) => $page->where('sellers', []));
});

it('accepts an optional text setting left empty', function () {
    $payload = ['modules' => ['reparto' => ['active' => '1', 'config' => ['conserva_dias' => '30', 'plantilla' => '', 'idioma' => 'es']]]];
    foreach (DB::connection('pgsql_owner')->table('modulos.catalogo_modulos')->where('disponible', true)->where('clave', '!=', 'reparto')->get() as $module) {
        $payload['modules'][$module->clave] = ['active' => '0', 'config' => array_column(json_decode($module->campos, true), 'defecto', 'clave')];
    }

    $this->actingAs(superadmin())->put(route('admin.tenants.modules.update', $this->tenant), $payload)->assertSessionHasNoErrors();

    expect(json_decode(DB::connection('pgsql_owner')->table('modulos.modulos_activos')->where('modulo', 'reparto')->value('config'), true))
        ->toBe(['idioma' => 'es', 'plantilla' => '', 'conserva_dias' => 30]);
});

it('defines the follow-up steps and imports past purchases for the repurchase reminders', function () {
    $owner = DB::connection('pgsql_owner');
    turnOn($this->tenant, 'seguimiento', 'recompra', 'crm');
    $step = ['orden' => '1', 'cantidad' => '2', 'unidad' => 'dias', 'mensaje' => '¿Seguís interesado?', 'plantilla' => 'seguimiento_1', 'idioma' => '', 'activo' => '1'];

    $this->actingAs($this->admin)->post(route('follow-ups.store'), $step)->assertSessionHasNoErrors();
    $this->post(route('follow-ups.store'), [...$step, 'orden' => '2', 'cantidad' => '30', 'unidad' => 'minutos', 'plantilla' => 'Con Mayúsculas'])->assertSessionHasErrors('plantilla');
    $this->post(route('follow-ups.store'), [...$step, 'orden' => '2', 'cantidad' => '30', 'unidad' => 'minutos', 'plantilla' => ''])->assertSessionHasNoErrors();
    $this->get(route('follow-ups.index'))->assertInertia(fn ($page) => $page->component('follow-ups/index')
        ->where('steps.0.horas', 48)->where('steps.0.idioma', 'es')->where('steps.1.horas', 0.5)->where('steps.1.plantilla', ''));
    expect(agentModules('111')['modulos'])->toHaveKey('seguimiento');

    // In the tenant's time zone, as the due date below: after 21:00 in Paraguay, UTC is already tomorrow.
    $old = now($this->tenant->timezone)->subDays(25)->format('d/m/Y');
    $file = "Teléfono;Fecha;Monto;Detalle\n+595 991 837 183;{$old};210.000;Remeras\n595981000111;2026-01-10;;\n123;{$old};1;\n595981000222;mañana;1;\n";
    $this->post(route('repurchases.import'), ['agent_id' => $this->agent->id, 'file' => csv($file)])
        ->assertSessionHasNoErrors()->assertInertiaFlash('purchaseImport.created', 2)->assertInertiaFlash('purchaseImport.skipped', 2);
    $this->post(route('repurchases.import'), ['agent_id' => $this->agent->id, 'file' => csv($file)])->assertInertiaFlash('purchaseImport.created', 0)->assertInertiaFlash('purchaseImport.existing', 2);

    expect($owner->table('modulos.compras')->orderBy('telefono')->get()->map(fn ($c) => [$c->phone_number_id, $c->telefono, $c->monto, $c->detalle, $c->origen])->all())
        ->toBe([['111', '595981000111', null, '', 'importado'], ['111', '595991837183', '210000.00', 'Remeras', 'importado']]);

    // A sale marked on the lead is a purchase too, and resets the date.
    n8nMessage('111', '595981000111', 'human', 'Hola');
    $this->get(route('leads.index'));
    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', '595981000111')->firstOrFail();
    $this->post(route('leads.sale', $lead), ['amount' => '50000', 'note' => 'Gorras'])->assertSessionHasNoErrors();
    expect($owner->table('modulos.compras')->where('origen', 'venta')->get(['telefono', 'monto', 'detalle'])->map(fn ($c) => (array) $c)->all())
        ->toBe([['telefono' => '595981000111', 'monto' => '50000.00', 'detalle' => 'Gorras']]);

    $this->get(route('repurchases.index'))->assertInertia(fn ($page) => $page->component('repurchases/index')
        ->has('upcoming', 1)->where('upcoming.0.detail', 'Remeras')->where('upcoming.0.due', now($this->tenant->timezone)->subDays(25)->addDays(30)->toDateString()));
});

it('saves a yes or no setting of a module', function () {
    $payload = ['modules' => []];
    foreach (DB::connection('pgsql_owner')->table('modulos.catalogo_modulos')->where('disponible', true)->get() as $module) {
        $payload['modules'][$module->clave] = ['active' => '0', 'config' => array_map(fn ($v) => is_bool($v) ? ($v ? '1' : '0') : $v, array_column(json_decode($module->campos, true), 'defecto', 'clave'))];
    }
    $payload['modules']['recompra'] = ['active' => '1', 'config' => ['dias' => '45', 'avisar_vendedor' => '0', 'plantilla_cliente' => '', 'idioma' => 'es']];

    $this->actingAs(superadmin())->put(route('admin.tenants.modules.update', $this->tenant), $payload)->assertSessionHasNoErrors();

    expect(agentModules('111')['modulos']['recompra'])->toMatchArray(['dias' => 45, 'avisar_vendedor' => false, 'plantilla_cliente' => '']);
});
