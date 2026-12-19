import { Head, Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { TemplatePreview } from '@/components/portal/template-preview';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index, store } from '@/routes/broadcasts/templates';
import type { BroadcastAgent } from './index';

type ButtonRow = { type: string; text: string; url: string; phone: string };

type Props = {
    agents: BroadcastAgent[];
    languages: Record<string, string>;
    buttonTypes: Record<string, string>;
};

const TEXTAREA =
    'w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 md:text-sm dark:bg-input/30';

/** "Promo de Verano!" -> "promo_de_verano" (what Meta accepts as a name). */
function slug(value: string): string {
    return value
        .toLowerCase()
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^a-z0-9]+/g, '_')
        .replace(/^_+/, '');
}

function variableCount(text: string): number {
    const numbers = [...text.matchAll(/\{\{\s*(\d+)\s*\}\}/g)].map((m) =>
        Number(m[1]),
    );

    return numbers.length === 0 ? 0 : Math.max(...numbers);
}

export default function TemplateCreate({
    agents,
    languages,
    buttonTypes,
}: Props) {
    const form = useForm<{
        agent_id: number | string;
        name: string;
        language: string;
        category: string;
        header: string;
        body: string;
        examples: string[];
        footer: string;
        buttons: ButtonRow[];
    }>({
        agent_id: agents[0]?.id ?? '',
        name: '',
        language: 'es',
        category: 'MARKETING',
        header: '',
        body: '',
        examples: [],
        footer: '',
        buttons: [],
    });
    const { data, setData, errors, processing } = form;
    const errorOf = (key: string) => (errors as Record<string, string>)[key];
    const count = Math.min(variableCount(data.body), 20);
    const examples = Array.from(
        { length: count },
        (_, i) => data.examples[i] ?? '',
    );

    const setButton = (i: number, change: Partial<ButtonRow>) =>
        setData(
            'buttons',
            data.buttons.map((b, j) => (j === i ? { ...b, ...change } : b)),
        );

    const addVariable = () =>
        setData('body', `${data.body}{{${variableCount(data.body) + 1}}}`);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((values) => ({ ...values, examples }));
        form.post(store.url(), { preserveScroll: true });
    };

    if (agents.length === 0) {
        return (
            <div className="p-4">
                <Alert>
                    <AlertTitle>
                        Falta conectar la cuenta de WhatsApp Business
                    </AlertTitle>
                    <AlertDescription>
                        Para crear plantillas, el agente necesita su cuenta de
                        WhatsApp Business conectada. Pedíselo a Mister Co.
                    </AlertDescription>
                </Alert>
            </div>
        );
    }

    return (
        <>
            <Head title="Nueva plantilla" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Nueva plantilla"
                    description="Al guardarla se envía a Meta para su revisión. Suele aprobarse en minutos; a veces tarda hasta un día."
                />

                <form
                    onSubmit={submit}
                    className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]"
                >
                    <div className="space-y-5">
                        {errorOf('meta') && (
                            <Alert variant="destructive">
                                <AlertTitle>Meta rechazó el envío</AlertTitle>
                                <AlertDescription>
                                    {errorOf('meta')}
                                </AlertDescription>
                            </Alert>
                        )}

                        <div className="grid gap-4 sm:grid-cols-2">
                            {agents.length > 1 && (
                                <div className="grid gap-1.5 sm:col-span-2">
                                    <Label htmlFor="agent_id">Agente</Label>
                                    <NativeSelect
                                        id="agent_id"
                                        value={data.agent_id}
                                        onChange={(e) =>
                                            setData('agent_id', e.target.value)
                                        }
                                        options={agents.map((a) => ({
                                            value: a.id,
                                            label: a.name,
                                        }))}
                                    />
                                    <InputError message={errors.agent_id} />
                                </div>
                            )}
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="name">Nombre</Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', slug(e.target.value))
                                    }
                                    placeholder="promo_verano"
                                    className="font-mono"
                                    maxLength={512}
                                    autoComplete="off"
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    Solo lo ves vos: minúsculas, números y
                                    guiones bajos.
                                </p>
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="category">Categoría</Label>
                                <NativeSelect
                                    id="category"
                                    value={data.category}
                                    onChange={(e) =>
                                        setData('category', e.target.value)
                                    }
                                    options={[
                                        {
                                            value: 'MARKETING',
                                            label: 'Marketing (promociones, novedades)',
                                        },
                                        {
                                            value: 'UTILITY',
                                            label: 'Utilidad (avisos de un pedido o turno)',
                                        },
                                    ]}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Meta puede cambiarla si considera que el
                                    mensaje es de otra categoría.
                                </p>
                                <InputError message={errors.category} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="language">Idioma</Label>
                                <NativeSelect
                                    id="language"
                                    value={data.language}
                                    onChange={(e) =>
                                        setData('language', e.target.value)
                                    }
                                    options={Object.entries(languages).map(
                                        ([value, label]) => ({ value, label }),
                                    )}
                                />
                                <InputError message={errors.language} />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label htmlFor="header">
                                Encabezado (opcional)
                            </Label>
                            <Input
                                id="header"
                                value={data.header}
                                onChange={(e) =>
                                    setData('header', e.target.value)
                                }
                                maxLength={60}
                                autoComplete="off"
                            />
                            <InputError message={errors.header} />
                        </div>

                        <div className="grid gap-1.5">
                            <div className="flex items-center justify-between">
                                <Label htmlFor="body">Mensaje</Label>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addVariable}
                                >
                                    <Plus /> Variable
                                </Button>
                            </div>
                            <textarea
                                id="body"
                                value={data.body}
                                onChange={(e) =>
                                    setData('body', e.target.value)
                                }
                                rows={7}
                                maxLength={1024}
                                required
                                className={TEXTAREA}
                                placeholder={
                                    'Hola {{1}}, esta semana tenemos una promo especial para vos…'
                                }
                            />
                            <p className="text-xs text-muted-foreground">
                                Las variables ({'{{1}}'}, {'{{2}}'}…) se
                                reemplazan en cada envío por un dato del lead,
                                como su nombre. Formato de WhatsApp: *negrita*,
                                _cursiva_. {data.body.length}/1024
                            </p>
                            <InputError message={errors.body} />
                        </div>

                        {count > 0 && (
                            <div className="grid gap-2">
                                <Label>Ejemplo de cada variable</Label>
                                <p className="text-xs text-muted-foreground">
                                    Meta los pide para revisar la plantilla. No
                                    se envían a nadie.
                                </p>
                                {examples.map((example, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center gap-2"
                                    >
                                        <span className="w-12 shrink-0 font-mono text-sm text-muted-foreground">{`{{${i + 1}}}`}</span>
                                        <Input
                                            value={example}
                                            maxLength={100}
                                            aria-label={`Ejemplo de la variable ${i + 1}`}
                                            placeholder={
                                                i === 0 ? 'Juan' : 'Ejemplo'
                                            }
                                            onChange={(e) =>
                                                setData(
                                                    'examples',
                                                    examples.map((v, j) =>
                                                        j === i
                                                            ? e.target.value
                                                            : v,
                                                    ),
                                                )
                                            }
                                        />
                                    </div>
                                ))}
                                <InputError
                                    message={
                                        errors.examples ??
                                        examples
                                            .map((_, i) =>
                                                errorOf(`examples.${i}`),
                                            )
                                            .find(Boolean)
                                    }
                                />
                            </div>
                        )}

                        <div className="grid gap-1.5">
                            <Label htmlFor="footer">Pie (opcional)</Label>
                            <Input
                                id="footer"
                                value={data.footer}
                                onChange={(e) =>
                                    setData('footer', e.target.value)
                                }
                                maxLength={60}
                                placeholder="Respondé BAJA para no recibir más mensajes"
                                autoComplete="off"
                            />
                            <InputError message={errors.footer} />
                        </div>

                        <div className="grid gap-2">
                            <Label>Botones (opcional, hasta 3)</Label>
                            {data.buttons.map((button, i) => (
                                <div
                                    key={i}
                                    className="grid gap-2 rounded-lg border p-3 sm:grid-cols-[11rem_minmax(0,1fr)_auto]"
                                >
                                    <NativeSelect
                                        aria-label="Tipo de botón"
                                        value={button.type}
                                        onChange={(e) =>
                                            setButton(i, {
                                                type: e.target.value,
                                            })
                                        }
                                        options={Object.entries(
                                            buttonTypes,
                                        ).map(([value, label]) => ({
                                            value,
                                            label,
                                        }))}
                                    />
                                    <div className="grid gap-2">
                                        <Input
                                            value={button.text}
                                            maxLength={25}
                                            placeholder="Texto del botón"
                                            aria-label="Texto del botón"
                                            onChange={(e) =>
                                                setButton(i, {
                                                    text: e.target.value,
                                                })
                                            }
                                        />
                                        {button.type === 'URL' && (
                                            <Input
                                                value={button.url}
                                                type="url"
                                                placeholder="https://tusitio.com"
                                                aria-label="Enlace"
                                                onChange={(e) =>
                                                    setButton(i, {
                                                        url: e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                        {button.type === 'PHONE_NUMBER' && (
                                            <Input
                                                value={button.phone}
                                                type="tel"
                                                placeholder="595981123456"
                                                aria-label="Teléfono"
                                                onChange={(e) =>
                                                    setButton(i, {
                                                        phone: e.target.value,
                                                    })
                                                }
                                            />
                                        )}
                                        <InputError
                                            message={
                                                errorOf(`buttons.${i}.text`) ??
                                                errorOf(`buttons.${i}.url`) ??
                                                errorOf(`buttons.${i}.phone`)
                                            }
                                        />
                                    </div>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Quitar botón"
                                        onClick={() =>
                                            setData(
                                                'buttons',
                                                data.buttons.filter(
                                                    (_, j) => j !== i,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            ))}
                            {data.buttons.length < 3 && (
                                <div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            setData('buttons', [
                                                ...data.buttons,
                                                {
                                                    type: 'QUICK_REPLY',
                                                    text: '',
                                                    url: '',
                                                    phone: '',
                                                },
                                            ])
                                        }
                                    >
                                        <Plus /> Agregar botón
                                    </Button>
                                </div>
                            )}
                            <InputError message={errors.buttons} />
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <Button disabled={processing}>
                                Enviar a Meta para aprobación
                            </Button>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Cancelar</Link>
                            </Button>
                        </div>
                    </div>

                    <aside className="space-y-2 lg:sticky lg:top-4">
                        <p className="text-sm font-medium">
                            Así lo va a ver el lead
                        </p>
                        <TemplatePreview
                            preview={{
                                header: data.header || null,
                                media: null,
                                body: data.body,
                                footer: data.footer || null,
                                buttons: data.buttons,
                            }}
                            values={{ body: examples }}
                        />
                        <p className="text-xs text-muted-foreground">
                            Para un encabezado con imagen, video o documento,
                            creá la plantilla en WhatsApp Manager: aparece acá
                            al actualizar y se puede usar en una difusión.
                        </p>
                    </aside>
                </form>
            </div>
        </>
    );
}

TemplateCreate.layout = {
    breadcrumbs: [
        { title: 'Plantillas WhatsApp', href: index() },
        { title: 'Nueva plantilla', href: '#' },
    ],
};
