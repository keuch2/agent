import { Form, Head, router } from '@inertiajs/react';
import { ClipboardList, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import ProfileFieldController from '@/actions/App/Http/Controllers/Portal/ProfileFieldController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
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
import type { Option } from '@/types';

type Field = {
    clave: string;
    etiqueta: string;
    tipo: string;
    opciones: string[];
    obligatorio: boolean;
    ayuda: string;
    orden: number;
    activo: boolean;
};

function Hidden({ name, on }: { name: string; on: boolean }) {
    return <input type="hidden" name={name} value={on ? '1' : '0'} />;
}

function FieldDialog({
    field,
    types,
    nextOrder,
    open,
    onClose,
}: {
    field: Field | null;
    types: Option[];
    nextOrder: number;
    open: boolean;
    onClose: () => void;
}) {
    const action = field
        ? ProfileFieldController.update.form(field.clave)
        : ProfileFieldController.store.form();
    const [type, setType] = useState(field?.tipo ?? 'texto');
    const [required, setRequired] = useState(field?.obligatorio ?? false);
    const [active, setActive] = useState(field?.activo ?? true);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {field ? 'Editar dato' : 'Nuevo dato'}
                    </DialogTitle>
                    <DialogDescription>
                        El agente lo pide durante la conversación, de a uno y
                        sin frenar la consulta, y lo guarda en el lead.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="etiqueta">
                                    Qué querés saber
                                </Label>
                                <Input
                                    id="etiqueta"
                                    name="etiqueta"
                                    defaultValue={field?.etiqueta}
                                    placeholder="Tipo de cliente"
                                    maxLength={80}
                                    required
                                />
                                <InputError message={errors.etiqueta} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="tipo">Tipo de respuesta</Label>
                                <NativeSelect
                                    id="tipo"
                                    name="tipo"
                                    value={type}
                                    onChange={(e) => setType(e.target.value)}
                                    options={types}
                                />
                                <InputError message={errors.tipo} />
                            </div>
                            {type === 'opcion' && (
                                <div className="grid gap-2">
                                    <Label htmlFor="opciones">
                                        Opciones (una por línea)
                                    </Label>
                                    <textarea
                                        id="opciones"
                                        name="opciones"
                                        rows={4}
                                        defaultValue={field?.opciones.join(
                                            '\n',
                                        )}
                                        placeholder={'Mayorista\nMinorista'}
                                        className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                    />
                                    <InputError message={errors.opciones} />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label htmlFor="ayuda">
                                    Indicación para el agente (opcional)
                                </Label>
                                <Input
                                    id="ayuda"
                                    name="ayuda"
                                    defaultValue={field?.ayuda}
                                    placeholder="Preguntalo recién cuando pida precios"
                                    maxLength={200}
                                />
                                <InputError message={errors.ayuda} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="orden">Orden</Label>
                                <Input
                                    id="orden"
                                    name="orden"
                                    type="number"
                                    min={0}
                                    max={999}
                                    defaultValue={field?.orden ?? nextOrder}
                                    required
                                    className="w-24"
                                />
                                <InputError message={errors.orden} />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={required}
                                    onCheckedChange={(v) =>
                                        setRequired(v === true)
                                    }
                                />
                                Obligatorio: sin este dato el lead no queda
                                calificado
                                <Hidden name="obligatorio" on={required} />
                            </label>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                El agente lo pide
                                <Hidden name="activo" on={active} />
                            </label>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    {field ? 'Guardar' : 'Agregar dato'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function LeadFieldsIndex({
    fields,
    types,
    maxFields,
}: {
    fields: Field[];
    types: Option[];
    maxFields: number;
}) {
    const [editing, setEditing] = useState<Field | null>(null);
    const [open, setOpen] = useState(false);
    const typeLabel = (value: string) =>
        types.find((t) => t.value === value)?.label ?? value;

    const openDialog = (field: Field | null) => {
        setEditing(field);
        setOpen(true);
    };

    const remove = (field: Field) => {
        if (
            confirm(
                `¿Borrar "${field.etiqueta}"? El agente deja de pedirlo y ya no se muestra en los leads.`,
            )
        ) {
            router.delete(ProfileFieldController.destroy.url(field.clave), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Datos a pedir" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Datos a pedir"
                        description="Lo que tu agente le pregunta a cada persona y guarda en su lead. Cuando tiene todos los obligatorios, el lead queda calificado."
                    />
                    <Button
                        onClick={() => openDialog(null)}
                        disabled={fields.length >= maxFields}
                    >
                        <Plus /> Nuevo dato
                    </Button>
                </div>

                {fields.length === 0 ? (
                    <EmptyState
                        icon={ClipboardList}
                        title="Todavía no hay datos para pedir"
                        description="Agregá el primero, por ejemplo el nombre o el tipo de cliente. Hasta entonces, el agente no pide nada."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {fields.map((field) => (
                            <li
                                key={field.clave}
                                className="flex items-center justify-between gap-3 p-3"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {field.etiqueta}{' '}
                                        {field.obligatorio && (
                                            <Badge>Obligatorio</Badge>
                                        )}{' '}
                                        {!field.activo && (
                                            <Badge variant="secondary">
                                                No se pide
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {typeLabel(field.tipo)}
                                        {field.tipo === 'opcion' &&
                                            `: ${field.opciones.join(', ')}`}
                                        {field.ayuda && ` · ${field.ayuda}`}
                                    </p>
                                </div>
                                <div className="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Editar ${field.etiqueta}`}
                                        onClick={() => openDialog(field)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Borrar ${field.etiqueta}`}
                                        onClick={() => remove(field)}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>

            <FieldDialog
                key={`${editing?.clave ?? 'new'}-${open}`}
                field={editing}
                types={types}
                nextOrder={(fields.at(-1)?.orden ?? 0) + 1}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
