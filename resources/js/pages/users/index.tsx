import { Form, Head, router } from '@inertiajs/react';
import { Bot, Pencil, Plus, ShieldCheck, Trash2 } from 'lucide-react';
import { useState } from 'react';
import UserController from '@/actions/App/Http/Controllers/Tenant/UserController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Badge } from '@/components/ui/badge';
import { Checkbox } from '@/components/ui/checkbox';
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
import { index } from '@/routes/users';

type TenantUser = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    role_label: string | null;
    two_factor: boolean;
    is_current: boolean;
    agents: Assignment[];
};

type Ability =
    | 'can_view_conversations'
    | 'can_manage_leads'
    | 'can_manage_broadcasts'
    | 'can_view_actions'
    | 'can_view_stats'
    | 'can_view_full_phone'
    | 'can_export';

type Assignment = { agent_id: number; own_leads_only?: boolean } & Record<
    Ability,
    boolean
>;

type Option = { value: string; label: string };

const DEFAULT_ABILITIES: Record<Ability, boolean> = {
    can_view_conversations: true,
    can_manage_leads: false,
    can_manage_broadcasts: false,
    can_view_actions: true,
    can_view_stats: true,
    can_view_full_phone: false,
    can_export: false,
};

function AgentsDialog({
    user,
    agents,
    abilities,
    onClose,
}: {
    user: TenantUser | null;
    agents: { id: number; name: string }[];
    abilities: { value: Ability; label: string }[];
    onClose: () => void;
}) {
    const [rows, setRows] = useState<Assignment[]>(user?.agents ?? []);
    const [processing, setProcessing] = useState(false);

    const toggleAgent = (agentId: number, on: boolean) =>
        setRows((current) =>
            on
                ? [...current, { agent_id: agentId, ...DEFAULT_ABILITIES }]
                : current.filter((row) => row.agent_id !== agentId),
        );

    const toggleAbility = (agentId: number, ability: Ability, on: boolean) =>
        setRows((current) =>
            current.map((row) =>
                row.agent_id === agentId ? { ...row, [ability]: on } : row,
            ),
        );

    const save = () => {
        if (!user) {
            return;
        }

        router.put(
            UserController.agents.url(user.id),
            { agents: rows },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
            },
        );
    };

    return (
        <Dialog
            open={user !== null}
            onOpenChange={(value) => !value && onClose()}
        >
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Agentes de {user?.name}</DialogTitle>
                    <DialogDescription>
                        Elegí qué agentes puede ver y qué información de cada
                        uno.
                    </DialogDescription>
                </DialogHeader>
                {agents.length === 0 ? (
                    <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                        Tu empresa todavía no tiene agentes registrados.
                    </p>
                ) : (
                    <ul className="max-h-[60vh] divide-y overflow-y-auto rounded-lg border">
                        {agents.map((agent) => {
                            const row = rows.find(
                                (r) => r.agent_id === agent.id,
                            );

                            return (
                                <li key={agent.id} className="space-y-3 p-3">
                                    <label className="flex items-center gap-2 font-medium">
                                        <Checkbox
                                            checked={row !== undefined}
                                            onCheckedChange={(value) =>
                                                toggleAgent(
                                                    agent.id,
                                                    value === true,
                                                )
                                            }
                                        />
                                        {agent.name}
                                    </label>
                                    {row && (
                                        <div className="flex flex-wrap gap-x-4 gap-y-2 pl-6">
                                            {abilities.map((ability) => (
                                                <label
                                                    key={ability.value}
                                                    className="flex items-center gap-1.5 text-sm"
                                                >
                                                    <Checkbox
                                                        checked={
                                                            row[ability.value]
                                                        }
                                                        onCheckedChange={(
                                                            value,
                                                        ) =>
                                                            toggleAbility(
                                                                agent.id,
                                                                ability.value,
                                                                value === true,
                                                            )
                                                        }
                                                    />
                                                    {ability.label}
                                                </label>
                                            ))}
                                            <label className="flex w-full items-center gap-1.5 text-sm">
                                                <Checkbox
                                                    checked={
                                                        row.own_leads_only ??
                                                        false
                                                    }
                                                    onCheckedChange={(value) =>
                                                        setRows((current) =>
                                                            current.map((r) =>
                                                                r.agent_id ===
                                                                agent.id
                                                                    ? {
                                                                          ...r,
                                                                          own_leads_only:
                                                                              value ===
                                                                              true,
                                                                      }
                                                                    : r,
                                                            ),
                                                        )
                                                    }
                                                />
                                                Solo los leads de los que es
                                                responsable (sin acciones,
                                                estadísticas ni difusiones)
                                            </label>
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button
                        onClick={save}
                        disabled={processing || agents.length === 0}
                    >
                        Guardar accesos
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function UserDialog({
    user,
    roles,
    open,
    onClose,
}: {
    user: TenantUser | null;
    roles: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const action = user
        ? UserController.update.form(user.id)
        : UserController.store.form();

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {user ? 'Editar usuario' : 'Nuevo usuario'}
                    </DialogTitle>
                    <DialogDescription>
                        {user
                            ? 'Cambiá los datos o el rol del usuario.'
                            : 'Le enviamos un correo para que defina su contraseña.'}
                    </DialogDescription>
                </DialogHeader>
                <Form
                    {...action}
                    key={user?.id ?? 'new'}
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
                                    defaultValue={user?.name}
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
                                    defaultValue={user?.email}
                                    required
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="role">Rol</Label>
                                <NativeSelect
                                    id="role"
                                    name="role"
                                    defaultValue={user?.role ?? 'viewer'}
                                    options={roles}
                                    disabled={user?.is_current}
                                />
                                {user?.is_current && (
                                    <input
                                        type="hidden"
                                        name="role"
                                        value={user.role ?? ''}
                                    />
                                )}
                                <InputError message={errors.role} />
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
                                    {user ? 'Guardar' : 'Crear usuario'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function UsersIndex({
    users,
    roles,
    agents,
    abilities,
}: {
    users: TenantUser[];
    roles: Option[];
    agents: { id: number; name: string }[];
    abilities: { value: Ability; label: string }[];
}) {
    const [editing, setEditing] = useState<TenantUser | null>(null);
    const [granting, setGranting] = useState<TenantUser | null>(null);
    const [open, setOpen] = useState(false);

    const openDialog = (user: TenantUser | null) => {
        setEditing(user);
        setOpen(true);
    };

    const remove = (user: TenantUser) => {
        if (
            confirm(`¿Eliminar a ${user.name}? Va a perder el acceso al panel.`)
        ) {
            router.delete(UserController.destroy.url(user.id), {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title="Usuarios" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Usuarios"
                        description="Personas de tu equipo con acceso al portal. Los administradores ven todos los agentes; a los lectores les elegís cuáles."
                    />
                    <Button onClick={() => openDialog(null)}>
                        <Plus /> Nuevo usuario
                    </Button>
                </div>

                <ul className="divide-y rounded-xl border">
                    {users.map((user) => (
                        <li
                            key={user.id}
                            className="flex flex-wrap items-center gap-3 px-4 py-3"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate font-medium">
                                    {user.name}
                                    {user.is_current && (
                                        <span className="ml-2 text-xs text-muted-foreground">
                                            (vos)
                                        </span>
                                    )}
                                </p>
                                <p className="truncate text-sm text-muted-foreground">
                                    {user.email}
                                </p>
                            </div>
                            {user.two_factor && (
                                <ShieldCheck
                                    className="size-4 text-muted-foreground"
                                    aria-label="Verificación en dos pasos activa"
                                />
                            )}
                            <Badge variant="secondary">
                                {user.role_label ?? 'Sin rol'}
                            </Badge>
                            {user.role === 'viewer' && (
                                <Badge variant="outline">
                                    {user.agents.length === 1
                                        ? '1 agente'
                                        : `${user.agents.length} agentes`}
                                </Badge>
                            )}
                            <div className="flex gap-1">
                                {user.role === 'viewer' && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => setGranting(user)}
                                        aria-label={`Agentes de ${user.name}`}
                                        title="Agentes que puede ver"
                                    >
                                        <Bot />
                                    </Button>
                                )}
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    onClick={() => openDialog(user)}
                                    aria-label={`Editar a ${user.name}`}
                                >
                                    <Pencil />
                                </Button>
                                {!user.is_current && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        onClick={() => remove(user)}
                                        aria-label={`Eliminar a ${user.name}`}
                                    >
                                        <Trash2 />
                                    </Button>
                                )}
                            </div>
                        </li>
                    ))}
                </ul>
            </div>

            <AgentsDialog
                key={granting?.id ?? 'none'}
                user={granting}
                agents={agents}
                abilities={abilities}
                onClose={() => setGranting(null)}
            />

            <UserDialog
                user={editing}
                roles={roles}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}

UsersIndex.layout = {
    breadcrumbs: [{ title: 'Usuarios', href: index() }],
};
