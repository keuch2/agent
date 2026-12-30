import { Form, Head, router } from '@inertiajs/react';
import { AlarmClock, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import FollowUpController from '@/actions/App/Http/Controllers/Portal/FollowUpController';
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

type Step = {
    id: number;
    orden: number;
    horas: number;
    mensaje: string;
    plantilla: string;
    idioma: string;
    activo: boolean;
};

const UNITS = [
    { value: 'minutos', label: 'minutos' },
    { value: 'horas', label: 'horas' },
    { value: 'dias', label: 'días' },
];

/** Hours as the amount and unit the user would type. */
function split(hours: number): { amount: number; unit: string } {
    if (hours >= 24 && Number.isInteger(hours / 24)) {
        return { amount: hours / 24, unit: 'dias' };
    }

    return hours >= 1
        ? { amount: Math.round(hours * 100) / 100, unit: 'horas' }
        : { amount: Math.round(hours * 60), unit: 'minutos' };
}

function wait(hours: number): string {
    const { amount, unit } = split(hours);

    const one = { minutos: 'minuto', horas: 'hora', dias: 'día' }[unit];

    return amount === 1
        ? `1 ${one}`
        : `${amount} ${UNITS.find((u) => u.value === unit)?.label}`;
}

function StepDialog({
    step,
    nextOrder,
    open,
    onClose,
}: {
    step: Step | null;
    nextOrder: number;
    open: boolean;
    onClose: () => void;
}) {
    const action = step
        ? FollowUpController.update.form(step.id)
        : FollowUpController.store.form();
    const initial = split(step?.horas ?? 24);
    const [active, setActive] = useState(step?.activo ?? true);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {step ? 'Editar paso' : 'Nuevo paso'}
                    </DialogTitle>
                    <DialogDescription>
                        Se manda si la persona no respondió. El plazo se cuenta
                        desde la última respuesta del agente (primer paso) o
                        desde el paso anterior.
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
                            <div className="flex flex-wrap items-end gap-3">
                                <div className="grid gap-2">
                                    <Label htmlFor="orden">Paso</Label>
                                    <Input
                                        id="orden"
                                        name="orden"
                                        type="number"
                                        min={1}
                                        max={99}
                                        defaultValue={step?.orden ?? nextOrder}
                                        required
                                        className="w-20"
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="cantidad">Esperar</Label>
                                    <div className="flex gap-2">
                                        <Input
                                            id="cantidad"
                                            name="cantidad"
                                            type="number"
                                            min={1}
                                            step="any"
                                            defaultValue={initial.amount}
                                            required
                                            className="w-24"
                                        />
                                        <NativeSelect
                                            name="unidad"
                                            defaultValue={initial.unit}
                                            options={UNITS}
                                            aria-label="Unidad del plazo"
                                            className="w-32"
                                        />
                                    </div>
                                </div>
                            </div>
                            <InputError
                                message={errors.orden ?? errors.cantidad}
                            />
                            <div className="grid gap-2">
                                <Label htmlFor="mensaje">Mensaje</Label>
                                <textarea
                                    id="mensaje"
                                    name="mensaje"
                                    rows={3}
                                    maxLength={1000}
                                    defaultValue={step?.mensaje}
                                    required
                                    className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
                                />
                                <InputError message={errors.mensaje} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-[1fr_7rem]">
                                <div className="grid gap-2">
                                    <Label htmlFor="plantilla">
                                        Plantilla de WhatsApp (opcional)
                                    </Label>
                                    <Input
                                        id="plantilla"
                                        name="plantilla"
                                        defaultValue={step?.plantilla}
                                        placeholder="seguimiento_1"
                                        maxLength={80}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="idioma">Idioma</Label>
                                    <Input
                                        id="idioma"
                                        name="idioma"
                                        defaultValue={step?.idioma ?? 'es'}
                                        maxLength={10}
                                    />
                                </div>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Pasadas 24 horas del último mensaje de la
                                persona, WhatsApp solo deja escribirle con una
                                plantilla aprobada. Tiene que decir lo mismo que
                                el mensaje y llevar una variable: el nombre de
                                la persona. Sin plantilla, la secuencia se corta
                                ahí.
                            </p>
                            <InputError message={errors.plantilla} />
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                Paso activo
                                <input
                                    type="hidden"
                                    name="activo"
                                    value={active ? '1' : '0'}
                                />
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
                                    {step ? 'Guardar' : 'Agregar paso'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function FollowUpsIndex({
    steps,
    maxSteps,
}: {
    steps: Step[];
    maxSteps: number;
}) {
    const [editing, setEditing] = useState<Step | null>(null);
    const [open, setOpen] = useState(false);

    const openDialog = (step: Step | null) => {
        setEditing(step);
        setOpen(true);
    };

    return (
        <>
            <Head title="Seguimiento" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Seguimiento"
                        description="Lo que tu agente le escribe a quien dejó de responder. Se corta solo si la persona responde, compra, pide que no le escriban o pasa a una persona del equipo."
                    />
                    <Button
                        onClick={() => openDialog(null)}
                        disabled={steps.length >= maxSteps}
                    >
                        <Plus /> Nuevo paso
                    </Button>
                </div>

                {steps.length === 0 ? (
                    <EmptyState
                        icon={AlarmClock}
                        title="Todavía no hay pasos"
                        description="Agregá el primero, por ejemplo a las 24 horas. Hasta entonces, el agente no hace seguimiento."
                    />
                ) : (
                    <ol className="divide-y rounded-xl border">
                        {steps.map((step) => (
                            <li
                                key={step.id}
                                className="flex items-center justify-between gap-3 p-3"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        Paso {step.orden} · después de{' '}
                                        {wait(step.horas)}{' '}
                                        {step.plantilla ? (
                                            <Badge variant="secondary">
                                                Plantilla {step.plantilla}
                                            </Badge>
                                        ) : (
                                            <Badge variant="outline">
                                                Solo dentro de las 24 horas
                                            </Badge>
                                        )}{' '}
                                        {!step.activo && (
                                            <Badge variant="secondary">
                                                Apagado
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {step.mensaje}
                                    </p>
                                </div>
                                <div className="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Editar el paso ${step.orden}`}
                                        onClick={() => openDialog(step)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Borrar el paso ${step.orden}`}
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `¿Borrar el paso ${step.orden}?`,
                                                )
                                            ) {
                                                router.delete(
                                                    FollowUpController.destroy.url(
                                                        step.id,
                                                    ),
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ol>
                )}
            </div>

            <StepDialog
                key={`${editing?.id ?? 'new'}-${open}`}
                step={editing}
                nextOrder={(steps.at(-1)?.orden ?? 0) + 1}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
