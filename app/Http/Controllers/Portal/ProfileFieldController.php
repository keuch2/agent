<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ProfileFields;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What the tenant's agents ask each person for (qualification).
 */
class ProfileFieldController extends ModuleDataController
{
    public function index(Request $request, ProfileFields $fields): Response
    {
        $tenant = $this->tenant($request, ProfileFields::MODULE);

        return Inertia::render('lead-fields/index', [
            'fields' => $fields->all($tenant),
            'types' => collect(ProfileFields::TYPES)->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])->values(),
            'maxFields' => ProfileFields::MAX_FIELDS,
        ]);
    }

    public function store(Request $request, ProfileFields $fields, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, ProfileFields::MODULE);
        $values = $this->values($request);

        if (! $fields->save($tenant, null, $values)) {
            throw ValidationException::withMessages(['etiqueta' => 'Ya tenés '.ProfileFields::MAX_FIELDS.' datos: borrá alguno antes de agregar otro.']);
        }

        $audit->record('profile_field.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dato agregado. El agente lo pide desde el próximo mensaje.']);

        return back();
    }

    public function update(Request $request, string $field, ProfileFields $fields, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, ProfileFields::MODULE);
        $values = $this->values($request);

        abort_unless($fields->save($tenant, $field, $values), 404);
        $audit->record('profile_field.updated', $tenant, new: ['clave' => $field, ...$values]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dato actualizado.']);

        return back();
    }

    public function destroy(Request $request, string $field, ProfileFields $fields, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, ProfileFields::MODULE);

        $fields->delete($tenant, $field);
        $audit->record('profile_field.deleted', $tenant, ['clave' => $field]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dato borrado. El agente deja de pedirlo.']);

        return back();
    }

    /**
     * @return array{etiqueta: string, tipo: string, opciones: list<string>, obligatorio: bool, ayuda: string, orden: int, activo: bool}
     */
    private function values(Request $request): array
    {
        $request->merge(['opciones' => array_values(array_unique(array_filter(array_map(
            trim(...),
            preg_split('/[\r\n,]+/', (string) $request->input('opciones')) ?: [],
        ), fn (string $o): bool => $o !== '')))]);

        $input = $request->validate([
            'etiqueta' => ['required', 'string', 'max:80'],
            'tipo' => ['required', Rule::in(array_keys(ProfileFields::TYPES))],
            'opciones' => ['array', 'max:20', Rule::when($request->input('tipo') === 'opcion', ['min:2'])],
            'opciones.*' => ['string', 'max:60'],
            'obligatorio' => ['required', 'boolean'],
            'ayuda' => ['nullable', 'string', 'max:200'],
            'orden' => ['required', 'integer', 'min:0', 'max:999'],
            'activo' => ['required', 'boolean'],
        ], ['opciones.min' => 'Escribí al menos dos opciones.'], ['etiqueta' => 'nombre del dato', 'ayuda' => 'indicación para el agente']);

        return [
            'etiqueta' => trim($input['etiqueta']),
            'tipo' => $input['tipo'],
            'opciones' => array_values($input['opciones'] ?? []),
            'obligatorio' => (bool) $input['obligatorio'],
            'ayuda' => trim((string) ($input['ayuda'] ?? '')),
            'orden' => (int) $input['orden'],
            'activo' => (bool) $input['activo'],
        ];
    }
}
