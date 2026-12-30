<?php

namespace App\Domain\Modules;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;
use stdClass;

/**
 * Who a handed-over conversation goes to: the tenant's sellers, the rules
 * that pick one, and the topics the agent sorts handovers into. Lives in the
 * n8n database (`modulos.vendedores`, `reglas_reparto`, `temas`), where the
 * agent assigns the seller.
 *
 * @phpstan-type Hours array{dias: list<int>, desde: string, hasta: string}
 * @phpstan-type Seller array{id: int, nombre: string, email: string|null, whatsapp: string|null, horario: Hours|null, usuario_id: int|null, activo: bool}
 * @phpstan-type Rule array{id: int, orden: int, nombre: string, tema: string, pais: string, campo: string, valores: list<string>, vendedores: list<int>, activo: bool}
 * @phpstan-type Topic array{clave: string, nombre: string, descripcion: string, email: string|null, orden: int, activo: bool}
 */
final class Routing
{
    public const string MODULE = 'reparto';

    public const string TOPICS_MODULE = 'temas';

    public const int MAX_SELLERS = 100;

    public const int MAX_RULES = 50;

    public const int MAX_TOPICS = 20;

    public function __construct(private readonly ModuleStore $store) {}

    /**
     * @return list<Seller>
     */
    public function sellers(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.vendedores')->orderBy('nombre')->orderBy('id')->get()->map(fn (stdClass $row): array => [
                'id' => (int) $row->id,
                'nombre' => $row->nombre,
                'email' => $row->email,
                'whatsapp' => $row->whatsapp,
                'horario' => $row->horario === null ? null : json_decode($row->horario, true),
                'usuario_id' => $row->usuario_id === null ? null : (int) $row->usuario_id,
                'activo' => (bool) $row->activo,
            ])->all(),
        ));
    }

    /**
     * @param  array{nombre: string, email: string|null, whatsapp: string|null, horario: Hours|null, usuario_id: int|null, activo: bool}  $values
     */
    public function saveSeller(Tenant $tenant, ?int $id, array $values): bool
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $id, $values): bool {
            $row = [...$values, 'horario' => $values['horario'] === null ? null : json_encode($values['horario']), 'actualizado' => now()];

            if ($id !== null) {
                return $db->table('modulos.vendedores')->where('id', $id)->update($row) > 0;
            }

            return $db->table('modulos.vendedores')->count() < self::MAX_SELLERS
                && $db->table('modulos.vendedores')->insert([...$row, 'empresa_id' => $tenant->id]);
        });
    }

    /**
     * Deletes the seller. Their contacts are shared out again the next time
     * they are handed over, and the rules stop naming them.
     */
    public function deleteSeller(Tenant $tenant, int $id): void
    {
        $this->store->scoped($tenant, function (Connection $db) use ($id): void {
            $db->table('modulos.vendedores')->where('id', $id)->delete();
            $db->update(
                "UPDATE modulos.reglas_reparto SET vendedores = (SELECT coalesce(jsonb_agg(x), '[]') FROM jsonb_array_elements(vendedores) x WHERE x <> to_jsonb(CAST(? AS bigint)))
                 WHERE vendedores @> to_jsonb(CAST(? AS bigint))",
                [$id, $id],
            );
        });
    }

    /**
     * @return list<Rule>
     */
    public function rules(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.reglas_reparto')->orderBy('orden')->orderBy('id')->get()->map(fn (stdClass $row): array => [
                'id' => (int) $row->id,
                'orden' => (int) $row->orden,
                'nombre' => $row->nombre,
                'tema' => $row->tema,
                'pais' => $row->pais,
                'campo' => $row->campo,
                'valores' => array_values((array) json_decode($row->valores, true)),
                'vendedores' => array_map(intval(...), array_values((array) json_decode($row->vendedores, true))),
                'activo' => (bool) $row->activo,
            ])->all(),
        ));
    }

    /**
     * @param  array{orden: int, nombre: string, tema: string, pais: string, campo: string, valores: list<string>, vendedores: list<int>, activo: bool}  $values
     */
    public function saveRule(Tenant $tenant, ?int $id, array $values): bool
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $id, $values): bool {
            $valid = $db->table('modulos.vendedores')->whereIn('id', $values['vendedores'])->pluck('id')->map(intval(...))->all();
            $row = [...$values, 'valores' => json_encode($values['valores']), 'vendedores' => json_encode(array_values($valid))];

            if ($id !== null) {
                return $db->table('modulos.reglas_reparto')->where('id', $id)->update($row) > 0;
            }

            return $db->table('modulos.reglas_reparto')->count() < self::MAX_RULES
                && $db->table('modulos.reglas_reparto')->insert([...$row, 'empresa_id' => $tenant->id]);
        });
    }

    public function deleteRule(Tenant $tenant, int $id): void
    {
        $this->store->scoped($tenant, fn (Connection $db) => $db->table('modulos.reglas_reparto')->where('id', $id)->delete());
    }

    /**
     * @return list<Topic>
     */
    public function topics(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.temas')->orderBy('orden')->orderBy('clave')->get()->map(fn (stdClass $row): array => [
                'clave' => $row->clave,
                'nombre' => $row->nombre,
                'descripcion' => $row->descripcion,
                'email' => $row->email,
                'orden' => (int) $row->orden,
                'activo' => (bool) $row->activo,
            ])->all(),
        ));
    }

    /**
     * The key of a topic comes from its name and never changes: the rules
     * refer to it.
     *
     * @param  array{nombre: string, descripcion: string, email: string|null, orden: int, activo: bool}  $values
     */
    public function saveTopic(Tenant $tenant, ?string $key, array $values): bool
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $key, $values): bool {
            if ($key !== null) {
                return $db->table('modulos.temas')->where('clave', $key)->update($values) > 0;
            }

            $keys = $db->table('modulos.temas')->pluck('clave')->all();
            if (count($keys) >= self::MAX_TOPICS) {
                return false;
            }

            $base = substr(preg_replace('/^[^a-z]+/', '', Str::slug($values['nombre'], '_')) ?: 'tema', 0, 36);
            $key = $base;
            for ($n = 2; in_array($key, $keys, true); $n++) {
                $key = "{$base}_{$n}";
            }

            return $db->table('modulos.temas')->insert([...$values, 'empresa_id' => $tenant->id, 'clave' => $key]);
        });
    }

    public function deleteTopic(Tenant $tenant, string $key): void
    {
        $this->store->scoped($tenant, function (Connection $db) use ($key): void {
            $db->table('modulos.temas')->where('clave', $key)->delete();
            $db->table('modulos.reglas_reparto')->where('tema', $key)->delete();
        });
    }

    /**
     * The seller a contact is assigned to, if any.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{name: string, since: string}|null
     */
    public function sellerOf(Tenant $tenant, array $phoneNumberIds, string $telefono): ?array
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($phoneNumberIds, $telefono): ?array {
            $row = $db->table('modulos.asignaciones as a')->join('modulos.vendedores as v', 'v.id', '=', 'a.vendedor_id')
                ->whereIn('a.phone_number_id', $phoneNumberIds)->where('a.telefono', $telefono)->orderByDesc('a.asignado')->first(['v.nombre', 'a.asignado']);

            return $row === null ? null : ['name' => $row->nombre, 'since' => (string) $row->asignado];
        });
    }
}
