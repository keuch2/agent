<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ProfileFields;
use App\Domain\Modules\Routing;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The tenant's sellers and the rules that share handed-over conversations
 * among them.
 */
class SellerController extends ModuleDataController
{
    public function index(Request $request, Routing $routing, ProfileFields $fields): Response
    {
        $tenant = $this->tenant($request, Routing::MODULE);

        return Inertia::render('sellers/index', [
            'sellers' => $routing->sellers($tenant),
            'rules' => $routing->rules($tenant),
            'topics' => $this->modules->isEnabled($tenant, Routing::TOPICS_MODULE)
                ? array_map(fn (array $t) => ['value' => $t['clave'], 'label' => $t['nombre']], $routing->topics($tenant))
                : [],
            'fields' => array_map(fn (array $f) => ['value' => $f['clave'], 'label' => $f['etiqueta']], $fields->all($tenant)),
            'users' => User::query()->orderBy('name')->get(['id', 'name'])->map(fn (User $u) => ['value' => $u->id, 'label' => $u->name])->values(),
        ]);
    }

    public function store(Request $request, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);
        $values = $this->seller($request);

        if (! $routing->saveSeller($tenant, null, $values)) {
            throw ValidationException::withMessages(['nombre' => 'Llegaste al máximo de '.Routing::MAX_SELLERS.' vendedores.']);
        }

        $audit->record('seller.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vendedor agregado.']);

        return back();
    }

    public function update(Request $request, int $seller, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);
        $values = $this->seller($request);

        abort_unless($routing->saveSeller($tenant, $seller, $values), 404);
        $audit->record('seller.updated', $tenant, new: ['id' => $seller, ...$values]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vendedor actualizado.']);

        return back();
    }

    public function destroy(Request $request, int $seller, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);

        $routing->deleteSeller($tenant, $seller);
        $audit->record('seller.deleted', $tenant, ['id' => $seller]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vendedor borrado. Sus contactos se reparten de nuevo cuando vuelvan a escribir.']);

        return back();
    }

    public function storeRule(Request $request, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);
        $values = $this->rule($request);

        if (! $routing->saveRule($tenant, null, $values)) {
            throw ValidationException::withMessages(['nombre' => 'Llegaste al máximo de '.Routing::MAX_RULES.' reglas.']);
        }

        $audit->record('routing_rule.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Regla agregada.']);

        return back();
    }

    public function updateRule(Request $request, int $rule, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);
        $values = $this->rule($request);

        abort_unless($routing->saveRule($tenant, $rule, $values), 404);
        $audit->record('routing_rule.updated', $tenant, new: ['id' => $rule, ...$values]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Regla actualizada.']);

        return back();
    }

    public function destroyRule(Request $request, int $rule, Routing $routing, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Routing::MODULE);

        $routing->deleteRule($tenant, $rule);
        $audit->record('routing_rule.deleted', $tenant, ['id' => $rule]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Regla borrada.']);

        return back();
    }

    /**
     * @return array{nombre: string, email: string|null, whatsapp: string|null, horario: array{dias: list<int>, desde: string, hasta: string}|null, usuario_id: int|null, activo: bool}
     */
    private function seller(Request $request): array
    {
        $request->merge(['whatsapp' => preg_replace('/\D/', '', (string) $request->input('whatsapp'))]);
        $input = $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'email' => ['nullable', 'email', 'max:255', 'required_without:whatsapp'],
            'whatsapp' => ['nullable', 'string', 'min:8', 'max:15'],
            'con_horario' => ['required', 'boolean'],
            'dias' => ['array', 'required_if:con_horario,1'],
            'dias.*' => ['integer', 'between:1,7', 'distinct'],
            'desde' => ['nullable', 'date_format:H:i', 'required_if:con_horario,1'],
            'hasta' => ['nullable', 'date_format:H:i', 'required_if:con_horario,1', 'after:desde'],
            'usuario_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
            'activo' => ['required', 'boolean'],
        ], [
            'email.required_without' => 'Cargá un email o un WhatsApp: si no, el vendedor no se entera.',
            'dias.required_if' => 'Elegí al menos un día.',
            'hasta.after' => 'La hora de fin tiene que ser posterior a la de inicio.',
        ], ['usuario_id' => 'usuario del portal', 'desde' => 'hora de inicio', 'hasta' => 'hora de fin']);

        $days = array_map(intval(...), $input['dias'] ?? []);
        sort($days);

        return [
            'nombre' => trim($input['nombre']),
            'email' => ($input['email'] ?? null) ?: null,
            'whatsapp' => ($input['whatsapp'] ?? null) ?: null,
            'horario' => $input['con_horario'] ? ['dias' => $days, 'desde' => (string) $input['desde'], 'hasta' => (string) $input['hasta']] : null,
            'usuario_id' => isset($input['usuario_id']) ? (int) $input['usuario_id'] : null,
            'activo' => (bool) $input['activo'],
        ];
    }

    /**
     * @return array{orden: int, nombre: string, tema: string, pais: string, campo: string, valores: list<string>, vendedores: list<int>, activo: bool}
     */
    private function rule(Request $request): array
    {
        $request->merge([
            'pais' => preg_replace('/\D/', '', (string) $request->input('pais')),
            'valores' => array_values(array_unique(array_filter(array_map(trim(...), preg_split('/[\r\n,]+/', (string) $request->input('valores')) ?: []), fn (string $v): bool => $v !== ''))),
        ]);
        $input = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'orden' => ['required', 'integer', 'min:0', 'max:999'],
            'tema' => ['nullable', 'string', 'max:40'],
            'pais' => ['nullable', 'string', 'max:4'],
            'campo' => ['nullable', 'string', 'max:40'],
            'valores' => ['array', 'max:30', Rule::when((string) $request->input('campo') !== '', ['min:1'])],
            'valores.*' => ['string', 'max:60'],
            'vendedores' => ['required', 'array', 'min:1'],
            'vendedores.*' => ['integer'],
            'activo' => ['required', 'boolean'],
        ], [
            'vendedores.required' => 'Elegí al menos un vendedor.',
            'valores.min' => 'Escribí al menos un valor del dato elegido.',
        ]);

        return [
            'orden' => (int) $input['orden'],
            'nombre' => trim($input['nombre']),
            'tema' => (string) ($input['tema'] ?? ''),
            'pais' => (string) ($input['pais'] ?? ''),
            'campo' => (string) ($input['campo'] ?? ''),
            'valores' => (string) ($input['campo'] ?? '') === '' ? [] : array_values($input['valores'] ?? []),
            'vendedores' => array_values(array_map(intval(...), $input['vendedores'])),
            'activo' => (bool) $input['activo'],
        ];
    }
}
