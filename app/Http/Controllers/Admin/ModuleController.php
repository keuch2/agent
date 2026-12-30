<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\ModuleStore;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Turns the optional modules of a tenant on and off (superadmin panel). The
 * form is built from the fields each module declares in the n8n database
 * (`tipo`: `entero`, `numero`, `texto` or `si_no`).
 */
class ModuleController extends Controller
{
    public function edit(Tenant $tenant, ModuleStore $store): Response
    {
        Gate::authorize('update', $tenant);

        try {
            $modules = $store->modules($tenant);
        } catch (Throwable $e) {
            Log::warning('No se pudieron leer los módulos de n8n', ['error' => $e->getMessage()]);
            $modules = null;
        }

        return Inertia::render('admin/tenants/modules', [
            'tenant' => $tenant->only(['id', 'name']),
            'modules' => $modules,
        ]);
    }

    public function update(Request $request, Tenant $tenant, ModuleStore $store, AuditLogger $audit): RedirectResponse
    {
        Gate::authorize('update', $tenant);

        try {
            $current = $store->modules($tenant);
        } catch (Throwable $e) {
            return $this->failed($e);
        }

        $rules = [];
        $labels = [];

        foreach ($current as $module) {
            $rules["modules.{$module['key']}.active"] = ['required', 'boolean'];

            foreach ($module['fields'] as $field) {
                $name = "modules.{$module['key']}.config.{$field['clave']}";
                $rules[$name] = $field['tipo'] === 'si_no' ? ['required', 'boolean'] : ($field['tipo'] === 'numero'
                    ? ['required', 'numeric', 'between:'.($field['min'] ?? 0).','.($field['max'] ?? 999999999)]
                    : ($field['tipo'] === 'texto'
                    ? [($field['opcional'] ?? false) ? 'nullable' : 'required', 'string', 'max:'.($field['max'] ?? 1000)]
                    : ['required', 'integer', 'between:'.($field['min'] ?? 0).','.($field['max'] ?? PHP_INT_MAX)]));
                $labels[$name] = mb_strtolower($field['etiqueta']);
            }
        }

        $input = $request->validate($rules, [], $labels)['modules'] ?? [];
        $new = [];

        foreach ($current as $module) {
            $config = $input[$module['key']]['config'] ?? [];

            foreach ($module['fields'] as $field) {
                $config[$field['clave']] = match ($field['tipo']) {
                    'texto' => trim((string) ($config[$field['clave']] ?? '')),
                    'si_no' => (bool) $config[$field['clave']],
                    'numero' => (float) $config[$field['clave']],
                    default => (int) $config[$field['clave']],
                };
            }

            $new[$module['key']] = ['active' => (bool) $input[$module['key']]['active'], 'config' => $config];
        }

        $old = array_map(fn (array $m): array => ['active' => $m['active'], 'config' => $m['config']], array_column($current, null, 'key'));
        $changed = array_filter($new, fn (array $values, string $key): bool => $values != $old[$key], ARRAY_FILTER_USE_BOTH);

        if ($changed !== []) {
            try {
                $store->save($tenant, $changed);
                $missing = array_filter($store->modules($tenant), fn (array $m): bool => $m['missing'] !== null);
            } catch (Throwable $e) {
                return $this->failed($e);
            }

            $audit->record('tenant.modules_updated', $tenant, array_intersect_key($old, $changed), $changed, $tenant->id);
        }

        Inertia::flash('toast', ($missing ?? []) === []
            ? ['type' => 'success', 'message' => 'Módulos actualizados.']
            : ['type' => 'warning', 'message' => 'Módulos guardados. Todavía no funcionan, porque les falta algo: '.implode(', ', array_column($missing, 'name')).'.']);

        return back();
    }

    private function failed(Throwable $e): RedirectResponse
    {
        Log::error('No se pudieron guardar los módulos en n8n', ['error' => $e->getMessage()]);
        Inertia::flash('toast', ['type' => 'error', 'message' => ModuleStore::FAILED_MESSAGE]);

        return back();
    }
}
