import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Plus, Tags, Trash2 } from 'lucide-react';
import { useState } from 'react';
import TopicController from '@/actions/App/Http/Controllers/Portal/TopicController';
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

type Topic = {
    clave: string;
    nombre: string;
    descripcion: string;
    email: string | null;
    orden: number;
    activo: boolean;
};

function TopicDialog({
    topic,
    nextOrder,
    withRouting,
    open,
    onClose,
}: {
    topic: Topic | null;
    nextOrder: number;
    withRouting: boolean;
    open: boolean;
    onClose: () => void;
}) {
    const action = topic
        ? TopicController.update.form(topic.clave)
        : TopicController.store.form();
    const [active, setActive] = useState(topic?.activo ?? true);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {topic ? 'Editar tema' : 'Nuevo tema'}
                    </DialogTitle>
                    <DialogDescription>
                        Cuando deriva una conversación, el agente elige el tema
                        que corresponde.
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
                                <Label htmlFor="nombre">Nombre</Label>
                                <Input
                                    id="nombre"
                                    name="nombre"
                                    defaultValue={topic?.nombre}
                                    placeholder="Reclamos"
                                    maxLength={60}
                                    required
                                />
                                <InputError message={errors.nombre} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="descripcion">
                                    Cuándo corresponde (para el agente)
                                </Label>
                                <Input
                                    id="descripcion"
                                    name="descripcion"
                                    defaultValue={topic?.descripcion}
                                    placeholder="Quejas o problemas con una compra ya hecha"
                                    maxLength={200}
                                />
                                <InputError message={errors.descripcion} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">
                                    Email que recibe el aviso (opcional)
                                </Label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    defaultValue={topic?.email ?? ''}
                                />
                                <p className="text-sm text-muted-foreground">
                                    {withRouting
                                        ? 'Se usa si ninguna regla de reparto le asigna un vendedor. Vacío: va al email del negocio.'
                                        : 'Vacío: va al email del negocio.'}
                                </p>
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="orden">Orden</Label>
                                <Input
                                    id="orden"
                                    name="orden"
                                    type="number"
                                    min={0}
                                    max={999}
                                    defaultValue={topic?.orden ?? nextOrder}
                                    required
                                    className="w-24"
                                />
                                <InputError message={errors.orden} />
                            </div>
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={active}
                                    onCheckedChange={(v) =>
                                        setActive(v === true)
                                    }
                                />
                                El agente lo usa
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
                                    {topic ? 'Guardar' : 'Agregar tema'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function TopicsIndex({
    topics,
    maxTopics,
    withRouting,
}: {
    topics: Topic[];
    maxTopics: number;
    withRouting: boolean;
}) {
    const [editing, setEditing] = useState<Topic | null>(null);
    const [open, setOpen] = useState(false);

    const openDialog = (topic: Topic | null) => {
        setEditing(topic);
        setOpen(true);
    };

    return (
        <>
            <Head title="Temas" />
            <div className="flex max-w-3xl flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Temas"
                        description={
                            withRouting
                                ? 'En qué clasifica el agente cada conversación que deriva. En Vendedores podés mandar cada tema a ciertas personas.'
                                : 'En qué clasifica el agente cada conversación que deriva. Cada tema puede avisar a un email distinto.'
                        }
                    />
                    <Button
                        onClick={() => openDialog(null)}
                        disabled={topics.length >= maxTopics}
                    >
                        <Plus /> Nuevo tema
                    </Button>
                </div>

                {topics.length === 0 ? (
                    <EmptyState
                        icon={Tags}
                        title="Todavía no hay temas"
                        description="Agregá el primero, por ejemplo Ventas o Reclamos. Hasta entonces, las derivaciones van todas al mismo lugar."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {topics.map((topic) => (
                            <li
                                key={topic.clave}
                                className="flex items-center justify-between gap-3 p-3"
                            >
                                <div className="min-w-0">
                                    <p className="font-medium">
                                        {topic.nombre}{' '}
                                        {!topic.activo && (
                                            <Badge variant="secondary">
                                                No se usa
                                            </Badge>
                                        )}
                                    </p>
                                    <p className="truncate text-sm text-muted-foreground">
                                        {[topic.descripcion, topic.email]
                                            .filter(Boolean)
                                            .join(' · ') || 'Sin detalle'}
                                    </p>
                                </div>
                                <div className="flex shrink-0">
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Editar ${topic.nombre}`}
                                        onClick={() => openDialog(topic)}
                                    >
                                        <Pencil />
                                    </Button>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Borrar ${topic.nombre}`}
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `¿Borrar el tema "${topic.nombre}"? También se borran las reglas de reparto que lo usan.`,
                                                )
                                            ) {
                                                router.delete(
                                                    TopicController.destroy.url(
                                                        topic.clave,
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
                    </ul>
                )}
            </div>

            <TopicDialog
                key={`${editing?.clave ?? 'new'}-${open}`}
                topic={editing}
                nextOrder={(topics.at(-1)?.orden ?? 0) + 1}
                withRouting={withRouting}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
