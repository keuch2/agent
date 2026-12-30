import { Form, Head, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import SuperadminController from '@/actions/App/Http/Controllers/Admin/SuperadminController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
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
import { index } from '@/routes/admin/superadmins';

type Admin = {
    id: number;
    name: string;
    email: string;
    is_current: boolean;
    created_at: string | null;
};

function AdminDialog({
    admin,
    open,
    onClose,
}: {
    admin: Admin | null;
    open: boolean;
    onClose: () => void;
}) {
    const action = admin
        ? SuperadminController.update.form(admin.id)
        : SuperadminController.store.form();

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {admin ? 'Editar administrador' : 'Nuevo administrador'}
                    </DialogTitle>
                    <DialogDescription>
                        {admin
                            ? 'Cambiá su nombre o su correo.'
                            : 'Va a poder hacer todo lo que hacés vos en este panel. Le enviamos un correo para que defina su contraseña.'}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    key={admin?.id ?? 'new'}
                    options={{ preserveScroll: true }}
                    onSuccess={onClose}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor="name">Nombre</Label>
                                <Input
                                    id="name"
                                    name="name"
                                    defaultValue={admin?.name}
                                    required
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="email">Correo</Label>
                                <Input
                                    id="email"
                                    name="email"
                                    type="email"
                                    defaultValue={admin?.email}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    {admin ? 'Guardar' : 'Crear administrador'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function SuperadminsIndex({ admins }: { admins: Admin[] }) {
    const [editing, setEditing] = useState<Admin | null>(null);
    const [open, setOpen] = useState(false);

    const openDialog = (admin: Admin | null) => {
        setEditing(admin);
        setOpen(true);
    };

    const remove = (admin: Admin) => {
        if (
            confirm(
                `¿Eliminar a ${admin.name}? Va a perder el acceso a este panel.`,
            )
        ) {
            router.delete(SuperadminController.destroy.url(admin.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Administradores" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Administradores"
                        description="Personas de Mister Co. que entran a este panel: ven y cambian las empresas, los agentes y los módulos de todas las cuentas."
                    />
                    <Button onClick={() => openDialog(null)}>
                        <Plus /> Nuevo administrador
                    </Button>
                </div>

                <ul className="divide-y rounded-xl border">
                    {admins.map((admin) => (
                        <li
                            key={admin.id}
                            className="flex flex-wrap items-center gap-3 px-4 py-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">
                                    {admin.name}
                                    {admin.is_current && (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            (vos)
                                        </span>
                                    )}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {admin.email}
                                </p>
                            </div>
                            <div className="flex gap-1">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => openDialog(admin)}
                                    aria-label={`Editar a ${admin.name}`}
                                >
                                    <Pencil />
                                </Button>
                                {!admin.is_current && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => remove(admin)}
                                        aria-label={`Eliminar a ${admin.name}`}
                                    >
                                        <Trash2 />
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </div>

            <AdminDialog
                admin={editing}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}

SuperadminsIndex.layout = {
    breadcrumbs: [{ title: 'Administradores', href: index() }],
};
