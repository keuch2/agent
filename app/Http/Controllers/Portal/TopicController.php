<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\Routing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Topics the tenant's agents sort handovers into (sales, complaints…).
 */
class TopicController extends ModuleDataController
{
    public function index(Request $request, Routing $routing): Response
    {
        $tenant = $this->tenant($request, Routing::TOPICS_MODULE);

        return Inertia::render('topics/index', [
            'topics' => $routing->topics($tenant),
            'maxTopics' => Routing::MAX_TOPICS,
            'withRouting' => $this->modules->isEnabled($tenant, Routing::MODULE),
        ]);
    }

    public function store(Request $request, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::TOPICS_MODULE);
        $values = $this->values($request);

        if (! $routing->saveTopic($tenant, null, $values)) {
            throw ValidationException::withMessages(['nombre' => 'Ya tenés '.Routing::MAX_TOPICS.' temas: borrá alguno antes de agregar otro.']);
        }

        $audit->record('topic.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tema agregado. El agente lo usa desde el próximo mensaje.']);

        return back();
    }

    public function update(Request $request, string $topic, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::TOPICS_MODULE);
        $values = $this->values($request);

        abort_unless($routing->saveTopic($tenant, $topic, $values), 404);
        $audit->record('topic.updated', $tenant, new: ['clave' => $topic, ...$values]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tema actualizado.']);

        return back();
    }

    public function destroy(Request $request, string $topic, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::TOPICS_MODULE);

        $routing->deleteTopic($tenant, $topic);
        $audit->record('topic.deleted', $tenant, ['clave' => $topic]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tema borrado, con las reglas de reparto que lo usaban.']);

        return back();
    }

    /**
     * @return array{nombre: string, descripcion: string, email: string|null, orden: int, activo: bool}
     */
    private function values(Request $request): array
    {
        $input = $request->validate([
            'nombre' => ['required', 'string', 'max:60'],
            'descripcion' => ['nullable', 'string', 'max:200'],
            'email' => ['nullable', 'email', 'max:255'],
            'orden' => ['required', 'integer', 'min:0', 'max:999'],
            'activo' => ['required', 'boolean'],
        ], [], ['descripcion' => 'cuándo corresponde']);

        return [
            'nombre' => trim($input['nombre']),
            'descripcion' => trim((string) ($input['descripcion'] ?? '')),
            'email' => ($input['email'] ?? null) ?: null,
            'orden' => (int) $input['orden'],
            'activo' => (bool) $input['activo'],
        ];
    }
}
