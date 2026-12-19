<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\AuditLogger;
use App\Domain\Broadcasts\Actions\SyncTemplates;
use App\Domain\Broadcasts\Meta\MetaClient;
use App\Domain\Broadcasts\Meta\MetaException;
use App\Domain\Broadcasts\Models\WhatsappTemplate;
use App\Http\Requests\Portal\TemplateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * WhatsApp templates of the agents' WhatsApp Business Accounts: created
 * here and submitted to Meta for review. Meta is the source of truth, so the
 * list is refreshed from it (at most once a minute per agent, or on demand).
 */
class TemplateController extends PortalController
{
    use BroadcastSection;

    public function index(Request $request, SyncTemplates $sync): Response
    {
        $grants = $this->broadcastGrants($request);
        $errors = [];

        foreach ($grants as $grant) {
            if ($grant->agent->canBroadcast() && Cache::add('templates-synced:'.$grant->agent->id, true, 60)) {
                try {
                    $sync->handle($grant->agent);
                } catch (MetaException $e) {
                    $errors[] = $grant->agent->name.': '.$e->forUser();
                }
            }
        }

        $agentId = $request->integer('agent') ?: null;

        return Inertia::render('broadcasts/templates/index', [
            'templates' => WhatsappTemplate::query()
                ->whereIn('agent_id', $agentId !== null ? $grants->only([$agentId])->keys()->all() : $grants->keys()->all())
                ->orderByDesc('created_at')->orderByDesc('id')->get()
                ->map(fn (WhatsappTemplate $t) => $t->toView())->values(),
            'agents' => $this->broadcastAgents($grants),
            'filters' => ['agent' => $agentId],
            'syncErrors' => $errors,
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('broadcasts/templates/create', [
            'agents' => array_values(array_filter($this->broadcastAgents($this->broadcastGrants($request)), fn (array $a) => $a['configured'])),
            'languages' => TemplateRequest::LANGUAGES,
            'buttonTypes' => TemplateRequest::BUTTON_TYPES,
        ]);
    }

    public function store(TemplateRequest $request, MetaClient $meta, AuditLogger $audit): RedirectResponse
    {
        $agent = $this->broadcastAgent($request, $request->integer('agent_id'));
        $values = $request->validated();
        $components = $request->components();

        if (WhatsappTemplate::query()->where('agent_id', $agent->id)->where('name', $values['name'])->where('language', $values['language'])->exists()) {
            throw ValidationException::withMessages(['name' => 'Ya hay una plantilla con ese nombre en ese idioma.']);
        }

        try {
            $created = $meta->createTemplate($agent, $values['name'], $values['language'], $values['category'], $components);
        } catch (MetaException $e) {
            throw ValidationException::withMessages(['meta' => 'Meta no aceptó la plantilla. '.$e->forUser()]);
        }

        $template = WhatsappTemplate::query()->create([
            'agent_id' => $agent->id,
            'meta_id' => $created['id'] ?: null,
            'name' => $values['name'],
            'language' => $values['language'],
            'category' => strtoupper($created['category']),
            'status' => strtoupper($created['status']),
            'components' => $components,
            'created_by' => $request->user()?->getAuthIdentifier(),
            'synced_at' => now(),
        ]);

        $audit->record('whatsapp_template.created', $template, new: $template->only(['name', 'language', 'category', 'status']));
        Inertia::flash('toast', ['type' => 'success', 'message' => $template->status === WhatsappTemplate::APPROVED
            ? 'Plantilla aprobada por Meta: ya se puede usar.'
            : 'Plantilla enviada a Meta para su revisión.']);

        return to_route('broadcasts.templates.index');
    }

    public function sync(Request $request, SyncTemplates $sync): RedirectResponse
    {
        $failed = [];

        foreach ($this->broadcastGrants($request) as $grant) {
            if (! $grant->agent->canBroadcast()) {
                continue;
            }

            try {
                $sync->handle($grant->agent);
                Cache::put('templates-synced:'.$grant->agent->id, true, 60);
            } catch (MetaException $e) {
                $failed[] = $grant->agent->name.': '.$e->forUser();
            }
        }

        Inertia::flash('toast', $failed === []
            ? ['type' => 'success', 'message' => 'Plantillas actualizadas desde Meta.']
            : ['type' => 'error', 'message' => 'No se pudo actualizar. '.implode(' ', $failed)]);

        return back();
    }

    public function destroy(Request $request, WhatsappTemplate $template, MetaClient $meta, AuditLogger $audit): RedirectResponse
    {
        $agent = $this->broadcastAgent($request, $template->agent_id);

        try {
            $meta->deleteTemplate($agent, $template->name, $template->meta_id);
        } catch (MetaException $e) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Meta no borró la plantilla. '.$e->forUser()]);

            return back();
        }

        $template->delete();
        $audit->record('whatsapp_template.deleted', new: $template->only(['name', 'language']));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plantilla borrada.']);

        return back();
    }
}
