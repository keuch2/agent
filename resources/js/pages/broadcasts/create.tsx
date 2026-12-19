import { Head, Link, router, useForm } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { TemplatePreview } from '@/components/portal/template-preview';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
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
import { formatNumber } from '@/lib/format';
import { cn } from '@/lib/utils';
import { create, store } from '@/routes/broadcasts';
import {
    create as createTemplate,
    index as templatesIndex,
} from '@/routes/broadcasts/templates';
import type { BroadcastAgent, Template } from './templates/index';

type Variable = { source: string; value: string };

type Props = {
    agents: BroadcastAgent[];
    templates: Template[];
    tags: { id: number; name: string }[];
    sources: Record<string, string>;
    audience: { agent: number | null; count: number | null };
};

const SAMPLES: Record<string, string> = {
    name: 'Juan Pérez',
    first_name: 'Juan',
    company: 'Empresa del lead',
    interest: 'Servicio de interés',
    email: 'juan@correo.com',
};

function variables(count: number, current: Variable[]): Variable[] {
    return Array.from(
        { length: count },
        (_, i) =>
            current[i] ?? {
                source: i === 0 ? 'first_name' : 'text',
                value: '',
            },
    );
}

function TagPicker({
    tags,
    value,
    onChange,
}: {
    tags: Props['tags'];
    value: number[];
    onChange: (ids: number[]) => void;
}) {
    return (
        <div className="flex flex-wrap gap-1.5">
            {tags.map((tag) => {
                const on = value.includes(tag.id);

                return (
                    <button
                        key={tag.id}
                        type="button"
                        aria-pressed={on}
                        onClick={() =>
                            onChange(
                                on
                                    ? value.filter((id) => id !== tag.id)
                                    : [...value, tag.id],
                            )
                        }
                        className={cn(
                            'rounded-full border px-3 py-1 text-sm transition-colors hover:bg-muted',
                            on &&
                                'border-foreground bg-foreground text-background hover:bg-foreground/90',
                        )}
                    >
                        {tag.name}
                    </button>
                );
            })}
        </div>
    );
}

function VariableRows({
    label,
    rows,
    sources,
    onChange,
    error,
}: {
    label: string;
    rows: Variable[];
    sources: Record<string, string>;
    onChange: (rows: Variable[]) => void;
    error?: string;
}) {
    if (rows.length === 0) {
        return null;
    }

    const set = (i: number, change: Partial<Variable>) =>
        onChange(rows.map((row, j) => (j === i ? { ...row, ...change } : row)));

    return (
        <div className="grid gap-2">
            <Label>{label}</Label>
            {rows.map((row, i) => (
                <div
                    key={i}
                    className="grid items-center gap-2 sm:grid-cols-[3rem_12rem_minmax(0,1fr)]"
                >
                    <span className="font-mono text-sm text-muted-foreground">{`{{${i + 1}}}`}</span>
                    <NativeSelect
                        aria-label={`Origen de la variable ${i + 1}`}
                        value={row.source}
                        onChange={(e) => set(i, { source: e.target.value })}
                        options={Object.entries(sources).map(
                            ([value, text]) => ({ value, label: text }),
                        )}
                    />
                    <Input
                        value={row.value}
                        maxLength={200}
                        aria-label={
                            row.source === 'text'
                                ? `Texto de la variable ${i + 1}`
                                : `Texto si el lead no tiene ese dato (variable ${i + 1})`
                        }
                        placeholder={
                            row.source === 'text'
                                ? 'Texto que va en todos los mensajes'
                                : 'Si el lead no tiene ese dato, usar… (ej.: cliente)'
                        }
                        onChange={(e) => set(i, { value: e.target.value })}
                    />
                </div>
            ))}
            <InputError message={error} />
        </div>
    );
}

export default function BroadcastCreate({
    agents,
    templates,
    tags,
    sources,
    audience,
}: Props) {
    const usable = agents.filter((a) => a.configured);
    const initialTemplate = useMemo(() => {
        const id = Number(
            new URLSearchParams(window.location.search).get('template'),
        );

        return templates.find((t) => t.id === id && !t.unsupported) ?? null;
    }, [templates]);

    const form = useForm<{
        agent_id: number | '';
        template_id: number | '';
        phone_number_id: string;
        name: string;
        tags: number[];
        match: 'any' | 'all';
        exclude: number[];
        header_variables: Variable[];
        body_variables: Variable[];
        media_url: string;
        expected: number;
    }>({
        agent_id: audience.agent ?? '',
        template_id: initialTemplate?.id ?? '',
        phone_number_id:
            agents.find((a) => a.id === audience.agent)?.numbers[0]?.id ?? '',
        name: '',
        tags: [],
        match: 'any',
        exclude: [],
        header_variables: variables(initialTemplate?.variables.header ?? 0, []),
        body_variables: variables(initialTemplate?.variables.body ?? 0, []),
        media_url: '',
        expected: 0,
    });
    const { data, setData, errors, processing } = form;
    const [confirming, setConfirming] = useState(false);
    const [counting, setCounting] = useState(false);
    const [everyone, setEveryone] = useState(true);

    const agent = agents.find((a) => a.id === data.agent_id);
    const agentTemplates = templates.filter(
        (t) => t.agent_id === data.agent_id,
    );
    const template = templates.find((t) => t.id === data.template_id) ?? null;
    const segmentTags = everyone ? [] : data.tags;
    const segmentKey = JSON.stringify([
        data.agent_id,
        segmentTags,
        data.match,
        data.exclude,
    ]);

    // The number of recipients comes from the server for the current segment.
    useEffect(() => {
        if (data.agent_id === '') {
            return;
        }

        router.reload({
            only: ['audience'],
            data: {
                agent: data.agent_id,
                tags: segmentTags,
                match: data.match,
                exclude: data.exclude,
            },
            onStart: () => setCounting(true),
            onFinish: () => setCounting(false),
        });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [segmentKey]);

    const count = audience.count ?? 0;
    const variableError =
        errors.body_variables ??
        Object.entries(errors as Record<string, string>).find(([key]) =>
            /_variables\.\d+\.value$/.test(key),
        )?.[1];
    const fill = (rows: Variable[]) =>
        rows.map((row) =>
            row.source === 'text' ? row.value : SAMPLES[row.source],
        );
    const ready =
        template !== null &&
        data.name.trim() !== '' &&
        count > 0 &&
        !counting &&
        (everyone || data.tags.length > 0) &&
        [...data.header_variables, ...data.body_variables].every(
            (v) => v.value.trim() !== '',
        ) &&
        (template.variables.media === null || data.media_url.trim() !== '');

    const chooseTemplate = (id: number | '') => {
        const next = templates.find((t) => t.id === id);
        setData((current) => ({
            ...current,
            template_id: id,
            header_variables: variables(next?.variables.header ?? 0, []),
            body_variables: variables(next?.variables.body ?? 0, []),
            media_url: '',
        }));
    };

    const send = () => {
        form.transform((values) => ({
            ...values,
            tags: segmentTags,
            expected: count,
        }));
        form.post(store.url(), {
            preserveScroll: true,
            onFinish: () => setConfirming(false),
        });
    };

    if (usable.length === 0) {
        return (
            <div className="p-4">
                <Alert>
                    <AlertTitle>
                        Falta conectar la cuenta de WhatsApp Business
                    </AlertTitle>
                    <AlertDescription>
                        Para enviar difusiones, el agente necesita su cuenta de
                        WhatsApp Business conectada. Pedíselo a Mister Co.
                    </AlertDescription>
                </Alert>
            </div>
        );
    }

    return (
        <>
            <Head title="Realizar difusión" />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title="Realizar difusión"
                    description="Enviá una plantilla aprobada a todos tus leads de WhatsApp o a un grupo por etiquetas."
                />

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_24rem]">
                    <div className="space-y-8">
                        <section className="space-y-4">
                            <h2 className="font-medium">1. Qué enviar</h2>
                            {agents.length > 1 && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="agent_id">Agente</Label>
                                    <NativeSelect
                                        id="agent_id"
                                        value={data.agent_id}
                                        onChange={(e) => {
                                            const id = Number(e.target.value);
                                            setData((current) => ({
                                                ...current,
                                                agent_id: id,
                                                template_id: '',
                                                header_variables: [],
                                                body_variables: [],
                                                phone_number_id:
                                                    agents.find(
                                                        (a) => a.id === id,
                                                    )?.numbers[0]?.id ?? '',
                                            }));
                                        }}
                                        options={usable.map((a) => ({
                                            value: a.id,
                                            label: a.name,
                                        }))}
                                    />
                                    <InputError message={errors.agent_id} />
                                </div>
                            )}
                            {agent && agent.numbers.length > 1 && (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="phone_number_id">
                                        Número que envía
                                    </Label>
                                    <NativeSelect
                                        id="phone_number_id"
                                        value={data.phone_number_id}
                                        onChange={(e) =>
                                            setData(
                                                'phone_number_id',
                                                e.target.value,
                                            )
                                        }
                                        options={agent.numbers.map((n) => ({
                                            value: n.id,
                                            label: n.label,
                                        }))}
                                    />
                                </div>
                            )}
                            <InputError message={errors.phone_number_id} />
                            <div className="grid gap-1.5">
                                <Label htmlFor="template_id">Plantilla</Label>
                                {agentTemplates.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        Este agente no tiene plantillas
                                        aprobadas.{' '}
                                        <Link
                                            href={createTemplate()}
                                            className="underline underline-offset-2"
                                        >
                                            Crear una plantilla
                                        </Link>{' '}
                                        o{' '}
                                        <Link
                                            href={templatesIndex()}
                                            className="underline underline-offset-2"
                                        >
                                            ver el estado de las enviadas
                                        </Link>
                                        .
                                    </p>
                                ) : (
                                    <NativeSelect
                                        id="template_id"
                                        value={data.template_id}
                                        placeholder="Elegí una plantilla aprobada"
                                        onChange={(e) =>
                                            chooseTemplate(
                                                e.target.value === ''
                                                    ? ''
                                                    : Number(e.target.value),
                                            )
                                        }
                                        options={agentTemplates
                                            .filter((t) => !t.unsupported)
                                            .map((t) => ({
                                                value: t.id,
                                                label: `${t.name} (${t.category_label}, ${t.language})`,
                                            }))}
                                    />
                                )}
                                <InputError message={errors.template_id} />
                            </div>
                            {template && (
                                <>
                                    <VariableRows
                                        label="Variables del encabezado"
                                        rows={data.header_variables}
                                        sources={sources}
                                        onChange={(rows) =>
                                            setData('header_variables', rows)
                                        }
                                    />
                                    <VariableRows
                                        label="Variables del mensaje"
                                        rows={data.body_variables}
                                        sources={sources}
                                        onChange={(rows) =>
                                            setData('body_variables', rows)
                                        }
                                        error={variableError}
                                    />
                                    {template.variables.media && (
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="media_url">
                                                Enlace del archivo del
                                                encabezado
                                            </Label>
                                            <Input
                                                id="media_url"
                                                type="url"
                                                value={data.media_url}
                                                placeholder="https://…"
                                                onChange={(e) =>
                                                    setData(
                                                        'media_url',
                                                        e.target.value,
                                                    )
                                                }
                                            />
                                            <p className="text-xs text-muted-foreground">
                                                Tiene que ser un enlace público
                                                y directo al archivo (
                                                {template.variables.media ===
                                                'image'
                                                    ? 'JPG o PNG'
                                                    : template.variables
                                                            .media === 'video'
                                                      ? 'MP4'
                                                      : 'PDF'}
                                                ).
                                            </p>
                                            <InputError
                                                message={errors.media_url}
                                            />
                                        </div>
                                    )}
                                </>
                            )}
                        </section>

                        <section className="space-y-4">
                            <h2 className="font-medium">2. A quién</h2>
                            <div className="grid gap-2">
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="scope"
                                        checked={everyone}
                                        onChange={() => setEveryone(true)}
                                    />
                                    Todos los leads de WhatsApp
                                </label>
                                <label className="flex items-center gap-2 text-sm">
                                    <input
                                        type="radio"
                                        name="scope"
                                        checked={!everyone}
                                        disabled={tags.length === 0}
                                        onChange={() => setEveryone(false)}
                                    />
                                    Solo los que tienen estas etiquetas
                                    {tags.length === 0 &&
                                        ' (todavía no creaste etiquetas en Leads)'}
                                </label>
                            </div>
                            {!everyone && (
                                <div className="space-y-3 pl-6">
                                    <TagPicker
                                        tags={tags}
                                        value={data.tags}
                                        onChange={(ids) => setData('tags', ids)}
                                    />
                                    {data.tags.length > 1 && (
                                        <label className="flex items-center gap-2 text-sm">
                                            <Checkbox
                                                checked={data.match === 'all'}
                                                onCheckedChange={(checked) =>
                                                    setData(
                                                        'match',
                                                        checked === true
                                                            ? 'all'
                                                            : 'any',
                                                    )
                                                }
                                            />
                                            Solo leads que tengan todas las
                                            etiquetas elegidas
                                        </label>
                                    )}
                                </div>
                            )}
                            {tags.length > 0 && (
                                <div className="grid gap-2">
                                    <Label>
                                        Excluir a los que tengan (opcional)
                                    </Label>
                                    <TagPicker
                                        tags={tags}
                                        value={data.exclude}
                                        onChange={(ids) =>
                                            setData('exclude', ids)
                                        }
                                    />
                                </div>
                            )}
                            <p
                                className="rounded-xl border bg-muted/40 px-4 py-3 text-sm"
                                aria-live="polite"
                            >
                                {counting ? (
                                    'Contando leads…'
                                ) : (
                                    <>
                                        La difusión le llega a{' '}
                                        <strong className="tabular-nums">
                                            {formatNumber(count)}
                                        </strong>{' '}
                                        {count === 1 ? 'lead' : 'leads'}. Los
                                        contactos de Facebook e Instagram no
                                        reciben difusiones.
                                    </>
                                )}
                            </p>
                            <InputError message={errors.expected} />
                        </section>

                        <section className="space-y-4">
                            <h2 className="font-medium">3. Enviar</h2>
                            <div className="grid gap-1.5">
                                <Label htmlFor="name">
                                    Nombre de la difusión
                                </Label>
                                <Input
                                    id="name"
                                    value={data.name}
                                    maxLength={120}
                                    placeholder="Promo de verano, clientes frecuentes"
                                    autoComplete="off"
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                />
                                <p className="text-xs text-muted-foreground">
                                    Para reconocerla después en "Difusiones
                                    anteriores". Los leads no lo ven.
                                </p>
                                <InputError message={errors.name} />
                            </div>
                            <Button
                                disabled={!ready || processing}
                                onClick={() => setConfirming(true)}
                            >
                                <Send /> Revisar y enviar
                            </Button>
                        </section>
                    </div>

                    <aside className="space-y-2 lg:sticky lg:top-4">
                        <p className="text-sm font-medium">Vista previa</p>
                        {template ? (
                            <TemplatePreview
                                preview={template.preview}
                                values={{
                                    header: fill(data.header_variables),
                                    body: fill(data.body_variables),
                                }}
                            />
                        ) : (
                            <p className="rounded-xl border border-dashed px-4 py-8 text-center text-sm text-muted-foreground">
                                Elegí una plantilla para verla acá.
                            </p>
                        )}
                    </aside>
                </div>
            </div>

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            ¿Enviar a {formatNumber(count)}{' '}
                            {count === 1 ? 'lead' : 'leads'}?
                        </DialogTitle>
                        <DialogDescription>
                            Se envía la plantilla{' '}
                            <span className="font-mono">{template?.name}</span>{' '}
                            desde el WhatsApp de {agent?.name}. Meta cobra cada
                            mensaje de plantilla entregado y, una vez enviado,
                            no se puede deshacer.
                        </DialogDescription>
                    </DialogHeader>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setConfirming(false)}
                        >
                            Volver
                        </Button>
                        <Button disabled={processing} onClick={send}>
                            <Send /> Enviar ahora
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

BroadcastCreate.layout = {
    breadcrumbs: [{ title: 'Realizar difusión', href: create() }],
};
