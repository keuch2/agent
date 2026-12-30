import { Form, Head, router } from '@inertiajs/react';
import {
    FileText,
    FileUp,
    ImageIcon,
    Package,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import ProductController from '@/actions/App/Http/Controllers/Portal/ProductController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { EmptyState } from '@/components/portal/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Product = {
    id: number;
    codigo: string;
    nombre: string;
    variante: string;
    categoria: string;
    descripcion: string;
    precio: number | null;
    stock: number | null;
    imagen_url: string | null;
    archivo_url: string | null;
    activo: boolean;
};

type ImportResult = {
    created: number;
    updated: number;
    retired: number;
    skipped: number;
    details: { line: number; value: string; reason: string }[];
};

/** Rows shown at once: a longer list is narrowed with the search box. */
const VISIBLE = 300;

const CSV_TEMPLATE =
    'data:text/csv;charset=utf-8,' +
    encodeURIComponent(
        '\uFEFFcodigo,nombre,variante,categoria,descripcion,precio,stock\n' +
            'REM-AZ-M,Remera básica,Azul M,Ropa,Algodón peinado,85000,12\n' +
            'REM-AZ-L,Remera básica,Azul L,Ropa,Algodón peinado,85000,4\n',
    );

const number = new Intl.NumberFormat('es-PY', { maximumFractionDigits: 2 });

function Hidden({ name, on }: { name: string; on: boolean }) {
    return <input type="hidden" name={name} value={on ? '1' : '0'} />;
}

function ProductDialog({
    product,
    open,
    onClose,
}: {
    product: Product | null;
    open: boolean;
    onClose: () => void;
}) {
    const action = product
        ? ProductController.update.form(product.id)
        : ProductController.store.form();
    const [active, setActive] = useState(product?.activo ?? true);
    const [dropImage, setDropImage] = useState(false);
    const [dropFile, setDropFile] = useState(false);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {product ? 'Editar producto' : 'Nuevo producto'}
                    </DialogTitle>
                    <DialogDescription>
                        El agente informa solo lo que cargues acá. Si un
                        producto tiene talles, colores o tamaños, cargá uno por
                        cada variante, con el mismo nombre.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="nombre">Nombre</Label>
                                <Input
                                    id="nombre"
                                    name="nombre"
                                    defaultValue={product?.nombre}
                                    maxLength={150}
                                    required
                                />
                                <InputError message={errors.nombre} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="variante">
                                    Variante (opcional)
                                </Label>
                                <Input
                                    id="variante"
                                    name="variante"
                                    defaultValue={product?.variante}
                                    placeholder="Azul M"
                                    maxLength={100}
                                />
                                <InputError message={errors.variante} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="codigo">Código</Label>
                                <Input
                                    id="codigo"
                                    name="codigo"
                                    defaultValue={product?.codigo}
                                    maxLength={60}
                                    required
                                />
                                <InputError message={errors.codigo} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="precio">Precio</Label>
                                <Input
                                    id="precio"
                                    name="precio"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    defaultValue={product?.precio ?? ''}
                                />
                                <InputError message={errors.precio} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="stock">
                                    Stock (vacío si no lo llevás)
                                </Label>
                                <Input
                                    id="stock"
                                    name="stock"
                                    type="number"
                                    min={0}
                                    step="1"
                                    defaultValue={product?.stock ?? ''}
                                />
                                <InputError message={errors.stock} />
                            </div>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="categoria">Categoría</Label>
                                <Input
                                    id="categoria"
                                    name="categoria"
                                    defaultValue={product?.categoria}
                                    maxLength={80}
                                />
                                <InputError message={errors.categoria} />
                            </div>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label htmlFor="descripcion">Descripción</Label>
                                <textarea
                                    id="descripcion"
                                    name="descripcion"
                                    rows={3}
                                    maxLength={600}
                                    defaultValue={product?.descripcion}
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                />
                                <InputError message={errors.descripcion} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="imagen">
                                    Foto (JPG o PNG, hasta 5 MB)
                                </Label>
                                <Input
                                    id="imagen"
                                    name="imagen"
                                    type="file"
                                    accept="image/jpeg,image/png"
                                />
                                {product?.imagen_url && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={dropImage}
                                            onCheckedChange={(v) =>
                                                setDropImage(v === true)
                                            }
                                        />
                                        Quitar la foto actual
                                    </label>
                                )}
                                <Hidden name="quitar_imagen" on={dropImage} />
                                <InputError message={errors.imagen} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="archivo">
                                    Ficha en PDF (hasta 10 MB)
                                </Label>
                                <Input
                                    id="archivo"
                                    name="archivo"
                                    type="file"
                                    accept="application/pdf"
                                />
                                {product?.archivo_url && (
                                    <label className="flex items-center gap-2 text-sm">
                                        <Checkbox
                                            checked={dropFile}
                                            onCheckedChange={(v) =>
                                                setDropFile(v === true)
                                            }
                                        />
                                        Quitar el archivo actual
                                    </label>
                                )}
                                <Hidden name="quitar_archivo" on={dropFile} />
                                <InputError message={errors.archivo} />
                            </div>
                            <label className="flex items-center gap-2 text-sm sm:col-span-2">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                A la venta (si lo destildás, el agente no lo
                                ofrece)
                                <Hidden name="activo" on={active} />
                            </label>
                            <DialogFooter className="sm:col-span-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    {product ? 'Guardar' : 'Agregar producto'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ImportDialog({
    open,
    maxRows,
    onClose,
}: {
    open: boolean;
    maxRows: number;
    onClose: () => void;
}) {
    const [retire, setRetire] = useState(false);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Importar desde una planilla</DialogTitle>
                    <DialogDescription>
                        Guardá la planilla como CSV (en Excel o Google Sheets:
                        Guardar como → CSV), con los títulos en la primera fila.
                        Los productos se reconocen por el código: los que ya
                        existen se actualizan. Hasta {maxRows} filas.{' '}
                        <a
                            href={CSV_TEMPLATE}
                            download="catalogo-ejemplo.csv"
                            className="underline underline-offset-2"
                        >
                            Bajar un ejemplo
                        </a>
                        .
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...ProductController.import.form()}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="file">Archivo CSV</Label>
                                <Input
                                    id="file"
                                    name="file"
                                    type="file"
                                    accept=".csv,text/csv"
                                    required
                                />
                                <InputError message={errors.file} />
                            </div>
                            <label className="flex items-start gap-2 text-sm">
                                <Checkbox
                                    checked={retire}
                                    onCheckedChange={(v) =>
                                        setRetire(v === true)
                                    }
                                    className="mt-0.5"
                                />
                                Dar de baja los productos que no están en el
                                archivo (no se borran: quedan fuera de la venta)
                                <Hidden name="retire_missing" on={retire} />
                            </label>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>Importar</Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ImportResultDialog({
    result,
    onClose,
}: {
    result: ImportResult | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={result !== null}
            onOpenChange={(value) => !value && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Importación terminada</DialogTitle>
                    <DialogDescription>
                        {result?.created} nuevos, {result?.updated} actualizados
                        {result?.retired
                            ? `, ${result.retired} dados de baja`
                            : ''}
                        {result?.skipped
                            ? `, ${result.skipped} filas con problemas`
                            : ''}
                        .
                    </DialogDescription>
                </DialogHeader>
                {result && result.details.length > 0 && (
                    <ul className="max-h-64 divide-y overflow-y-auto rounded-lg border text-sm">
                        {result.details.map((row) => (
                            <li key={row.line} className="px-3 py-2">
                                Fila {row.line}
                                {row.value && ` (${row.value})`}: {row.reason}
                            </li>
                        ))}
                    </ul>
                )}
                <DialogFooter>
                    <Button onClick={onClose}>Listo</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export default function CatalogIndex({
    products,
    maxImportRows,
}: {
    products: Product[];
    maxImportRows: number;
}) {
    const [editing, setEditing] = useState<Product | null>(null);
    const [open, setOpen] = useState(false);
    const [importing, setImporting] = useState(false);
    const [importResult, setImportResult] = useState<ImportResult | null>(null);
    const [search, setSearch] = useState('');

    useEffect(
        () =>
            router.on('flash', (event) => {
                const result = (event as CustomEvent).detail?.flash
                    ?.productImport as ImportResult | undefined;

                if (result) {
                    setImportResult(result);
                }
            }),
        [],
    );

    const found = useMemo(() => {
        const words = search.toLowerCase().split(/\s+/).filter(Boolean);

        return products.filter((p) => {
            const text =
                `${p.nombre} ${p.variante} ${p.codigo} ${p.categoria}`.toLowerCase();

            return words.every((word) => text.includes(word));
        });
    }, [products, search]);

    const openDialog = (product: Product | null) => {
        setEditing(product);
        setOpen(true);
    };

    const remove = (product: Product) => {
        if (
            confirm(
                `¿Borrar ${product.nombre} ${product.variante}? El agente deja de ofrecerlo.`,
            )
        ) {
            router.delete(ProductController.destroy.url(product.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Catálogo" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Catálogo"
                        description="Lo que tu agente puede ofrecer. Informa solo los productos, precios y stock que figuran acá; lo que no está, dice que no lo tiene."
                    />
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setImporting(true)}
                        >
                            <FileUp /> Importar planilla
                        </Button>
                        <Button onClick={() => openDialog(null)}>
                            <Plus /> Nuevo producto
                        </Button>
                    </div>
                </div>

                {products.length === 0 ? (
                    <EmptyState
                        icon={Package}
                        title="Todavía no hay productos"
                        description="Cargá el primero o importá tu planilla. Hasta que haya al menos un producto, el agente responde sin catálogo."
                    />
                ) : (
                    <>
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Buscar por nombre, variante, código o categoría"
                            className="max-w-md"
                            aria-label="Buscar productos"
                        />
                        <div className="overflow-x-auto rounded-xl border">
                            <table className="w-full text-sm">
                                <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                                    <tr>
                                        <th className="px-4 py-2 font-medium">
                                            Producto
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Código
                                        </th>
                                        <th className="px-4 py-2 font-medium">
                                            Categoría
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Precio
                                        </th>
                                        <th className="px-4 py-2 text-right font-medium">
                                            Stock
                                        </th>
                                        <th className="px-4 py-2" />
                                    </tr>
                                </thead>
                                <tbody>
                                    {found.slice(0, VISIBLE).map((product) => (
                                        <tr
                                            key={product.id}
                                            className="border-t hover:bg-muted/30"
                                        >
                                            <td className="px-4 py-2">
                                                <span className="font-medium">
                                                    {product.nombre}
                                                </span>
                                                {product.variante && (
                                                    <span className="text-muted-foreground">
                                                        {' '}
                                                        · {product.variante}
                                                    </span>
                                                )}
                                                <span className="ml-2 inline-flex gap-1 align-middle text-muted-foreground">
                                                    {product.imagen_url && (
                                                        <ImageIcon
                                                            className="size-3.5"
                                                            aria-label="Tiene foto"
                                                        />
                                                    )}
                                                    {product.archivo_url && (
                                                        <FileText
                                                            className="size-3.5"
                                                            aria-label="Tiene archivo"
                                                        />
                                                    )}
                                                </span>
                                                {!product.activo && (
                                                    <Badge
                                                        variant="secondary"
                                                        className="ml-2"
                                                    >
                                                        Fuera de la venta
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-4 py-2 font-mono text-xs">
                                                {product.codigo}
                                            </td>
                                            <td className="px-4 py-2">
                                                {product.categoria || '—'}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {product.precio === null
                                                    ? 'Sin precio'
                                                    : number.format(
                                                          product.precio,
                                                      )}
                                            </td>
                                            <td className="px-4 py-2 text-right tabular-nums">
                                                {product.stock ?? '—'}
                                            </td>
                                            <td className="px-4 py-2 text-right whitespace-nowrap">
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Editar ${product.nombre} ${product.variante}`}
                                                    onClick={() =>
                                                        openDialog(product)
                                                    }
                                                >
                                                    <Pencil />
                                                </Button>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Borrar ${product.nombre} ${product.variante}`}
                                                    onClick={() =>
                                                        remove(product)
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            {found.length > VISIBLE
                                ? `Se muestran ${VISIBLE} de ${found.length}: usá el buscador para encontrar el resto.`
                                : `${found.length} de ${products.length} productos.`}
                        </p>
                    </>
                )}
            </div>

            <ProductDialog
                key={`${editing?.id ?? 'new'}-${open}`}
                product={editing}
                open={open}
                onClose={() => setOpen(false)}
            />
            <ImportDialog
                open={importing}
                maxRows={maxImportRows}
                onClose={() => setImporting(false)}
            />
            <ImportResultDialog
                result={importResult}
                onClose={() => setImportResult(null)}
            />
        </>
    );
}
