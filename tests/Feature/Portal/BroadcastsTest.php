<?php

use App\Domain\Agents\Models\Agent;
use App\Domain\Broadcasts\Models\Broadcast;
use App\Domain\Broadcasts\Models\BroadcastRecipient;
use App\Domain\Broadcasts\Models\WhatsappTemplate;
use App\Domain\Broadcasts\Support\SentimentClassifier;
use App\Domain\Leads\Models\Lead;
use App\Domain\Leads\Models\LeadStage;
use App\Domain\Leads\Models\LeadStageChange;
use App\Domain\Leads\Models\LeadTag;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

const PID = '111000111';

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->agent = agentFor($this->tenant, PID);
    $this->admin = tenantUser($this->tenant);
    $this->other = Tenant::factory()->create();
    $this->otherAgent = agentFor($this->other, '222000222', 'Otro');
    $this->otherAdmin = tenantUser($this->other);
    $this->viewer = viewerOf($this->tenant, [$this->agent], ['can_manage_leads' => false]);
    $this->broadcaster = viewerOf($this->tenant, [$this->agent], ['can_manage_broadcasts' => true]);

    (new Agent)->setConnection(TenantContext::ADMIN_CONNECTION)->newQuery()->whereKey($this->agent->id)
        ->update(['waba_id' => '900100', 'meta_token' => encrypt('token-de-prueba', false)]);

    Http::preventStrayRequests();
});

/**
 * A lead of the test agent, created like the team would (manual).
 *
 * @param  list<string>  $tags
 */
function leadWith(Tenant $tenant, Agent $agent, string $telefono, ?string $name = null, array $tags = []): Lead
{
    return asTenant($tenant, function () use ($agent, $telefono, $name, $tags): Lead {
        $lead = (new Lead)->forceFill(['agent_id' => $agent->id, 'telefono' => $telefono, 'name' => $name, 'source' => 'manual']);
        $lead->save();
        $lead->tags()->syncWithPivotValues(LeadTag::idsFor($tags), ['tenant_id' => $lead->tenant_id]);

        return $lead;
    });
}

function approvedTemplate(Tenant $tenant, Agent $agent, string $body = 'Hola {{1}}, tenemos una promo para vos.'): WhatsappTemplate
{
    return asTenant($tenant, fn () => WhatsappTemplate::query()->create([
        'agent_id' => $agent->id, 'meta_id' => '555', 'name' => 'promo', 'language' => 'es', 'category' => 'MARKETING',
        'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => $body]],
    ]));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function broadcastPayload(Agent $agent, WhatsappTemplate $template, int $expected, array $overrides = []): array
{
    return [
        'agent_id' => $agent->id, 'template_id' => $template->id, 'phone_number_id' => PID, 'name' => 'Promo de prueba',
        'tags' => [], 'match' => 'any', 'exclude' => [],
        'header_variables' => [], 'body_variables' => [['source' => 'first_name', 'value' => 'cliente']],
        'media_url' => null, 'expected' => $expected, ...$overrides,
    ];
}

function fakeMetaSend(): void
{
    $n = 0;
    Http::fake(['graph.facebook.com/*/'.PID.'/messages' => function () use (&$n) {
        return Http::response(['messages' => [['id' => 'wamid.TEST'.(++$n)]]]);
    }]);
}

function messageStatus(string $wamid, string $status, ?array $error = null): void
{
    DB::connection('agentes')->table('estados_mensaje')->insert([
        'wamid' => $wamid, 'estado' => $status, 'phone_number_id' => PID, 'telefono' => '0',
        'momento' => now()->toIso8601String(), 'error' => $error === null ? null : json_encode($error),
    ]);
}

// ---------------------------------------------------------------- leads

it('creates a lead by hand with a normalized WhatsApp number and tags', function () {
    $this->actingAs($this->admin)
        ->post('/leads', ['agent_id' => $this->agent->id, 'telefono' => '0981 123 456', 'name' => 'Ana', 'tags' => ['VIP', 'vip', 'Asunción']])
        ->assertRedirect();

    $lead = asTenant($this->tenant, fn () => Lead::query()->with('tags')->sole());
    expect($lead->telefono)->toBe('595981123456')
        ->and($lead->contact_phone)->toBe('+595 981 123 456')
        ->and($lead->source)->toBe('manual')
        ->and($lead->lead_stage_id)->not->toBeNull()
        ->and($lead->tags->pluck('name')->all())->toBe(['Asunción', 'VIP']);

    $this->post('/leads', ['agent_id' => $this->agent->id, 'telefono' => '123'])->assertSessionHasErrors('telefono');
});

it('filters leads by tag and tags or deletes them in bulk', function () {
    $a = leadWith($this->tenant, $this->agent, '595981000001', 'Ana', ['VIP']);
    $b = leadWith($this->tenant, $this->agent, '595981000002', 'Beto');
    $c = leadWith($this->tenant, $this->agent, '595981000003', 'Caro');
    $vip = asTenant($this->tenant, fn () => LeadTag::query()->sole());

    $this->actingAs($this->admin)->get('/leads?tag='.$vip->id)
        ->assertInertia(fn (Assert $page) => $page->where('leads.total', 1)->where('leads.data.0.name', 'Ana')->where('tags.0.count', 1));

    $this->post('/leads/bulk', ['action' => 'add_tag', 'tag' => 'Frío', 'ids' => [$b->id, $c->id]])->assertRedirect();
    expect(asTenant($this->tenant, fn () => $b->tags()->pluck('name')->all()))->toBe(['Frío']);

    $frio = asTenant($this->tenant, fn () => LeadTag::query()->where('name', 'Frío')->sole());
    $this->post('/leads/bulk', ['action' => 'delete', 'all' => true, 'filters' => ['tag' => $frio->id]])->assertRedirect();

    expect(asTenant($this->tenant, fn () => Lead::query()->pluck('name')->all()))->toBe(['Ana'])
        ->and($a->fresh())->not->toBeNull();
});

it('moves leads to another funnel stage in bulk and writes it in their history', function () {
    foreach (['595981000001' => 'Ana', '595981000002' => 'Beto', '595981000003' => 'Caro'] as $telefono => $name) {
        $this->actingAs($this->admin)->post('/leads', ['agent_id' => $this->agent->id, 'telefono' => $telefono, 'name' => $name])->assertRedirect();
    }
    $this->actingAs($this->otherAdmin)->post('/leads', ['agent_id' => $this->otherAgent->id, 'telefono' => '595981000009'])->assertRedirect()->assertSessionHasNoErrors();
    [$ana, $beto, $caro] = asTenant($this->tenant, fn () => Lead::query()->orderBy('telefono')->get()->all());
    $stages = asTenant($this->tenant, fn () => LeadStage::query()->where('agent_id', $this->agent->id)->orderBy('position')->get());
    $foreign = asTenant($this->other, fn () => LeadStage::query()->orderBy('position')->firstOrFail());
    $changes = fn () => asTenant($this->tenant, fn () => LeadStageChange::query()->orderBy('id')->get(['lead_id', 'from_stage', 'to_stage', 'author'])->toArray());

    $this->actingAs($this->admin)->post('/leads/bulk', ['action' => 'move_stage', 'ids' => [$ana->id, $beto->id]])->assertSessionHasErrors('stage');
    $this->post('/leads/bulk', ['action' => 'move_stage', 'stage' => $foreign->id, 'ids' => [$ana->id]])->assertSessionHasErrors('stage');
    $this->post('/leads/bulk', ['action' => 'move_stage', 'stage' => $stages[1]->id, 'ids' => [$ana->id, $beto->id]])
        ->assertRedirect()->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', '2 leads pasaron a Contactado.');

    expect($ana->fresh()->lead_stage_id)->toBe($stages[1]->id)
        ->and($beto->fresh()->lead_stage_id)->toBe($stages[1]->id)
        ->and($caro->fresh()->lead_stage_id)->toBe($stages[0]->id)
        ->and($changes())->toBe([
            ['lead_id' => $ana->id, 'from_stage' => 'Nuevo', 'to_stage' => 'Contactado', 'author' => $this->admin->name],
            ['lead_id' => $beto->id, 'from_stage' => 'Nuevo', 'to_stage' => 'Contactado', 'author' => $this->admin->name],
        ]);

    // Every lead of the list: only the one that was somewhere else moves.
    $this->post('/leads/bulk', ['action' => 'move_stage', 'stage' => $stages[1]->id, 'all' => true])
        ->assertInertiaFlash('toast.message', '1 leads pasaron a Contactado. Los otros 2 ya estaban ahí o son de otro agente.');
    expect($caro->fresh()->lead_stage_id)->toBe($stages[1]->id)->and($changes())->toHaveCount(3);

    $this->actingAs($this->viewer)->post('/leads/bulk', ['action' => 'move_stage', 'stage' => $stages[0]->id, 'ids' => [$ana->id]])->assertForbidden();
    expect($ana->fresh()->lead_stage_id)->toBe($stages[1]->id)
        ->and(asTenant($this->other, fn () => Lead::query()->sole()->lead_stage_id))->toBe($foreign->id);
});

it('brings a deleted lead back when the contact writes again', function () {
    n8nMessage(PID, '595981000009', 'human', 'Hola', now()->subDay()->toIso8601String());
    $this->actingAs($this->admin)->get('/leads')->assertInertia(fn (Assert $page) => $page->where('leads.total', 1));

    $lead = asTenant($this->tenant, fn () => Lead::query()->sole());
    $this->delete('/leads/'.$lead->id)->assertRedirect('/leads');
    $this->get('/leads')->assertInertia(fn (Assert $page) => $page->where('leads.total', 0));

    n8nMessage(PID, '595981000009', 'human', 'Hola de nuevo', now()->addMinute()->toIso8601String());
    $this->get('/leads')->assertInertia(fn (Assert $page) => $page->where('leads.total', 1));
});

it('does not let a viewer without the ability edit leads in bulk, nor reach another tenant', function () {
    $lead = leadWith($this->tenant, $this->agent, '595981000001', 'Ana');
    $this->actingAs($this->viewer)->post('/leads/bulk', ['action' => 'delete', 'ids' => [$lead->id]])->assertForbidden();
    $this->actingAs($this->viewer)->post('/leads', ['agent_id' => $this->agent->id, 'telefono' => '595981000002'])->assertForbidden();

    $this->actingAs($this->otherAdmin)->post('/leads/bulk', ['action' => 'delete', 'ids' => [$lead->id]])->assertRedirect();

    expect(asTenant($this->tenant, fn () => Lead::query()->count()))->toBe(1);
});

// ------------------------------------------------------------ templates

it('requires the broadcasts ability for the whole section', function () {
    foreach (['/broadcasts', '/broadcasts/create', '/broadcasts/templates', '/broadcasts/templates/create'] as $url) {
        $this->actingAs($this->viewer)->get($url)->assertForbidden();
    }

    $this->actingAs($this->broadcaster)->get('/broadcasts')->assertOk();
});

it('submits a template to Meta and keeps it as pending', function () {
    Http::fake(['graph.facebook.com/*/900100/message_templates' => Http::response(['id' => '777', 'status' => 'PENDING', 'category' => 'MARKETING'])]);

    $this->actingAs($this->admin)->post('/broadcasts/templates', [
        'agent_id' => $this->agent->id, 'name' => 'promo_verano', 'language' => 'es', 'category' => 'MARKETING',
        'header' => 'Promo', 'body' => 'Hola {{1}}, mirá esta promo.', 'examples' => ['Juan'], 'footer' => 'Mister Co.',
        'buttons' => [['type' => 'QUICK_REPLY', 'text' => 'Me interesa'], ['type' => 'URL', 'text' => 'Ver', 'url' => 'https://example.com/promo']],
    ])->assertRedirect('/broadcasts/templates');

    Http::assertSent(function (HttpRequest $request) {
        $components = collect($request['components'])->keyBy('type');

        return $request->hasHeader('Authorization', 'Bearer token-de-prueba')
            && $request['name'] === 'promo_verano'
            && $components['BODY']['example'] === ['body_text' => [['Juan']]]
            && $components['BUTTONS']['buttons'][1] === ['type' => 'URL', 'text' => 'Ver', 'url' => 'https://example.com/promo'];
    });

    $template = asTenant($this->tenant, fn () => WhatsappTemplate::query()->sole());
    expect($template->status)->toBe('PENDING')->and($template->meta_id)->toBe('777');
});

it('validates the template before bothering Meta and shows Meta rejections', function () {
    $base = ['agent_id' => $this->agent->id, 'name' => 'promo', 'language' => 'es', 'category' => 'MARKETING'];

    $this->actingAs($this->admin)
        ->post('/broadcasts/templates', [...$base, 'body' => 'Hola {{2}}, promo.', 'examples' => ['a', 'b']])->assertSessionHasErrors('body');
    $this->post('/broadcasts/templates', [...$base, 'body' => '{{1}} hola', 'examples' => ['a']])->assertSessionHasErrors('body');
    $this->post('/broadcasts/templates', [...$base, 'body' => 'Hola {{1}}, promo.', 'examples' => []])->assertSessionHasErrors('examples');
    $this->post('/broadcasts/templates', [...$base, 'name' => 'Promo Verano', 'body' => 'Hola'])->assertSessionHasErrors('name');

    Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Invalid parameter', 'code' => 100, 'error_user_title' => 'Idioma', 'error_user_msg' => 'Ya existe contenido en este idioma']], 400)]);
    $this->post('/broadcasts/templates', [...$base, 'body' => 'Hola, promo.'])->assertSessionHasErrors(['meta' => 'Meta no aceptó la plantilla. Idioma: Ya existe contenido en este idioma']);

    expect(asTenant($this->tenant, fn () => WhatsappTemplate::query()->count()))->toBe(0);
});

it('syncs the templates from Meta: new, changed and deleted', function () {
    $old = approvedTemplate($this->tenant, $this->agent);
    asTenant($this->tenant, fn () => WhatsappTemplate::query()->create([
        'agent_id' => $this->agent->id, 'name' => 'en_revision', 'language' => 'es', 'category' => 'MARKETING', 'status' => 'PENDING', 'components' => [],
    ]));

    Http::fake(['graph.facebook.com/*/900100/message_templates*' => Http::response(['data' => [
        ['id' => '1', 'name' => 'en_revision', 'language' => 'es', 'status' => 'REJECTED', 'category' => 'MARKETING', 'rejected_reason' => 'INVALID_FORMAT', 'components' => [['type' => 'BODY', 'text' => 'Hola']]],
        ['id' => '2', 'name' => 'con_imagen', 'language' => 'es', 'status' => 'APPROVED', 'category' => 'UTILITY', 'components' => [['type' => 'HEADER', 'format' => 'IMAGE'], ['type' => 'BODY', 'text' => 'Tu pedido {{1}} salió.']]],
    ]])]);

    $this->actingAs($this->admin)->get('/broadcasts/templates')->assertInertia(fn (Assert $page) => $page
        ->has('templates', 2)
        ->where('templates', fn ($templates) => collect($templates)->contains(fn ($t) => $t['name'] === 'en_revision' && $t['status'] === 'REJECTED' && str_contains((string) $t['rejected_reason'], 'formato'))
            && collect($templates)->contains(fn ($t) => $t['name'] === 'con_imagen' && $t['variables'] === ['header' => 0, 'body' => 1, 'media' => 'image'] && $t['unsupported'] === null)));

    expect(asTenant($this->tenant, fn () => WhatsappTemplate::query()->find($old->id)))->toBeNull();
});

// ----------------------------------------------------------- broadcasts

it('sends a template to the WhatsApp leads of the chosen tags', function () {
    $template = approvedTemplate($this->tenant, $this->agent);
    leadWith($this->tenant, $this->agent, '595981000001', 'Ana Gómez', ['VIP']);
    leadWith($this->tenant, $this->agent, '595981000002', null, ['VIP']);
    leadWith($this->tenant, $this->agent, '595981000003', 'Caro', ['VIP', 'No molestar']);
    leadWith($this->tenant, $this->agent, '595981000004', 'Dani');
    leadWith($this->tenant, $this->agent, 'fb-12345', 'Facu', ['VIP']);
    [$vip, $no] = asTenant($this->tenant, fn () => [LeadTag::query()->where('name', 'VIP')->sole()->id, LeadTag::query()->where('name', 'No molestar')->sole()->id]);
    fakeMetaSend();

    $this->actingAs($this->admin)->get("/broadcasts/create?agent={$this->agent->id}&tags[]={$vip}&exclude[]={$no}")
        ->assertInertia(fn (Assert $page) => $page->where('audience.count', 2)->has('templates', 1));

    $this->post('/broadcasts', broadcastPayload($this->agent, $template, 3, ['tags' => [$vip], 'exclude' => [$no]]))
        ->assertSessionHasErrors('expected');
    $this->post('/broadcasts', broadcastPayload($this->agent, $template, 2, ['tags' => [$vip], 'exclude' => [$no]]))
        ->assertRedirect();

    $broadcast = asTenant($this->tenant, fn () => Broadcast::query()->sole());
    $recipients = asTenant($this->tenant, fn () => BroadcastRecipient::query()->orderBy('telefono')->get());

    expect($broadcast->status)->toBe(Broadcast::COMPLETED)->and($broadcast->total)->toBe(2)
        ->and($recipients->pluck('telefono')->all())->toBe(['595981000001', '595981000002'])
        ->and($recipients->pluck('status')->unique()->all())->toBe(['sent'])
        ->and($recipients->pluck('wamid')->filter()->count())->toBe(2);

    Http::assertSent(fn (HttpRequest $r) => $r['to'] === '595981000001' && $r['template']['name'] === 'promo'
        && $r['template']['components'] === [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => 'Ana']]]]);
    Http::assertSent(fn (HttpRequest $r) => $r['to'] === '595981000002' && $r['template']['components'][0]['parameters'][0]['text'] === 'cliente');

    // The agent's memory has the message, marked as a broadcast.
    $memory = DB::connection('agentes')->table('n8n_chat_histories')->where('session_id', PID.':595981000001')->sole();
    $message = json_decode($memory->message, true);
    expect($message['type'])->toBe('ai')
        ->and($message['content'])->toBe('Hola Ana, tenemos una promo para vos.')
        ->and($message['additional_kwargs']['difusion'])->toBe((string) $broadcast->id);
});

it('marks a recipient as failed and stops the broadcast on an account error', function () {
    $template = approvedTemplate($this->tenant, $this->agent);
    leadWith($this->tenant, $this->agent, '595981000001', 'Ana');
    leadWith($this->tenant, $this->agent, '595981000002', 'Beto');
    leadWith($this->tenant, $this->agent, '595981000003', 'Caro');

    Http::fake(['graph.facebook.com/*' => Http::sequence()
        ->push(['error' => ['message' => '(#131026) Message undeliverable', 'code' => 131026]], 400)
        ->push(['error' => ['message' => 'Error validating access token', 'code' => 190]], 401)
        ->push(['messages' => [['id' => 'wamid.B']]])
        ->push(['messages' => [['id' => 'wamid.C']]])]);

    $this->actingAs($this->admin)->post('/broadcasts', broadcastPayload($this->agent, $template, 3))->assertRedirect();

    $broadcast = asTenant($this->tenant, fn () => Broadcast::query()->sole());
    $statuses = fn () => asTenant($this->tenant, fn () => BroadcastRecipient::query()->orderBy('telefono')->pluck('status')->all());
    expect($broadcast->status)->toBe(Broadcast::FAILED)->and($broadcast->error)->toContain('access token')
        ->and($statuses())->toBe(['failed', 'pending', 'pending']);

    $this->post("/broadcasts/{$broadcast->id}/resume")->assertRedirect();
    expect($broadcast->fresh()->status)->toBe(Broadcast::COMPLETED)->and($statuses())->toBe(['failed', 'sent', 'sent']);
});

it('reads statuses and replies from n8n and groups the leads by result', function () {
    $template = approvedTemplate($this->tenant, $this->agent);
    foreach (['595981000001' => 'Ana', '595981000002' => 'Beto', '595981000003' => 'Caro', '595981000004' => 'Dani'] as $telefono => $name) {
        leadWith($this->tenant, $this->agent, $telefono, $name);
    }
    fakeMetaSend();
    $this->app->instance(SentimentClassifier::class, new class extends SentimentClassifier
    {
        public function isConfigured(): bool
        {
            return true;
        }

        protected function request(string $prompt): array
        {
            preg_match_all('/"id": (\d+),\s+"respuesta": "([^"]*)"/', $prompt, $m, PREG_SET_ORDER);

            return ['resultados' => array_map(fn ($r) => ['id' => (int) $r[1], 'sentimiento' => str_contains($r[2], 'interesa') ? 'positive' : 'negative'], $m)];
        }
    });

    $this->actingAs($this->admin)->post('/broadcasts', broadcastPayload($this->agent, $template, 4))->assertRedirect();
    $broadcast = asTenant($this->tenant, fn () => Broadcast::query()->sole());
    $wamid = asTenant($this->tenant, fn () => BroadcastRecipient::query()->pluck('wamid', 'telefono'));

    messageStatus($wamid['595981000001'], 'sent');
    messageStatus($wamid['595981000001'], 'delivered');
    messageStatus($wamid['595981000001'], 'read');
    messageStatus($wamid['595981000002'], 'delivered');
    messageStatus($wamid['595981000003'], 'failed', ['code' => 131026, 'title' => 'Message undeliverable', 'error_data' => ['details' => 'El número no tiene WhatsApp']]);
    n8nMessage(PID, '595981000001', 'human', 'Me interesa, ¿precio?', now()->addMinute()->toIso8601String());
    n8nMessage(PID, '595981000001', 'ai', 'Te cuento…', now()->addMinutes(2)->toIso8601String());
    n8nMessage(PID, '595981000004', 'human', 'No me escriban más', now()->addMinute()->toIso8601String());

    $this->get("/broadcasts/{$broadcast->id}")->assertInertia(fn (Assert $page) => $page
        ->where('broadcast.counts.total', 4)
        ->where('broadcast.counts.delivered', 3)   // Ana, Beto and Dani (who replied)
        ->where('broadcast.counts.read', 2)
        ->where('broadcast.counts.failed', 1)
        ->where('broadcast.counts.replied', 2)
        ->where('broadcast.counts.positive', 1)
        ->where('broadcast.counts.negative', 1));

    $this->get("/broadcasts/{$broadcast->id}?result=failed")->assertInertia(fn (Assert $page) => $page
        ->where('recipients.total', 1)->where('recipients.data.0.name', 'Caro')
        ->where('recipients.data.0.error', 'El número no tiene WhatsApp')->where('recipients.data.0.error_code', 131026));

    $this->get("/leads?broadcast={$broadcast->id}&result=negative")
        ->assertInertia(fn (Assert $page) => $page->where('leads.total', 1)->where('leads.data.0.name', 'Dani')->where('broadcast.name', 'Promo de prueba'));

    // "Group and delete the leads the broadcast failed for".
    $this->post('/leads/bulk', ['action' => 'delete', 'all' => true, 'filters' => ['broadcast' => $broadcast->id, 'result' => 'failed']])->assertRedirect();
    $this->post('/leads/bulk', ['action' => 'add_tag', 'tag' => 'Leyó la promo', 'all' => true, 'filters' => ['broadcast' => $broadcast->id, 'result' => 'read']])->assertRedirect();

    expect(asTenant($this->tenant, fn () => Lead::query()->orderBy('name')->pluck('name')->all()))->toBe(['Ana', 'Beto', 'Dani'])
        ->and(asTenant($this->tenant, fn () => LeadTag::query()->where('name', 'Leyó la promo')->sole()->leads()->orderBy('name')->pluck('name')->all()))->toBe(['Ana', 'Dani']);

    $this->get('/broadcasts')->assertInertia(fn (Assert $page) => $page
        ->where('broadcasts.data.0.counts.read', 2)
        ->where('engagement.2.kind', 'always_failed')->where('engagement.2.count', 0));
});

it('keeps broadcast messages out of the agent statistics', function () {
    $yesterday = now()->subDay()->toIso8601String();
    n8nMessage(PID, '595981000001', 'human', 'Hola', $yesterday);
    DB::connection('agentes')->table('n8n_chat_histories')->insert([
        'session_id' => PID.':595981000002',
        'message' => json_encode(['type' => 'ai', 'content' => 'Promo', 'additional_kwargs' => ['difusion' => '1']]),
        'creado' => $yesterday,
    ]);

    $this->actingAs($this->admin)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('totals.conversations', 1)->where('totals.replies', 0));
});

it('does not show broadcasts of another tenant', function () {
    $template = approvedTemplate($this->tenant, $this->agent, 'Hola, promo.');
    leadWith($this->tenant, $this->agent, '595981000001', 'Ana');
    fakeMetaSend();
    $this->actingAs($this->admin)->post('/broadcasts', broadcastPayload($this->agent, $template, 1, ['body_variables' => []]))->assertRedirect();
    $broadcast = asTenant($this->tenant, fn () => Broadcast::query()->sole());

    $this->actingAs($this->otherAdmin)->get("/broadcasts/{$broadcast->id}")->assertNotFound();
    $this->get('/broadcasts')->assertInertia(fn (Assert $page) => $page->where('broadcasts.total', 0));
});

// --------------------------------------------------------------- import

it('imports leads from a CSV without overwriting what the team loaded', function () {
    $ana = leadWith($this->tenant, $this->agent, '595981000001', 'Ana cargada a mano', ['VIP']);
    $borrado = leadWith($this->tenant, $this->agent, '595981000005', 'Borrado');
    asTenant($this->tenant, fn () => $borrado->delete());

    // As Excel exports it in Spanish: semicolons and Windows-1252.
    $csv = mb_convert_encoding(implode("\r\n", [
        'Teléfono;Nombre;Email;Empresa;Etiquetas',
        '0981 000 001;Ana del archivo;ana@correo.com;Panadería Ana;Feria|vip',
        '+595 981 000 002;Beto Núñez;no-es-un-email;;Feria',
        '595981000002;Beto repetido;;;',
        '12345;Número corto;;;',
        ';Sin número;;;',
        '595981000005;Vuelve;;;',
        '',
    ]), 'Windows-1252', 'UTF-8');

    $this->actingAs($this->admin)->post('/leads/import', [
        'agent_id' => $this->agent->id,
        'file' => UploadedFile::fake()->createWithContent('leads.csv', $csv),
        'tags' => ['Importados'],
    ])->assertRedirect()->assertInertiaFlash('leadImport.created', 1)
        ->assertInertiaFlash('leadImport.existing', 1)
        ->assertInertiaFlash('leadImport.restored', 1)
        ->assertInertiaFlash('leadImport.skipped', 3)
        ->assertInertiaFlash('leadImport.details.0.line', 4);

    $leads = asTenant($this->tenant, fn () => Lead::query()->with('tags')->orderBy('telefono')->get()->keyBy('telefono'));
    expect($leads->keys()->map(fn ($k) => (string) $k)->all())->toBe(['595981000001', '595981000002', '595981000005'])
        ->and($leads['595981000001']->name)->toBe('Ana cargada a mano')
        ->and($leads['595981000001']->company)->toBe('Panadería Ana')
        ->and($leads['595981000001']->tags->pluck('name')->all())->toBe(['Feria', 'Importados', 'VIP'])
        ->and($leads['595981000002']->name)->toBe('Beto Núñez')
        ->and($leads['595981000002']->email)->toBeNull()
        ->and($leads['595981000002']->contact_phone)->toBe('+595 981 000 002')
        ->and($leads['595981000002']->source)->toBe('manual')
        ->and($leads['595981000002']->lead_stage_id)->not->toBeNull()
        ->and($leads['595981000005']->name)->toBe('Borrado');
});

it('rejects a CSV without a phone column and imports for nobody without the ability', function () {
    $file = fn (string $content) => UploadedFile::fake()->createWithContent('leads.csv', $content);

    $this->actingAs($this->admin)
        ->post('/leads/import', ['agent_id' => $this->agent->id, 'file' => $file("nombre,email\nAna,ana@correo.com\n")])
        ->assertSessionHasErrors('file');
    $this->post('/leads/import', ['agent_id' => $this->agent->id, 'file' => $file("595981000001,Ana\n595981000002,Beto\n")])
        ->assertInertiaFlash('leadImport.created', 2);

    $this->actingAs($this->viewer)
        ->post('/leads/import', ['agent_id' => $this->agent->id, 'file' => $file("telefono\n595981000003\n")])->assertForbidden();
    $this->actingAs($this->otherAdmin)
        ->post('/leads/import', ['agent_id' => $this->agent->id, 'file' => $file("telefono\n595981000003\n")])->assertForbidden();

    expect(asTenant($this->tenant, fn () => Lead::query()->count()))->toBe(2);
});

it('filters leads that have every chosen tag', function () {
    leadWith($this->tenant, $this->agent, '595981000001', 'Ana', ['VIP', 'Feria']);
    leadWith($this->tenant, $this->agent, '595981000002', 'Beto', ['VIP']);
    leadWith($this->tenant, $this->agent, '595981000003', 'Caro', ['Feria']);
    [$vip, $feria] = asTenant($this->tenant, fn () => [LeadTag::query()->where('name', 'VIP')->sole()->id, LeadTag::query()->where('name', 'Feria')->sole()->id]);

    $this->actingAs($this->admin)->get("/leads?tags={$vip}")
        ->assertInertia(fn (Assert $page) => $page->where('leads.total', 2)->where('filters.tags', [$vip]));
    $this->get("/leads?tags={$vip},{$feria}")
        ->assertInertia(fn (Assert $page) => $page->where('leads.total', 1)->where('leads.data.0.name', 'Ana'));

    $this->post('/leads/bulk', ['action' => 'remove_tag', 'tag' => 'VIP', 'all' => true, 'filters' => ['tags' => "{$vip},{$feria}"]])->assertRedirect();
    $this->get("/leads?tags={$vip}")->assertInertia(fn (Assert $page) => $page->where('leads.total', 1)->where('leads.data.0.name', 'Beto'));
});
