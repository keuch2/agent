<?php

namespace App\Domain\Modules;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Support\Str;

/**
 * What a tenant wants to know of each person (`modulos.campos`), which its
 * agents ask for and save in `modulos.fichas`, and how each person arrived.
 *
 * @phpstan-type Field array{clave: string, etiqueta: string, tipo: string, opciones: list<string>, obligatorio: bool, ayuda: string, orden: int, activo: bool}
 */
final class ProfileFields
{
    public const string MODULE = 'calificacion';

    public const int MAX_FIELDS = 20;

    public const array TYPES = ['texto' => 'Texto', 'numero' => 'Número', 'opcion' => 'Una opción de una lista', 'si_no' => 'Sí o no'];

    public function __construct(private readonly ModuleStore $store) {}

    /**
     * @return list<Field>
     */
    public function all(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.campos')->orderBy('orden')->orderBy('clave')->get()->map(fn (object $row): array => [
                'clave' => $row->clave,
                'etiqueta' => $row->etiqueta,
                'tipo' => $row->tipo,
                'opciones' => array_values((array) json_decode($row->opciones, true)),
                'obligatorio' => (bool) $row->obligatorio,
                'ayuda' => $row->ayuda,
                'orden' => (int) $row->orden,
                'activo' => (bool) $row->activo,
            ])->all(),
        ));
    }

    /**
     * Creates the field (its key comes from the label and never changes, so
     * what was already saved keeps its meaning) or updates it.
     *
     * @param  array{etiqueta: string, tipo: string, opciones: list<string>, obligatorio: bool, ayuda: string, orden: int, activo: bool}  $values
     * @return bool false when the tenant already has the most fields allowed
     */
    public function save(Tenant $tenant, ?string $key, array $values): bool
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($tenant, $key, $values): bool {
            $row = [...$values, 'opciones' => json_encode($values['tipo'] === 'opcion' ? $values['opciones'] : [])];

            if ($key !== null) {
                return $db->table('modulos.campos')->where('clave', $key)->update($row) > 0;
            }

            $keys = $db->table('modulos.campos')->pluck('clave')->all();
            if (count($keys) >= self::MAX_FIELDS) {
                return false;
            }

            $base = substr(preg_replace('/^[^a-z]+/', '', Str::slug($values['etiqueta'], '_')) ?: 'dato', 0, 36);
            $key = $base;
            for ($n = 2; in_array($key, $keys, true); $n++) {
                $key = "{$base}_{$n}";
            }

            return $db->table('modulos.campos')->insert([...$row, 'empresa_id' => $tenant->id, 'clave' => $key]);
        });
    }

    public function delete(Tenant $tenant, string $key): void
    {
        $this->store->scoped($tenant, fn (Connection $db) => $db->table('modulos.campos')->where('clave', $key)->delete());
    }

    /**
     * What the agent saved of a contact, with the tenant's labels, and the ad
     * or post the contact came from. Null when there is nothing.
     *
     * @param  list<string>  $phoneNumberIds
     * @return array{fields: list<array{label: string, value: string}>, origin: array{type: string, title: string|null, url: string|null}|null, qualified_at: string|null}|null
     */
    public function profile(Tenant $tenant, array $phoneNumberIds, string $telefono): ?array
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($phoneNumberIds, $telefono): ?array {
            $rows = $db->table('modulos.fichas')->whereIn('phone_number_id', $phoneNumberIds)->where('telefono', $telefono)->orderBy('creado')->get();
            if ($rows->isEmpty()) {
                return null;
            }

            $data = $rows->reduce(fn (array $all, object $row): array => [...$all, ...(array) json_decode($row->datos, true)], []);
            $origin = $rows->map(fn (object $row) => json_decode((string) $row->origen, true))->filter()->first();
            $fields = [];

            foreach ($db->table('modulos.campos')->orderBy('orden')->orderBy('clave')->get(['clave', 'etiqueta']) as $field) {
                if (array_key_exists($field->clave, $data)) {
                    $value = $data[$field->clave];
                    $fields[] = ['label' => $field->etiqueta, 'value' => is_bool($value) ? ($value ? 'Sí' : 'No') : (string) $value];
                }
            }

            if ($fields === [] && $origin === null) {
                return null;
            }

            return [
                'fields' => $fields,
                'origin' => $origin === null ? null : [
                    'type' => match ($origin['tipo'] ?? '') {
                        'anuncio' => 'Anuncio',
                        'publicacion' => 'Publicación',
                        default => 'Enlace',
                    },
                    'title' => $origin['titulo'] ?? $origin['texto'] ?? null,
                    'url' => $origin['url'] ?? null,
                ],
                'qualified_at' => $rows->max('calificado'),
            ];
        });
    }
}
