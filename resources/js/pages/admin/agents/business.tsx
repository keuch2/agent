import { Form, Head } from '@inertiajs/react';
import { TriangleAlert } from 'lucide-react';
import AgentBusinessController from '@/actions/App/Http/Controllers/Admin/AgentBusinessController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/agents';

type Props = {
    agent: { id: number; name: string };
    shared: boolean;
    hasNumbers: boolean;
    data: Record<string, string> | null;
};

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

export default function AgentBusiness({
    agent,
    shared,
    hasNumbers,
    data,
}: Props) {
    return (
        <>
            <Head title={`Datos del negocio de ${agent.name}`} />
            <div className="max-w-2xl p-4">
                <Heading
                    title={`Datos del negocio de ${agent.name}`}
                    description={
                        shared
                            ? 'Lo que el agente común sabe de este negocio. Rige desde el próximo mensaje, sin tocar n8n.'
                            : 'Este agente tiene su propio workflow en n8n: sus datos se editan ahí. Acá solo van las instrucciones propias, que se usan cuando la empresa tiene algún módulo activo.'
                    }
                />
                {data === null || !hasNumbers ? (
                    <Alert>
                        <TriangleAlert />
                        <AlertDescription>
                            {hasNumbers
                                ? 'No se pudieron leer los datos en n8n. Probá de nuevo en unos minutos.'
                                : 'El agente todavía no tiene un Phone Number ID cargado.'}
                        </AlertDescription>
                    </Alert>
                ) : (
                    <Form
                        {...AgentBusinessController.update.form(agent.id)}
                        options={{ preserveScroll: true }}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {shared && (
                                    <>
                                        <div className="grid gap-2">
                                            <Label htmlFor="negocio">
                                                Nombre del negocio
                                            </Label>
                                            <Input
                                                id="negocio"
                                                name="negocio"
                                                defaultValue={data.negocio}
                                                maxLength={120}
                                                required
                                            />
                                            <InputError
                                                message={errors.negocio}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label htmlFor="info_negocio">
                                                Información del negocio
                                            </Label>
                                            <textarea
                                                id="info_negocio"
                                                name="info_negocio"
                                                rows={12}
                                                defaultValue={data.info_negocio}
                                                placeholder="Qué ofrece, horarios, dirección, zonas de entrega, medios de pago, preguntas frecuentes…"
                                                required
                                                className={TEXTAREA}
                                            />
                                            <InputError
                                                message={errors.info_negocio}
                                            />
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="grid gap-2">
                                                <Label htmlFor="email_derivacion">
                                                    Email del equipo
                                                </Label>
                                                <Input
                                                    id="email_derivacion"
                                                    name="email_derivacion"
                                                    type="email"
                                                    defaultValue={
                                                        data.email_derivacion
                                                    }
                                                    required
                                                />
                                                <InputError
                                                    message={
                                                        errors.email_derivacion
                                                    }
                                                />
                                            </div>
                                            <div className="grid gap-2">
                                                <Label htmlFor="whatsapp_derivacion">
                                                    WhatsApp del equipo
                                                    (opcional)
                                                </Label>
                                                <Input
                                                    id="whatsapp_derivacion"
                                                    name="whatsapp_derivacion"
                                                    defaultValue={
                                                        data.whatsapp_derivacion
                                                    }
                                                    placeholder="595981123456"
                                                    inputMode="numeric"
                                                />
                                                <InputError
                                                    message={
                                                        errors.whatsapp_derivacion
                                                    }
                                                />
                                            </div>
                                        </div>
                                    </>
                                )}
                                <div className="grid gap-2">
                                    <Label htmlFor="instrucciones">
                                        Instrucciones propias de este negocio
                                        (opcional)
                                    </Label>
                                    <textarea
                                        id="instrucciones"
                                        name="instrucciones"
                                        rows={6}
                                        defaultValue={data.instrucciones}
                                        placeholder="Reglas que se suman a las del agente: trato, qué ofrecer primero, qué no decir…"
                                        className={TEXTAREA}
                                    />
                                    <InputError
                                        message={errors.instrucciones}
                                    />
                                </div>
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

AgentBusiness.layout = {
    breadcrumbs: [{ title: 'Agentes', href: index() }],
};
