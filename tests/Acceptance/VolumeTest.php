<?php

/*
 * How the portal answers once an agent has months of 300 new contacts a day.
 * Not part of the usual run: it fills the test database with that volume
 * (plus other tenants' conversations in the same n8n table) and writes down
 * how long each screen takes.
 *
 *   VOLUMEN=27000 VOLUMEN_SALIDA=/tmp/volumen.json ./vendor/bin/pest tests/Acceptance/VolumeTest.php
 */

use App\Domain\Leads\Models\Lead;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

it('measures the main screens with months of contacts', function () {
    $contacts = (int) getenv('VOLUMEN');
    if ($contacts < 1) {
        $this->markTestSkipped('Medición de volumen: correr con VOLUMEN=<contactos>.');
    }

    $tenant = Tenant::factory()->create();
    $agent = agentFor($tenant, '111');
    $admin = tenantUser($tenant);
    app(ModuleStore::class)->save($tenant, array_fill_keys(['crm', 'tablero', 'calificacion', 'pedidos', 'reparto'], ['active' => true, 'config' => []]));

    // Six messages per contact over the last 90 days; one in ten handed over. Three times as many from other tenants' numbers.
    $n8n = DB::connection('agentes');
    foreach (['111' => $contacts, '900' => $contacts, '901' => $contacts, '902' => $contacts] as $number => $count) {
        $n8n->statement("
            INSERT INTO n8n_chat_histories (session_id, message, creado)
            SELECT '{$number}:5959' || lpad(c::text, 8, '0'),
                   jsonb_build_object('type', CASE WHEN m % 2 = 1 THEN 'human' ELSE 'ai' END, 'content',
                       CASE WHEN m = 6 AND c % 10 = 0 THEN E'Te paso con el equipo.\n##DERIVAR## Quiere un presupuesto' ELSE 'Mensaje ' || m || ' de la conversación, con el texto de una consulta corriente.' END),
                   now() - make_interval(mins => (({$count} - c) * 129600.0 / {$count})::int) + make_interval(secs => m * 20)
              FROM generate_series(1, {$count}) c, generate_series(1, 6) m
        ");
    }
    $n8n->statement("INSERT INTO contactos (phone_number_id, telefono, nombre) SELECT '111', '5959' || lpad(c::text, 8, '0'), 'Persona ' || c FROM generate_series(1, {$contacts}) c");
    $n8n->statement("INSERT INTO eventos (workflow_id, phone_number_id, telefono, tipo, datos, creado)
        SELECT 'A', '111', '5959' || lpad(c::text, 8, '0'), 'calificado', '{}', now() - make_interval(mins => (({$contacts} - c) * 129600.0 / {$contacts})::int) FROM generate_series(1, {$contacts}) c WHERE c % 3 = 0");
    $n8n->statement('ANALYZE n8n_chat_histories');

    $times = ['contactos' => $contacts, 'mensajes_en_la_tabla' => $contacts * 24];
    $measure = function (string $name, callable $request) use (&$times): void {
        $start = microtime(true);
        $request()->assertOk();
        $times[$name] = round(microtime(true) - $start, 2);
    };

    $this->actingAs($admin);
    $measure('leads_primera_vez', fn () => $this->get(route('leads.index')));

    // The first views also apply the agent's old events to the leads, 2000 at a time. Once caught up, the usual cost:
    $views = 1;
    while (DB::connection(TenantContext::ADMIN_CONNECTION)->table('agents')->where('id', $agent->id)->value('crm_event_cursor') < DB::connection('agentes')->table('eventos')->max('id')) {
        $this->get(route('leads.index'))->assertOk();
        $views++;
    }
    $times['vistas_hasta_ponerse_al_dia'] = $views;
    $measure('leads', fn () => $this->get(route('leads.index')));
    n8nMessage('111', '595900000001', 'human', 'Vuelvo a escribir');
    n8nMessage('111', '595999999999', 'human', 'Soy nueva');
    $measure('leads_con_dos_mensajes_nuevos', fn () => $this->get(route('leads.index')));
    $measure('leads_buscando', fn () => $this->get(route('leads.index', ['q' => 'Persona 12345'])));
    $measure('inicio_con_tablero', fn () => $this->get(route('dashboard')));
    $lead = Lead::on(TenantContext::ADMIN_CONNECTION)->where('telefono', '595900000001')->firstOrFail();
    $measure('ficha_de_un_lead', fn () => $this->get(route('leads.show', $lead)));
    $measure('pedidos', fn () => $this->get(route('orders.index')));

    $times['leads_en_el_portal'] = Lead::on(TenantContext::ADMIN_CONNECTION)->count();
    $times['leads_calificados'] = Lead::on(TenantContext::ADMIN_CONNECTION)->whereHas('stage', fn ($q) => $q->where('name', 'Calificado'))->count();
    file_put_contents((string) (getenv('VOLUMEN_SALIDA') ?: storage_path('logs/volumen.json')), json_encode($times, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

    expect($times['leads_en_el_portal'])->toBe($contacts + 1)->and($times['leads_calificados'])->toBe(intdiv($contacts, 3));
});
