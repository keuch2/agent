import { Form, Head, Link } from '@inertiajs/react';
import { Blocks, Users } from 'lucide-react';
import TenantController from '@/actions/App/Http/Controllers/Admin/TenantController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { store as startSupport } from '@/routes/admin/support';
import { index } from '@/routes/admin/tenants';
import { edit as editModules } from '@/routes/admin/tenants/modules';

type Tenant = {
    id: number;
    name: string;
    legal_name: string | null;
    ruc: string | null;
    timezone: string;
    status: string;
    business_hours: BusinessHours;
    ai_credits_monthly: number | null;
};

type BusinessHours = { days: number[]; start: string; end: string };

const WEEKDAYS = [
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
    'Domingo',
];

type Props = {
    tenant?: Tenant;
    defaultBusinessHours: BusinessHours;
    statuses: { value: string; label: string }[];
    timezones: string[];
};

function Field({
    id,
    label,
    error,
    hint,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    hint?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {hint && <p className="text-xs text-muted-foreground">{hint}</p>}
            <InputError message={error} />
        </div>
    );
}

export default function TenantForm({
    tenant,
    defaultBusinessHours,
    statuses,
    timezones,
}: Props) {
    const editing = tenant !== undefined;
    const hours = tenant?.business_hours ?? defaultBusinessHours;
    const action = editing
        ? TenantController.update.form(tenant.id)
        : TenantController.store.form();

    return (
        <>
            <Head title={editing ? tenant.name : 'Nueva empresa'} />
            <div className="max-w-2xl p-4">
                <Heading
                    title={editing ? tenant.name : 'Nueva empresa'}
                    description={
                        editing
                            ? 'Datos de la empresa, horario de atención y estado'
                            : 'Al guardar, el administrador recibe un correo para definir su contraseña'
                    }
                />

                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6 sm:grid-cols-2">
                                <Field
                                    id="name"
                                    label="Nombre comercial"
                                    error={errors.name}
                                >
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={tenant?.name}
                                        required
                                    />
                                </Field>
                                <Field
                                    id="legal_name"
                                    label="Razón social"
                                    error={errors.legal_name}
                                >
                                    <Input
                                        id="legal_name"
                                        name="legal_name"
                                        defaultValue={tenant?.legal_name ?? ''}
                                    />
                                </Field>
                                <Field id="ruc" label="RUC" error={errors.ruc}>
                                    <Input
                                        id="ruc"
                                        name="ruc"
                                        defaultValue={tenant?.ruc ?? ''}
                                        placeholder="80012345-6"
                                        inputMode="numeric"
                                    />
                                </Field>
                                <Field
                                    id="timezone"
                                    label="Zona horaria"
                                    error={errors.timezone}
                                >
                                    <NativeSelect
                                        id="timezone"
                                        name="timezone"
                                        defaultValue={
                                            tenant?.timezone ??
                                            'America/Asuncion'
                                        }
                                        options={timezones.map((tz) => ({
                                            value: tz,
                                            label: tz,
                                        }))}
                                    />
                                </Field>
                                {editing && (
                                    <Field
                                        id="status"
                                        label="Estado"
                                        error={errors.status}
                                    >
                                        <NativeSelect
                                            id="status"
                                            name="status"
                                            defaultValue={tenant.status}
                                            options={statuses}
                                        />
                                    </Field>
                                )}
                            </div>

                            <Separator />
                            <Heading
                                variant="small"
                                title="Horario de atención del equipo"
                                description="Se usa para medir cuántos mensajes llegan fuera de horario"
                            />
                            <div className="space-y-4">
                                <div className="flex flex-wrap gap-x-4 gap-y-2">
                                    {WEEKDAYS.map((day, i) => (
                                        <label
                                            key={day}
                                            className="flex items-center gap-1.5 text-sm"
                                        >
                                            <Checkbox
                                                name="business_hours[days][]"
                                                value={String(i + 1)}
                                                defaultChecked={hours.days.includes(
                                                    i + 1,
                                                )}
                                            />
                                            {day}
                                        </label>
                                    ))}
                                </div>
                                <div className="grid max-w-sm grid-cols-2 gap-4">
                                    <Field
                                        id="bh_start"
                                        label="Desde"
                                        error={errors['business_hours.start']}
                                    >
                                        <Input
                                            id="bh_start"
                                            name="business_hours[start]"
                                            type="time"
                                            defaultValue={hours.start}
                                            required
                                        />
                                    </Field>
                                    <Field
                                        id="bh_end"
                                        label="Hasta"
                                        error={errors['business_hours.end']}
                                    >
                                        <Input
                                            id="bh_end"
                                            name="business_hours[end]"
                                            type="time"
                                            defaultValue={hours.end}
                                            required
                                        />
                                    </Field>
                                </div>
                                <InputError
                                    message={errors['business_hours.days']}
                                />
                            </div>

                            <Separator />
                            <Heading
                                variant="small"
                                title="Créditos de IA"
                                description="Cupo mensual de uso de Claude para todos los agentes de la empresa. 1 crédito = US$ 0,01 de costo real. Se renueva el día 1 de cada mes; al agotarse, el agente deriva los mensajes a una persona."
                            />
                            <div className="max-w-xs">
                                <Field
                                    id="ai_credits_monthly"
                                    label="Créditos de IA por mes"
                                    error={errors.ai_credits_monthly}
                                    hint="Vacío = sin límite"
                                >
                                    <Input
                                        id="ai_credits_monthly"
                                        name="ai_credits_monthly"
                                        type="number"
                                        min={0}
                                        step={1}
                                        inputMode="numeric"
                                        defaultValue={
                                            tenant?.ai_credits_monthly ?? ''
                                        }
                                    />
                                </Field>
                            </div>

                            {!editing && (
                                <>
                                    <Separator />
                                    <Heading
                                        variant="small"
                                        title="Administrador de la empresa"
                                        description="Primer usuario del panel; después puede dar de alta al resto del equipo"
                                    />
                                    <div className="grid gap-6 sm:grid-cols-2">
                                        <Field
                                            id="admin_name"
                                            label="Nombre"
                                            error={errors.admin_name}
                                        >
                                            <Input
                                                id="admin_name"
                                                name="admin_name"
                                                required
                                                autoComplete="off"
                                            />
                                        </Field>
                                        <Field
                                            id="admin_email"
                                            label="Correo"
                                            error={errors.admin_email}
                                        >
                                            <Input
                                                id="admin_email"
                                                name="admin_email"
                                                type="email"
                                                required
                                                autoComplete="off"
                                            />
                                        </Field>
                                    </div>
                                </>
                            )}

                            <div className="flex flex-wrap gap-2">
                                <Button disabled={processing}>
                                    {editing
                                        ? 'Guardar cambios'
                                        : 'Crear empresa'}
                                </Button>
                                {editing && (
                                    <Button variant="outline" asChild>
                                        <Link href={editModules(tenant.id)}>
                                            <Blocks /> Módulos
                                        </Link>
                                    </Button>
                                )}
                                {editing && (
                                    <Button variant="outline" asChild>
                                        <Link
                                            href={startSupport(tenant.id)}
                                            data={{ to: 'users' }}
                                            as="button"
                                        >
                                            <Users /> Usuarios y accesos
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

TenantForm.layout = {
    breadcrumbs: [{ title: 'Empresas', href: index() }],
};
