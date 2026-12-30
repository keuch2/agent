<?php

namespace App\Domain\Modules;

use App\Domain\Modules\Support\Csv;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Connection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use stdClass;

/**
 * Products of a tenant (`modulos.productos` in the n8n database), which its
 * agents quote from. One row per sellable item: rows with the same name are
 * variants of one product. Photos and files go to the public disk, because
 * WhatsApp downloads them from their address.
 *
 * @phpstan-type Product array{id: int, codigo: string, nombre: string, variante: string, categoria: string, descripcion: string, precio: float|null, stock: int|null, imagen_url: string|null, archivo_url: string|null, activo: bool}
 */
final class Catalog
{
    public const string MODULE = 'catalogo';

    public const int MAX_ROWS = 2000;

    /** How many rejected rows of an import are reported in detail. */
    private const int REPORTED = 50;

    private const array COLUMNS = [
        'codigo' => ['codigo', 'cod', 'sku', 'code', 'codigodeproducto', 'referencia'],
        'nombre' => ['nombre', 'producto', 'articulo', 'name', 'nombredelproducto'],
        'variante' => ['variante', 'variantes', 'talle', 'color', 'tamano', 'presentacion', 'modelo'],
        'categoria' => ['categoria', 'rubro', 'category', 'linea'],
        'descripcion' => ['descripcion', 'detalle', 'description'],
        'precio' => ['precio', 'preciounitario', 'price', 'valor', 'preciodeventa'],
        'stock' => ['stock', 'existencia', 'existencias', 'cantidad', 'disponible'],
        'imagen_url' => ['imagen', 'foto', 'image', 'urlimagen', 'imagenurl'],
        'archivo_url' => ['archivo', 'ficha', 'pdf', 'fichatecnica'],
        'activo' => ['activo', 'active', 'habilitado'],
    ];

    public function __construct(private readonly ModuleStore $store) {}

    /**
     * @return list<Product>
     */
    public function all(Tenant $tenant): array
    {
        return $this->store->scoped($tenant, fn (Connection $db): array => array_values(
            $db->table('modulos.productos')->orderBy('nombre')->orderBy('variante')->orderBy('codigo')->get()->map(self::product(...))->all(),
        ));
    }

    /**
     * @return Product|null
     */
    public function find(Tenant $tenant, int $id): ?array
    {
        return $this->store->scoped($tenant, function (Connection $db) use ($id): ?array {
            $row = $db->table('modulos.productos')->where('id', $id)->first();

            return $row === null ? null : self::product($row);
        });
    }

    public function codeTaken(Tenant $tenant, string $code, ?int $exceptId): bool
    {
        return $this->store->scoped($tenant, fn (Connection $db): bool => $db->table('modulos.productos')
            ->whereRaw('lower(codigo) = ?', [mb_strtolower($code)])
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists());
    }

    /**
     * @param  array<string, mixed>  $values  columns of `modulos.productos`
     */
    public function save(Tenant $tenant, ?int $id, array $values): void
    {
        $this->store->scoped($tenant, function (Connection $db) use ($tenant, $id, $values): void {
            $values['actualizado'] = now();

            if ($id === null) {
                $db->table('modulos.productos')->insert($values + ['empresa_id' => $tenant->id]);
            } else {
                $db->table('modulos.productos')->where('id', $id)->update($values);
            }
        });
    }

    public function delete(Tenant $tenant, int $id): void
    {
        $product = $this->find($tenant, $id);
        $this->store->scoped($tenant, fn (Connection $db) => $db->table('modulos.productos')->where('id', $id)->delete());

        foreach ([$product['imagen_url'] ?? null, $product['archivo_url'] ?? null] as $url) {
            $this->forget($url);
        }
    }

    public function upload(Tenant $tenant, UploadedFile $file): string
    {
        return Storage::disk('public')->url((string) $file->store("catalogo/{$tenant->id}", 'public'));
    }

    /**
     * Deletes a file this portal stored. Addresses from elsewhere (an import)
     * are left alone.
     */
    public function forget(?string $url): void
    {
        $base = Storage::disk('public')->url('catalogo/');

        if ($url !== null && str_starts_with($url, $base)) {
            Storage::disk('public')->delete('catalogo/'.substr($url, strlen($base)));
        }
    }

    /**
     * Creates or updates products from a spreadsheet saved as CSV, matching by
     * code. Columns the file does not have keep their value.
     *
     * @return array{created: int, updated: int, retired: int, skipped: int, details: list<array{line: int, value: string, reason: string}>}
     *
     * @throws InvalidArgumentException when the file cannot be read as a list of products
     */
    public function import(Tenant $tenant, string $contents, bool $retireMissing): array
    {
        [$columns, $rows] = Csv::read($contents, self::COLUMNS, self::MAX_ROWS);

        if (! isset($columns['nombre'])) {
            throw new InvalidArgumentException('No encontramos la columna del nombre: la primera fila tiene que tener los títulos y uno debe ser "nombre" o "producto".');
        }

        $result = ['created' => 0, 'updated' => 0, 'retired' => 0, 'skipped' => 0, 'details' => []];
        $valid = [];

        foreach ($rows as $line => $row) {
            $cell = fn (string $column): ?string => isset($columns[$column]) ? trim((string) ($row[$columns[$column]] ?? '')) : null;

            try {
                $values = $this->values($cell, array_keys($columns));
                $valid[mb_strtolower($values['codigo'])] = $values;
            } catch (InvalidArgumentException $e) {
                $result['skipped']++;
                if (count($result['details']) < self::REPORTED) {
                    $result['details'][] = ['line' => $line, 'value' => (string) $cell('nombre'), 'reason' => $e->getMessage()];
                }
            }
        }

        $this->store->scoped($tenant, function (Connection $db) use ($tenant, $valid, $retireMissing, &$result): void {
            $existing = $db->table('modulos.productos')->get(['id', 'codigo'])->mapWithKeys(fn (object $p) => [mb_strtolower($p->codigo) => $p->id]);

            foreach ($valid as $code => $values) {
                if ($existing->has($code)) {
                    $db->table('modulos.productos')->where('id', $existing[$code])->update($values + ['actualizado' => now()]);
                    $result['updated']++;
                } else {
                    $db->table('modulos.productos')->insert($values + ['empresa_id' => $tenant->id]);
                    $result['created']++;
                }
            }

            if ($retireMissing && $valid !== []) {
                $result['retired'] = $db->table('modulos.productos')->where('activo', true)
                    ->whereIn('id', $existing->except(array_keys($valid))->values())->update(['activo' => false, 'actualizado' => now()]);
            }
        });

        return $result;
    }

    /**
     * @param  callable(string): (string|null)  $cell
     * @param  list<string>  $present  columns the file has
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    private function values(callable $cell, array $present): array
    {
        $name = (string) $cell('nombre');
        if ($name === '') {
            throw new InvalidArgumentException('Falta el nombre.');
        }

        $variant = (string) $cell('variante');
        $values = [
            'codigo' => mb_substr($cell('codigo') ?: Str::upper(Str::slug(trim("{$name} {$variant}"))), 0, 60),
            'nombre' => mb_substr($name, 0, 150),
        ];

        foreach (['variante' => 100, 'categoria' => 80, 'descripcion' => 600] as $column => $max) {
            if (in_array($column, $present, true)) {
                $values[$column] = mb_substr((string) $cell($column), 0, $max);
            }
        }

        if (in_array('precio', $present, true)) {
            $values['precio'] = self::number((string) $cell('precio'), 'precio');
        }

        if (in_array('stock', $present, true)) {
            $stock = self::number((string) $cell('stock'), 'stock');
            $values['stock'] = $stock === null ? null : (int) round($stock);
        }

        foreach (['imagen_url', 'archivo_url'] as $column) {
            if (in_array($column, $present, true)) {
                $url = (string) $cell($column);
                if ($url !== '' && (! str_starts_with($url, 'https://') || filter_var($url, FILTER_VALIDATE_URL) === false)) {
                    throw new InvalidArgumentException('La dirección de la foto o del archivo tiene que empezar con https://.');
                }
                $values[$column] = $url === '' ? null : $url;
            }
        }

        if (in_array('activo', $present, true)) {
            $values['activo'] = ! in_array(Str::ascii(mb_strtolower((string) $cell('activo'))), ['no', '0', 'false', 'n', 'baja'], true);
        }

        return $values;
    }

    /**
     * "85.000", "Gs. 85.000", "19,50" or "1.234,50" as a number; null when empty.
     *
     * @throws InvalidArgumentException
     */
    private static function number(string $text, string $what): ?float
    {
        $clean = preg_replace('/[^0-9.,]/', '', $text) ?? '';
        if ($clean === '') {
            if (trim($text) !== '') {
                throw new InvalidArgumentException("El {$what} \"{$text}\" no es un número.");
            }

            return null;
        }

        $comma = strrpos($clean, ',');
        $dot = strrpos($clean, '.');
        if ($comma !== false && ($dot === false || $comma > $dot)) {
            $clean = str_replace(',', '.', str_replace('.', '', $clean));           // 1.234,50
        } elseif ($dot !== false && (substr_count($clean, '.') > 1 || strlen($clean) - $dot - 1 === 3)) {
            $clean = str_replace([',', '.'], '', $clean);                           // 85.000
        } else {
            $clean = str_replace(',', '', $clean);                                  // 1,234.50
        }

        if (! is_numeric($clean)) {
            throw new InvalidArgumentException("El {$what} \"{$text}\" no es un número.");
        }

        return (float) $clean;
    }

    /**
     * @return Product
     */
    private static function product(stdClass $row): array
    {
        return [
            'id' => (int) $row->id,
            'codigo' => $row->codigo,
            'nombre' => $row->nombre,
            'variante' => $row->variante,
            'categoria' => $row->categoria,
            'descripcion' => $row->descripcion,
            'precio' => $row->precio === null ? null : (float) $row->precio,
            'stock' => $row->stock === null ? null : (int) $row->stock,
            'imagen_url' => $row->imagen_url,
            'archivo_url' => $row->archivo_url,
            'activo' => (bool) $row->activo,
        ];
    }
}
