import { Form, Head } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import ModuleController from '@/actions/App/Http/Controllers/Admin/ModuleController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { NativeSelect } from '@/components/native-select';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { cn } from '@/lib/utils';
import { index } from '@/routes/admin/tenants';

type Module = {
    key: string;
    name: string;
    description: string;
    fields: {
        clave: string;
        etiqueta: string;
        tipo: string;
        min?: number;
        max?: number;
        opcional?: boolean;
    }[];
    active: boolean;
    config: Record<string, number | string | boolean>;
    missing: string[] | null;
};

type Props = {
    tenant: { id: number; name: string };
    modules: Module[] | null;
};

function ModuleFields({
    module,
    errors,
}: {
    module: Module;
    errors: Record<string, string>;
}) {
    const [active, setActive] = useState(module.active);
    const name = `modules[${module.key}]`;

    return (
        <section className="space-y-4 rounded-lg border p-4">
            <div className="flex items-start gap-3">
                <input
                    type="hidden"
                    name={`${name}[active]`}
                    value={active ? '1' : '0'}
                />
                <Checkbox
                    id={module.key}
                    checked={active}
                    onCheckedChange={(value) => setActive(value === true)}
                    className="mt-0.5"
                />
                <div className="grid gap-1">
                    <Label htmlFor={module.key}>{module.name}</Label>
                    <p className="text-sm text-muted-foreground">
                        {module.description}
                    </p>
                </div>
            </div>
            {module.missing && (
                <Alert>
                    <TriangleAlert />
                    <AlertDescription>
                        Está activado, pero todavía no funciona. Necesita:{' '}
                        {module.missing.join('; ')}.
                    </AlertDescription>
                </Alert>
            )}
            <div
                className={active ? 'grid gap-4 pl-7 sm:grid-cols-2' : 'hidden'}
            >
                {module.fields.map((field) => {
                    const id = `${module.key}-${field.clave}`;

                    return (
                        <div
                            key={id}
                            className={cn(
                                'grid content-between gap-2',
                                field.tipo === 'texto' && 'sm:col-span-2',
                            )}
                        >
                            <Label htmlFor={id}>{field.etiqueta}</Label>
                            <div className="grid gap-2">
                                {field.tipo === 'si_no' ? (
                                    <NativeSelect
                                        id={id}
                                        name={`${name}[config][${field.clave}]`}
                                        defaultValue={
                                            module.config[field.clave] === false
                                                ? '0'
                                                : '1'
                                        }
                                        options={[
                                            { value: '1', label: 'Sí' },
                                            { value: '0', label: 'No' },
                                        ]}
                                        className="max-w-32"
                                    />
                                ) : field.tipo === 'texto' ? (
                                    <Input
                                        id={id}
                                        name={`${name}[config][${field.clave}]`}
                                        maxLength={field.max}
                                        required={active && !field.opcional}
                                        defaultValue={String(
                                            module.config[field.clave] ?? '',
                                        )}
                                    />
                                ) : (
                                    <Input
                                        id={id}
                                        name={`${name}[config][${field.clave}]`}
                                        type="number"
                                        step={
                                            field.tipo === 'numero'
                                                ? 'any'
                                                : undefined
                                        }
                                        min={active ? field.min : undefined}
                                        max={active ? field.max : undefined}
                                        required={active}
                                        defaultValue={String(
                                            module.config[field.clave] ?? '',
                                        )}
                                    />
                                )}
                                <InputError
                                    message={
                                        errors[
                                            `modules.${module.key}.config.${field.clave}`
                                        ]
                                    }
                                />
                            </div>
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

export default function TenantModules({ tenant, modules }: Props) {
    return (
        <>
            <Head title={`Módulos de ${tenant.name}`} />
            <div className="max-w-2xl p-4">
                <Heading
                    title={`Módulos de ${tenant.name}`}
                    description="Funciones opcionales de sus agentes de WhatsApp. Los cambios rigen desde el próximo mensaje. Sin módulos activos, el agente responde como siempre."
                />
                {modules === null ? (
                    <Alert>
                        <TriangleAlert />
                        <AlertDescription>
                            No se pudo leer la configuración de los módulos en
                            n8n. Probá de nuevo en unos minutos.
                        </AlertDescription>
                    </Alert>
                ) : (
                    <Form
                        {...ModuleController.update.form(tenant.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {modules.map((module) => (
                                    <ModuleFields
                                        key={module.key}
                                        module={module}
                                        errors={errors}
                                    />
                                ))}
                                <Button disabled={processing}>
                                    Guardar cambios
                                </Button>
                            </>
                        )}
                    </Form>
                )}
            </div>
        </>
    );
}

TenantModules.layout = {
    breadcrumbs: [{ title: 'Empresas', href: index() }],
};
