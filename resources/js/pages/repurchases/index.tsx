import { Form, Head, Link, router } from '@inertiajs/react';
import { FileUp, Repeat } from 'lucide-react';
import { useEffect, useState } from 'react';
import FollowUpController from '@/actions/App/Http/Controllers/Portal/FollowUpController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { EmptyState } from '@/components/portal/empty-state';
import { Button } from '@/components/ui/button';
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
import { show as showLead } from '@/routes/leads';

type Row = {
    contact: string;
    lead_id: number | null;
    last: string;
    due: string;
    detail: string;
};

type ImportResult = {
    created: number;
    existing: number;
    skipped: number;
    details: { line: number; value: string; reason: string }[];
};

const CSV_TEMPLATE =
    'data:text/csv;charset=utf-8,' +
    encodeURIComponent(
        '\uFEFFtelefono,fecha,monto,detalle\n595981123456,15/11/2026,210000,Remeras azules\n',
    );

const day = (value: string) =>
    new Date(`${value}T12:00:00`).toLocaleDateString('es-PY');

export default function RepurchasesIndex({
    upcoming,
    agents,
    maxRows,
}: {
    upcoming: Row[];
    agents: { value: number; label: string }[];
    maxRows: number;
}) {
    const [importing, setImporting] = useState(false);
    const [result, setResult] = useState<ImportResult | null>(null);
    const today = new Date().toISOString().slice(0, 10);

    useEffect(
        () =>
            router.on('flash', (event) => {
                const flash = (event as CustomEvent).detail?.flash
                    ?.purchaseImport as ImportResult | undefined;

                if (flash) {
                    setResult(flash);
                }
            }),
        [],
    );

    return (
        <>
            <Head title="Recompra" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Recompra"
                        description="Personas a las que ya les toca volver a comprar, o les toca en los próximos 14 días. Cuenta las ventas que marcás en los leads y el historial que importes."
                    />
                    <Button
                        variant="outline"
                        onClick={() => setImporting(true)}
                    >
                        <FileUp /> Importar compras anteriores
                    </Button>
                </div>

                {upcoming.length === 0 ? (
                    <EmptyState
                        icon={Repeat}
                        title="Nadie por ahora"
                        description="Cuando se acerque la fecha de recompra de alguien, aparece acá y su vendedor recibe el aviso."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {upcoming.map((row, i) => (
                            <li
                                key={i}
                                className="flex items-center justify-between gap-3 p-3 text-sm"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {row.lead_id === null ? (
                                            row.contact
                                        ) : (
                                            <Link
                                                href={showLead(row.lead_id)}
                                                className="underline underline-offset-2"
                                            >
                                                {row.contact}
                                            </Link>
                                        )}
                                    </p>
                                    <p className="truncate text-muted-foreground">
                                        Última compra: {day(row.last)}
                                        {row.detail && ` · ${row.detail}`}
                                    </p>
                                </div>
                                <span
                                    className={
                                        row.due <= today
                                            ? 'shrink-0 font-medium text-amber-700 dark:text-amber-400'
                                            : 'shrink-0 text-muted-foreground'
                                    }
                                >
                                    {row.due <= today
                                        ? `Le tocaba el ${day(row.due)}`
                                        : `Le toca el ${day(row.due)}`}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <Dialog
                open={importing}
                onOpenChange={(value) => !value && setImporting(false)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Importar compras anteriores</DialogTitle>
                        <DialogDescription>
                            Un CSV con los títulos en la primera fila: teléfono
                            (con código de país), fecha, y si querés monto y
                            detalle. Hasta {maxRows} filas; lo ya importado no
                            se repite.{' '}
                            <a
                                href={CSV_TEMPLATE}
                                download="compras-ejemplo.csv"
                                className="underline underline-offset-2"
                            >
                                Bajar un ejemplo
                            </a>
                            .
                        </DialogDescription>
                    </DialogHeader>
                    <Form
                        {...FollowUpController.importPurchases.form()}
                        options={{ preserveScroll: true }}
                        onSuccess={() => setImporting(false)}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="agent_id">
                                        Agente que atiende a estas personas
                                    </Label>
                                    <NativeSelect
                                        id="agent_id"
                                        name="agent_id"
                                        options={agents}
                                        required
                                    />
                                    <InputError message={errors.agent_id} />
                                </div>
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
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => setImporting(false)}
                                    >
                                        Cancelar
                                    </Button>
                                    <Button disabled={processing}>
                                        Importar
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>

            <Dialog
                open={result !== null}
                onOpenChange={(value) => !value && setResult(null)}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Importación terminada</DialogTitle>
                        <DialogDescription>
                            {result?.created} compras nuevas
                            {result?.existing
                                ? `, ${result.existing} que ya estaban`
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
                                    Fila {row.line} ({row.value}): {row.reason}
                                </li>
                            ))}
                        </ul>
                    )}
                    <DialogFooter>
                        <Button onClick={() => setResult(null)}>Listo</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
