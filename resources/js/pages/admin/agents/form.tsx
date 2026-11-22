import { Form, Head } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import AgentController from '@/actions/App/Http/Controllers/Admin/AgentController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Separator } from '@/components/ui/separator';
import { index } from '@/routes/admin/agents';
import type { Option } from '@/types';

type PhoneNumber = { phone_number_id: string; display_phone: string | null };

type Row = PhoneNumber & { key: number };

let nextKey = 0;
const row = (number: PhoneNumber): Row => ({ ...number, key: nextKey++ });

type Props = {
    agent?: {
        id: number;
        tenant_id: number;
        name: string;
        workflow_id: string;
        status: string;
        phone_numbers: PhoneNumber[];
    };
    tenants: { id: number; name: string }[];
    statuses: Option[];
};

export default function AgentForm({ agent, tenants, statuses }: Props) {
    const editing = agent !== undefined;
    const action = editing
        ? AgentController.update.form(agent.id)
        : AgentController.store.form();
    const [numbers, setNumbers] = useState<Row[]>(() =>
        (agent?.phone_numbers.length
            ? agent.phone_numbers
            : [{ phone_number_id: '', display_phone: '' }]
        ).map(row),
    );

    return (
        <>
            <Head title={editing ? agent.name : 'Registrar agente'} />
            <div className="max-w-2xl p-4">
                <Heading
                    title={editing ? agent.name : 'Registrar agente'}
                    description="El agente se crea y se edita en n8n. Acá se vincula con la empresa que va a ver su actividad en el portal."
                />

                <Form
                    {...action}
                    options={{ preserveScroll: true }}
                    className="space-y-6"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="name">Nombre visible</Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={agent?.name}
                                        placeholder="Atención al cliente"
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="tenant_id">Empresa</Label>
                                    <NativeSelect
                                        id="tenant_id"
                                        name="tenant_id"
                                        defaultValue={agent?.tenant_id ?? ''}
                                        placeholder="Elegí una empresa"
                                        required
                                        options={tenants.map((t) => ({
                                            value: t.id,
                                            label: t.name,
                                        }))}
                                    />
                                    {editing && (
                                        <p className="text-xs text-muted-foreground">
                                            Si lo pasás a otra empresa, los
                                            lectores de la empresa anterior
                                            pierden el acceso.
                                        </p>
                                    )}
                                    <InputError message={errors.tenant_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="workflow_id">
                                        ID del workflow en n8n
                                    </Label>
                                    <Input
                                        id="workflow_id"
                                        name="workflow_id"
                                        defaultValue={agent?.workflow_id}
                                        placeholder="AgenteMisterCo01"
                                        className="font-mono"
                                        required
                                    />
                                    <InputError message={errors.workflow_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="status">Estado</Label>
                                    <NativeSelect
                                        id="status"
                                        name="status"
                                        defaultValue={agent?.status ?? 'active'}
                                        options={statuses}
                                    />
                                    <InputError message={errors.status} />
                                </div>
                            </div>

                            <Separator />
                            <Heading
                                variant="small"
                                title="Números de WhatsApp"
                                description="Phone Number ID de Meta (nodo WhatsApp Trigger o WhatsApp Manager). Al pasar del número de prueba al definitivo, agregá el nuevo y dejá el anterior para conservar el historial."
                            />
                            <div className="space-y-3">
                                {numbers.map((number, i) => (
                                    <div
                                        key={number.key}
                                        className="flex flex-wrap items-start gap-2"
                                    >
                                        <div className="grid min-w-48 flex-1 gap-1">
                                            <Input
                                                name={`phone_numbers[${i}][phone_number_id]`}
                                                defaultValue={
                                                    number.phone_number_id
                                                }
                                                placeholder="Phone Number ID"
                                                inputMode="numeric"
                                                className="font-mono"
                                                aria-label="Phone Number ID"
                                            />
                                            <InputError
                                                message={
                                                    errors[
                                                        `phone_numbers.${i}.phone_number_id`
                                                    ]
                                                }
                                            />
                                        </div>
                                        <Input
                                            name={`phone_numbers[${i}][display_phone]`}
                                            defaultValue={
                                                number.display_phone ?? ''
                                            }
                                            placeholder="+595 9xx xxx xxx"
                                            className="min-w-40 flex-1"
                                            aria-label="Número visible"
                                        />
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() =>
                                                setNumbers(
                                                    numbers.filter(
                                                        (_, j) => j !== i,
                                                    ),
                                                )
                                            }
                                            aria-label="Quitar número"
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                ))}
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setNumbers([
                                            ...numbers,
                                            row({
                                                phone_number_id: '',
                                                display_phone: '',
                                            }),
                                        ])
                                    }
                                >
                                    <Plus /> Agregar número
                                </Button>
                            </div>

                            <Button disabled={processing}>
                                {editing
                                    ? 'Guardar cambios'
                                    : 'Registrar agente'}
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

AgentForm.layout = {
    breadcrumbs: [{ title: 'Agentes', href: index() }],
};
