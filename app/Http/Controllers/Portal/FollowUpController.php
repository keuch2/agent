<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Agents\Models\Agent;
use App\Domain\Audit\AuditLogger;
use App\Domain\Leads\Models\Lead;
use App\Domain\Modules\FollowUps;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * What the tenant's agent sends on its own: the follow-up steps, and the
 * purchase history that times the repurchase reminders.
 */
class FollowUpController extends ModuleDataController
{
    public function index(Request $request, FollowUps $followUps): Response
    {
        $tenant = $this->tenant($request, FollowUps::MODULE);

        return Inertia::render('follow-ups/index', [
            'steps' => $followUps->steps($tenant),
            'maxSteps' => FollowUps::MAX_STEPS,
        ]);
    }

    public function store(Request $request, FollowUps $followUps, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, FollowUps::MODULE);
        $values = $this->step($request);

        if (! $followUps->saveStep($tenant, null, $values)) {
            throw ValidationException::withMessages(['mensaje' => 'Llegaste al máximo de '.FollowUps::MAX_STEPS.' pasos.']);
        }

        $audit->record('follow_up_step.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paso agregado.']);

        return back();
    }

    public function update(Request $request, int $step, FollowUps $followUps, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, FollowUps::MODULE);
        $values = $this->step($request);

        abort_unless($followUps->saveStep($tenant, $step, $values), 404);
        $audit->record('follow_up_step.updated', $tenant, new: ['id' => $step, ...$values]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paso actualizado.']);

        return back();
    }

    public function destroy(Request $request, int $step, FollowUps $followUps, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, FollowUps::MODULE);

        $followUps->deleteStep($tenant, $step);
        $audit->record('follow_up_step.deleted', $tenant, ['id' => $step]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Paso borrado.']);

        return back();
    }

    public function repurchases(Request $request, FollowUps $followUps): Response
    {
        $tenant = $this->tenant($request, FollowUps::REPURCHASE_MODULE);
        $agents = Agent::query()->with('phoneNumbers')->orderBy('name')->get();
        $byNumber = [];
        foreach ($agents as $agent) {
            foreach ($agent->phoneNumberIds() as $number) {
                $byNumber[$number] = $agent;
            }
        }

        $rows = $followUps->upcoming($tenant, array_map(strval(...), array_keys($byNumber)), 14);
        $leads = Lead::query()->whereIn('telefono', array_column($rows, 'telefono'))->get()->keyBy(fn (Lead $l) => "{$l->agent_id}:{$l->telefono}");

        return Inertia::render('repurchases/index', [
            'upcoming' => array_map(function (array $row) use ($byNumber, $leads): array {
                $lead = $leads->get(($byNumber[$row['phone_number_id']]->id ?? 0).':'.$row['telefono']);

                return ['contact' => $lead?->displayName() ?? '+'.$row['telefono'], 'lead_id' => $lead?->id, 'last' => $row['last'], 'due' => $row['due'], 'detail' => $row['detail']];
            }, $rows),
            'agents' => $agents->filter(fn (Agent $a) => $a->phoneNumberIds() !== [])->map(fn (Agent $a) => ['value' => $a->id, 'label' => $a->name])->values(),
            'maxRows' => FollowUps::MAX_ROWS,
        ]);
    }

    public function importPurchases(Request $request, FollowUps $followUps, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, FollowUps::REPURCHASE_MODULE);
        $values = $request->validate([
            'agent_id' => ['required', 'integer', Rule::exists('agents', 'id')],
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
        ], [
            'file.max' => 'El archivo no puede pesar más de 2 MB.',
            'file.extensions' => 'El archivo tiene que ser un CSV (en Excel o Google Sheets: Guardar como → CSV).',
        ], ['file' => 'archivo', 'agent_id' => 'agente']);

        $number = Agent::query()->with('phoneNumbers')->whereKey($values['agent_id'])->firstOrFail()->phoneNumberIds()[0] ?? null;
        if ($number === null) {
            throw ValidationException::withMessages(['agent_id' => 'Ese agente no tiene un número de WhatsApp cargado.']);
        }

        try {
            $result = $followUps->importPurchases($tenant, $number, (string) $request->file('file')?->get());
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $audit->record('purchases.imported', $tenant, new: array_diff_key($result, ['details' => true]));
        Inertia::flash('purchaseImport', $result);

        return back();
    }

    /**
     * @return array{orden: int, horas: float, mensaje: string, plantilla: string, idioma: string, activo: bool}
     */
    private function step(Request $request): array
    {
        $input = $request->validate([
            'orden' => ['required', 'integer', 'min:1', 'max:99'],
            'cantidad' => ['required', 'numeric', 'gt:0', 'max:9999'],
            'unidad' => ['required', Rule::in(['minutos', 'horas', 'dias'])],
            'mensaje' => ['required', 'string', 'max:1000'],
            'plantilla' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9_]*$/'],
            'idioma' => ['nullable', 'string', 'max:10'],
            'activo' => ['required', 'boolean'],
        ], ['plantilla.regex' => 'El nombre de la plantilla va como en Meta: minúsculas, números y guiones bajos.'], ['cantidad' => 'plazo', 'unidad' => 'unidad']);

        return [
            'orden' => (int) $input['orden'],
            'horas' => round((float) $input['cantidad'] * ['minutos' => 1 / 60, 'horas' => 1, 'dias' => 24][$input['unidad']], 4),
            'mensaje' => trim($input['mensaje']),
            'plantilla' => trim((string) ($input['plantilla'] ?? '')),
            'idioma' => trim((string) ($input['idioma'] ?? '')) ?: 'es',
            'activo' => (bool) $input['activo'],
        ];
    }
}
