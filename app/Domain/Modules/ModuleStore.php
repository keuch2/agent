<?php

namespace App\Domain\Modules;

use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPhoneNumber;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Optional modules of a tenant's agents (sales, CRM, follow-up…). Their
 * configuration lives in the `modulos` schema of the n8n database, where the
 * agents read it on every message. The role `portal_modulos` only sees the
 * tenant in `app.empresa_id`, so every access goes through `for()`.
 *
 * A tenant without a row in `modulos.empresas` works as it did before modules.
 *
 * @phpstan-type Field array{clave: string, etiqueta: string, tipo: string, defecto?: mixed, min?: int, max?: int, opcional?: bool}
 * @phpstan-type Module array{key: string, name: string, description: string, fields: list<Field>, active: bool, config: array<string, mixed>, missing: list<string>|null}
 */
final class ModuleStore
{
    public const string CONNECTION = 'modulos';

    /** Workflow shared by every tenant whose agent has no workflow of its own. */
    public const string SHARED_WORKFLOW = 'AgenteComun00001';

    public const string FAILED_MESSAGE = 'No se pudieron actualizar los módulos en n8n. Volvé a guardar cuando la base esté disponible.';

    /**
     * Modules that can be activated, with the tenant's state. `missing` lists
     * what an active module still needs; null when it works or is off.
     *
     * @return list<Module>
     */
    public function modules(Tenant $tenant): array
    {
        return $this->for($tenant, function (Connection $db) use ($tenant): array {
            $catalog = $db->table('modulos.catalogo_modulos')->where('disponible', true)->orderBy('orden')->get();
            $names = $catalog->pluck('nombre', 'clave');
            $active = $db->table('modulos.modulos_activos')->get()->keyBy('modulo');
            $missing = collect($db->select('SELECT modulo, falta FROM modulos.avisos(?)', [$tenant->id]))->pluck('falta', 'modulo');

            return array_values($catalog->map(function (object $module) use ($names, $active, $missing): array {
                /** @var list<Field> $fields */
                $fields = json_decode($module->campos, true);
                $row = $active->get($module->clave);

                return [
                    'key' => $module->clave,
                    'name' => $module->nombre,
                    'description' => $module->descripcion,
                    'fields' => $fields,
                    'active' => (bool) ($row->activo ?? false),
                    'config' => json_decode($row->config ?? '{}', true) + array_column($fields, 'defecto', 'clave'),
                    'missing' => $missing->has($module->clave)
                        ? array_values(array_map(
                            fn (array $group): string => implode(' o ', array_map(fn (string $need): string => $names[$need] ?? str_replace(['dato:', '_'], ['', ' '], $need), $group)),
                            json_decode($missing[$module->clave], true),
                        ))
                        : null,
                ];
            })->all());
        });
    }

    /**
     * Modules the superadmin turned on for the tenant, working or not: the
     * tenant needs their screens to load what they are missing. Empty when
     * n8n cannot be reached. Cached briefly: it is asked on every page.
     *
     * @return list<string>
     */
    public function enabled(Tenant $tenant): array
    {
        try {
            return Cache::remember(self::enabledKey($tenant), 30, fn (): array => $this->for(
                $tenant,
                fn (Connection $db): array => array_values($db->table('modulos.modulos_activos')->where('activo', true)->pluck('modulo')->all()),
            ));
        } catch (Throwable $e) {
            Log::warning('No se pudieron leer los módulos activos de n8n', ['tenant' => $tenant->id, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * Currency of the tenant's prices and sales.
     */
    public function currency(Tenant $tenant): string
    {
        try {
            return (string) ($this->for($tenant, fn (Connection $db) => $db->table('modulos.empresas')->value('moneda')) ?? 'PYG');
        } catch (Throwable) {
            return 'PYG';
        }
    }

    public function isEnabled(Tenant $tenant, string $module): bool
    {
        return in_array($module, $this->enabled($tenant), true);
    }

    /**
     * Runs the callback on the modules connection, limited to the tenant.
     *
     * @template T
     *
     * @param  Closure(Connection): T  $callback
     * @return T
     */
    public function scoped(Tenant $tenant, Closure $callback): mixed
    {
        return $this->for($tenant, $callback);
    }

    /**
     * Business data of the agent's numbers (`modulos.numeros.datos`): what the
     * shared agent knows of the business, and the tenant's own instructions.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array<string, mixed>
     */
    public function businessData(Tenant $tenant, array $phoneNumberIds): array
    {
        return $this->for($tenant, function (Connection $db) use ($phoneNumberIds): array {
            $data = $db->table('modulos.numeros')->whereIn('phone_number_id', $phoneNumberIds)->orderBy('phone_number_id')->value('datos');

            return $data === null ? [] : (array) json_decode($data, true);
        });
    }

    /**
     * Merges the values into the data of every number of the agent. A value
     * of null removes the key.
     *
     * @param  list<string>  $phoneNumberIds
     * @param  array<string, string|null>  $values
     */
    public function saveBusinessData(Tenant $tenant, array $phoneNumberIds, array $values): void
    {
        $this->for($tenant, function (Connection $db) use ($tenant, $phoneNumberIds, $values): void {
            $this->copyTenant($db, $tenant);
            $remove = array_keys(array_filter($values, fn (?string $v): bool => $v === null));
            $db->update(
                'UPDATE modulos.numeros SET datos = (datos || CAST(? AS jsonb)) - CAST(? AS text[]), actualizado = now() WHERE phone_number_id = ANY(CAST(? AS text[]))',
                [json_encode((object) array_filter($values, fn (?string $v): bool => $v !== null)), '{'.implode(',', $remove).'}', '{'.implode(',', $phoneNumberIds).'}'],
            );
        });
    }

    /**
     * @param  array<string, array{active: bool, config: array<string, mixed>}>  $modules
     */
    public function save(Tenant $tenant, array $modules): void
    {
        Cache::forget(self::enabledKey($tenant));

        $this->for($tenant, function (Connection $db) use ($tenant, $modules): void {
            $this->copyTenant($db, $tenant);

            foreach ($modules as $key => $module) {
                $db->table('modulos.modulos_activos')->updateOrInsert(
                    ['empresa_id' => $tenant->id, 'modulo' => $key],
                    ['activo' => $module['active'], 'config' => json_encode((object) $module['config']), 'actualizado' => now()],
                );
            }
        });
    }

    /**
     * Keeps the tenant's name, time zone and numbers up to date after saving
     * the tenant or its agents. Does nothing for tenants that never used a
     * module. Pass the previous tenant first when an agent moves: a number
     * belongs to one tenant at a time. Returns false if n8n is unreachable.
     */
    public function trySync(Tenant ...$tenants): bool
    {
        try {
            foreach ($tenants as $tenant) {
                $this->for($tenant, function (Connection $db) use ($tenant): void {
                    if ($this->usesSharedAgent($tenant) || $db->table('modulos.empresas')->exists()) {
                        $this->copyTenant($db, $tenant);
                    }
                });
            }

            return true;
        } catch (Throwable $e) {
            Log::error('No se pudieron copiar los datos de los módulos a n8n', ['tenants' => array_map(fn (Tenant $t) => $t->id, $tenants), 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * Never touches `datos` (the shared agent's business information).
     */
    private function copyTenant(Connection $db, Tenant $tenant): void
    {
        $db->table('modulos.empresas')->upsert(
            [['id' => $tenant->id, 'nombre' => $tenant->name, 'zona' => $tenant->timezone, 'actualizado' => now()]],
            ['id'],
            ['nombre', 'zona', 'actualizado'],
        );

        $shared = Agent::on(TenantContext::ADMIN_CONNECTION)->where('tenant_id', $tenant->id)->where('workflow_id', self::SHARED_WORKFLOW)->pluck('id');
        $numbers = AgentPhoneNumber::on(TenantContext::ADMIN_CONNECTION)->where('tenant_id', $tenant->id)->get();

        $db->table('modulos.numeros')->whereNotIn('phone_number_id', $numbers->pluck('phone_number_id'))->delete();

        if ($numbers->isEmpty()) {
            return;
        }

        $db->table('modulos.numeros')->upsert(
            $numbers->map(fn (AgentPhoneNumber $number): array => [
                'phone_number_id' => $number->phone_number_id,
                'empresa_id' => $tenant->id,
                'workflow_id' => $shared->contains($number->agent_id) ? self::SHARED_WORKFLOW : null,
                'actualizado' => now(),
            ])->all(),
            ['phone_number_id'],
            ['empresa_id', 'workflow_id', 'actualizado'],
        );
    }

    private static function enabledKey(Tenant $tenant): string
    {
        return "modulos:activos:{$tenant->id}";
    }

    private function usesSharedAgent(Tenant $tenant): bool
    {
        return Agent::on(TenantContext::ADMIN_CONNECTION)->where('tenant_id', $tenant->id)->where('workflow_id', self::SHARED_WORKFLOW)->exists();
    }

    /**
     * @template T
     *
     * @param  Closure(Connection): T  $callback
     * @return T
     */
    private function for(Tenant $tenant, Closure $callback): mixed
    {
        return DB::connection(self::CONNECTION)->transaction(function (Connection $db) use ($tenant, $callback): mixed {
            $db->select("SELECT set_config('app.empresa_id', ?, true)", [(string) $tenant->id]);

            return $callback($db);
        });
    }
}
