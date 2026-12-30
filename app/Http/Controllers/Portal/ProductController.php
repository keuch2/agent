<?php

namespace App\Http\Controllers\Portal;

use App\Domain\Audit\AuditLogger;
use App\Domain\Modules\Catalog;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * The tenant's catalogue: what its agents can quote. Prices and stock the
 * agent gives come only from here.
 */
class ProductController extends ModuleDataController
{
    public function index(Request $request, Catalog $catalog): Response
    {
        $tenant = $this->tenant($request, Catalog::MODULE);

        return Inertia::render('catalog/index', [
            'products' => $catalog->all($tenant),
            'maxImportRows' => Catalog::MAX_ROWS,
        ]);
    }

    public function store(Request $request, Catalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Catalog::MODULE);
        $values = $this->values($request, $catalog, $tenant, null);

        $catalog->save($tenant, null, $values);
        $audit->record('product.created', $tenant, new: $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto agregado.']);

        return back();
    }

    public function update(Request $request, int $product, Catalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Catalog::MODULE);
        $current = $catalog->find($tenant, $product);
        abort_if($current === null, 404);

        $values = $this->values($request, $catalog, $tenant, $current);
        $catalog->save($tenant, $product, $values);
        $audit->record('product.updated', $tenant, array_intersect_key($current, $values), $values);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto actualizado.']);

        return back();
    }

    public function destroy(Request $request, int $product, Catalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Catalog::MODULE);
        $current = $catalog->find($tenant, $product);
        abort_if($current === null, 404);

        $catalog->delete($tenant, $product);
        $audit->record('product.deleted', $tenant, $current);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Producto borrado.']);

        return back();
    }

    public function import(Request $request, Catalog $catalog, AuditLogger $audit): RedirectResponse
    {
        $tenant = $this->tenant($request, Catalog::MODULE);
        $values = $request->validate([
            'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt'],
            'retire_missing' => ['boolean'],
        ], [
            'file.max' => 'El archivo no puede pesar más de 2 MB.',
            'file.extensions' => 'El archivo tiene que ser un CSV (en Excel o Google Sheets: Guardar como → CSV).',
        ], ['file' => 'archivo']);

        try {
            $result = $catalog->import($tenant, (string) $request->file('file')?->get(), (bool) ($values['retire_missing'] ?? false));
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $audit->record('products.imported', $tenant, new: array_diff_key($result, ['details' => true]));
        Inertia::flash('productImport', $result);

        return back();
    }

    /**
     * @param  array<string, mixed>|null  $current
     * @return array<string, mixed>
     */
    private function values(Request $request, Catalog $catalog, Tenant $tenant, ?array $current): array
    {
        $request->merge(['codigo' => trim((string) $request->input('codigo'))]);
        $input = $request->validate([
            'codigo' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, callable $fail) use ($catalog, $tenant, $current): void {
                if ($catalog->codeTaken($tenant, (string) $value, $current['id'] ?? null)) {
                    $fail('Ya hay un producto con ese código.');
                }
            }],
            'nombre' => ['required', 'string', 'max:150'],
            'variante' => ['nullable', 'string', 'max:100'],
            'categoria' => ['nullable', 'string', 'max:80'],
            'descripcion' => ['nullable', 'string', 'max:600'],
            'precio' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:99999999'],
            'activo' => ['required', 'boolean'],
            'imagen' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png'],
            'archivo' => ['nullable', 'file', 'max:10240', 'mimes:pdf'],
            'quitar_imagen' => ['boolean'],
            'quitar_archivo' => ['boolean'],
        ], [
            'imagen.max' => 'La foto no puede pesar más de 5 MB.',
            'imagen.mimes' => 'La foto tiene que ser JPG o PNG.',
            'archivo.max' => 'El archivo no puede pesar más de 10 MB.',
            'archivo.mimes' => 'El archivo tiene que ser un PDF.',
        ], ['codigo' => 'código', 'descripcion' => 'descripción', 'categoria' => 'categoría', 'imagen' => 'foto']);

        $values = [
            'codigo' => $input['codigo'],
            'nombre' => trim($input['nombre']),
            'variante' => trim((string) ($input['variante'] ?? '')),
            'categoria' => trim((string) ($input['categoria'] ?? '')),
            'descripcion' => trim((string) ($input['descripcion'] ?? '')),
            'precio' => $input['precio'] ?? null,
            'stock' => $input['stock'] ?? null,
            'activo' => (bool) $input['activo'],
        ];

        foreach (['imagen' => 'imagen_url', 'archivo' => 'archivo_url'] as $field => $column) {
            $file = $request->file($field);

            if ($file !== null || $request->boolean("quitar_{$field}")) {
                $catalog->forget($current[$column] ?? null);
                $values[$column] = $file === null ? null : $catalog->upload($tenant, $file);
            }
        }

        return $values;
    }
}
