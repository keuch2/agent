import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    Download,
    PauseCircle,
    Plus,
    Search,
    Settings2,
    Tags,
    Trash2,
    Upload,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { FunnelDialog, stageClass } from '@/components/portal/funnel-dialog';
import type { Stage } from '@/components/portal/funnel-dialog';
import { LeadBulkActions } from '@/components/portal/lead-bulk-actions';
import { Pagination } from '@/components/portal/pagination';
import { TagsField } from '@/components/portal/tags-field';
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
import {
    formatDate,
    formatDateTime,
    formatNumber,
    formatRelative,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { show as showBroadcast } from '@/routes/broadcasts';
import { destroy as destroyTag } from '@/routes/lead-tags';
import {
    exportConversations,
    exportMethod,
    importMethod,
    index,
    show,
    store,
} from '@/routes/leads';
import type { AgentOption, Option, Paginated } from '@/types';

type Row = {
    id: number;
    name: string | null;
    phone: string;
    agent: string | null;
    company: string | null;
    stage: Stage | null;
    tags: { id: number; name: string }[];
    owner: string | null;
    last_at: string | null;
    messages: number;
    handed_over: boolean;
    paused_until: string | null;
    follow_up: string | null;
    follow_up_due: boolean;
};

type Filters = {
    agent: number | null;
    q: string | null;
    status: string | null;
    owner: string | null;
    stage: number | null;
    tags: number[];
    broadcast: number | null;
    result: string | null;
    engagement: string | null;
};

type TagOption = { id: number; name: string; count: number };

type Props = {
    leads: Paginated<Row>;
    agents: AgentOption[];
    funnel: (Stage & { count: number })[];
    funnelAgent: { id: number; name: string } | null;
    owners: { value: number; label: string }[];
    filters: Filters;
    canExport: boolean;
    canManageFunnels: boolean;
    stageKinds: Option[];
    stageTriggers: Option[];
    tags: TagOption[];
    broadcast: { id: number; name: string } | null;
    results: Record<string, string>;
    engagements: Record<string, string>;
    manageableAgents: AgentOption[];
};

const STATUSES = [
    { value: 'follow_up', label: 'Seguimiento para hoy o vencido' },
    { value: 'handed_over', label: 'Derivados a una persona' },
    { value: 'paused', label: 'Atendidos por el equipo ahora' },
];

/** Current query without page and stage, plus the given changes. */
function query(filters: Filters, change: Partial<Filters>) {
    const next = { ...filters, ...change };

    return Object.fromEntries(
        Object.entries(next)
            .map(([key, v]) => [key, Array.isArray(v) ? v.join(',') : v])
            .filter(([, v]) => v !== null && v !== ''),
    ) as Record<string, string | number>;
}

type ImportResult = {
    created: number;
    existing: number;
    restored: number;
    skipped: number;
    details: { line: number; value: string; reason: string }[];
};

const CSV_TEMPLATE =
    'data:text/csv;charset=utf-8,' +
    encodeURIComponent(
        '\uFEFFtelefono,nombre,email,empresa,servicio de interes,notas,etiquetas\n' +
            '595981123456,Ana Gómez,ana@correo.com,Panadería Ana,Tortas,Pidió precios en la feria,Feria 2026|VIP\n',
    );

function ImportDialog({
    agents,
    tags,
    open,
    onClose,
}: {
    agents: AgentOption[];
    tags: string[];
    open: boolean;
    onClose: () => void;
}) {
    const [leadTags, setLeadTags] = useState<string[]>([]);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Importar leads desde un CSV</DialogTitle>
                    <DialogDescription>
                        Una fila por persona. La primera fila lleva los títulos:
                        la columna <strong>telefono</strong> (el WhatsApp, con
                        código de país o como celular de Paraguay) es
                        obligatoria; nombre, email, empresa, servicio de
                        interes, notas y etiquetas son opcionales. Desde Excel:
                        Guardar como → CSV.{' '}
                        <a
                            href={CSV_TEMPLATE}
                            download="plantilla-leads.csv"
                            className="underline underline-offset-2"
                        >
                            Descargar un archivo de ejemplo
                        </a>
                        .
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={importMethod.url()}
                    method="post"
                    transform={(data) => ({ ...data, tags: leadTags })}
                    onSuccess={() => {
                        setLeadTags([]);
                        onClose();
                    }}
                    resetOnSuccess
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {agents.length > 1 ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="import_agent_id">
                                        Agente
                                    </Label>
                                    <NativeSelect
                                        id="import_agent_id"
                                        name="agent_id"
                                        options={agents.map((a) => ({
                                            value: a.id,
                                            label: a.name,
                                        }))}
                                    />
                                    <InputError message={errors.agent_id} />
                                </div>
                            ) : (
                                <input
                                    type="hidden"
                                    name="agent_id"
                                    value={agents[0]?.id}
                                />
                            )}
                            <div className="grid gap-1.5">
                                <Label htmlFor="import_file">Archivo CSV</Label>
                                <Input
                                    id="import_file"
                                    name="file"
                                    type="file"
                                    accept=".csv,.txt,text/csv"
                                    required
                                />
                                <p className="text-xs text-muted-foreground">
                                    Hasta 5.000 filas y 2 MB por archivo.
                                </p>
                                <InputError message={errors.file} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="import_tags">
                                    Etiquetas para todos los importados
                                    (opcional)
                                </Label>
                                <TagsField
                                    id="import_tags"
                                    value={leadTags}
                                    onChange={setLeadTags}
                                    suggestions={tags}
                                />
                                <p className="text-xs text-muted-foreground">
                                    Sirve para reconocer después al grupo, por
                                    ejemplo "Feria 2026". Se suman a las de la
                                    columna etiquetas (separadas con |).
                                </p>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                Si un número ya es un lead, no se pisa lo que
                                tiene cargado: solo se completan los datos
                                vacíos y se le agregan las etiquetas.
                            </p>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={onClose}
                                >
                                    Cancelar
                                </Button>
                                <Button disabled={processing}>
                                    <Upload />{' '}
                                    {processing ? 'Importando…' : 'Importar'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ImportResultDialog({
    result,
    onClose,
}: {
    result: ImportResult | null;
    onClose: () => void;
}) {
    return (
        <Dialog
            open={result !== null}
            onOpenChange={(value) => !value && onClose()}
        >
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Importación terminada</DialogTitle>
                    <DialogDescription>
                        Esto es lo que pasó con las filas del archivo.
                    </DialogDescription>
                </DialogHeader>
                {result && (
                    <>
                        <dl className="grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                            <dt>Leads nuevos</dt>
                            <dd className="text-right font-medium tabular-nums">
                                {formatNumber(result.created)}
                            </dd>
                            <dt>Ya existían (se completaron y etiquetaron)</dt>
                            <dd className="text-right font-medium tabular-nums">
                                {formatNumber(result.existing)}
                            </dd>
                            {result.restored > 0 && (
                                <>
                                    <dt>Estaban borrados y volvieron</dt>
                                    <dd className="text-right font-medium tabular-nums">
                                        {formatNumber(result.restored)}
                                    </dd>
                                </>
                            )}
                            <dt>Filas que no se importaron</dt>
                            <dd className="text-right font-medium tabular-nums">
                                {formatNumber(result.skipped)}
                            </dd>
                        </dl>
                        {result.details.length > 0 && (
                            <div>
                                <p className="mb-1 text-sm font-medium">
                                    No se importaron
                                    {result.skipped > result.details.length &&
                                        ` (primeras ${result.details.length})`}
                                    :
                                </p>
                                <ul className="max-h-56 space-y-1 overflow-y-auto rounded-lg border p-3 text-sm">
                                    {result.details.map((row) => (
                                        <li key={row.line}>
                                            <span className="text-muted-foreground tabular-nums">
                                                Fila {row.line}
                                            </span>
                                            {row.value && (
                                                <span className="font-mono">
                                                    {' '}
                                                    {row.value}
                                                </span>
                                            )}
                                            : {row.reason}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                    </>
                )}
                <DialogFooter>
                    <Button onClick={onClose}>Listo</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function NewLeadDialog({
    agents,
    tags,
    open,
    onClose,
}: {
    agents: AgentOption[];
    tags: string[];
    open: boolean;
    onClose: () => void;
}) {
    const [leadTags, setLeadTags] = useState<string[]>([]);

    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Nuevo lead</DialogTitle>
                    <DialogDescription>
                        Una persona que todavía no le escribió al agente. Con su
                        WhatsApp podés incluirla en una difusión; si después
                        escribe, la conversación queda en esta misma ficha.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={store.url()}
                    method="post"
                    transform={(data) => ({ ...data, tags: leadTags })}
                    className="space-y-4"
                >
                    {({ processing, errors }) => (
                        <>
                            {agents.length > 1 ? (
                                <div className="grid gap-1.5">
                                    <Label htmlFor="new_agent_id">Agente</Label>
                                    <NativeSelect
                                        id="new_agent_id"
                                        name="agent_id"
                                        options={agents.map((a) => ({
                                            value: a.id,
                                            label: a.name,
                                        }))}
                                    />
                                    <InputError message={errors.agent_id} />
                                </div>
                            ) : (
                                <input
                                    type="hidden"
                                    name="agent_id"
                                    value={agents[0]?.id}
                                />
                            )}
                            <div className="grid gap-1.5">
                                <Label htmlFor="new_telefono">WhatsApp</Label>
                                <Input
                                    id="new_telefono"
                                    name="telefono"
                                    type="tel"
                                    placeholder="0981 123 456 o 595981123456"
                                    autoComplete="off"
                                    required
                                />
                                <InputError message={errors.telefono} />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="new_name">Nombre</Label>
                                <Input
                                    id="new_name"
                                    name="name"
                                    autoComplete="off"
                                />
                                <InputError message={errors.name} />
                            </div>
                            <div className="grid grid-cols-2 gap-3">
                                <div className="grid gap-1.5">
                                    <Label htmlFor="new_email">Email</Label>
                                    <Input
                                        id="new_email"
                                        name="email"
                                        type="email"
                                        autoComplete="off"
                                    />
                                    <InputError message={errors.email} />
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="new_company">Empresa</Label>
                                    <Input
                                        id="new_company"
                                        name="company"
                                        autoComplete="off"
                                    />
                                    <InputError message={errors.company} />
                                </div>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="new_tags">Etiquetas</Label>
                                <TagsField
                                    id="new_tags"
                                    value={leadTags}
                                    onChange={setLeadTags}
                                    suggestions={tags}
                                />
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
                                    Crear lead
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function TagsDialog({
    tags,
    open,
    onClose,
}: {
    tags: TagOption[];
    open: boolean;
    onClose: () => void;
}) {
    return (
        <Dialog open={open} onOpenChange={(value) => !value && onClose()}>
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Etiquetas</DialogTitle>
                    <DialogDescription>
                        Las etiquetas se crean al ponérselas a un lead (en su
                        ficha o seleccionando varios en la lista). Borrar una
                        etiqueta no borra sus leads.
                    </DialogDescription>
                </DialogHeader>
                {tags.length === 0 ? (
                    <p className="text-sm text-muted-foreground">
                        Todavía no hay etiquetas.
                    </p>
                ) : (
                    <ul className="max-h-80 divide-y overflow-y-auto">
                        {tags.map((tag) => (
                            <li
                                key={tag.id}
                                className="flex items-center gap-2 py-1.5"
                            >
                                <Link
                                    href={index({ query: { tags: tag.id } })}
                                    onClick={onClose}
                                    className="flex-1 truncate text-sm hover:underline"
                                >
                                    {tag.name}
                                </Link>
                                <span className="text-sm text-muted-foreground tabular-nums">
                                    {formatNumber(tag.count)}
                                </span>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label={`Borrar la etiqueta ${tag.name}`}
                                    onClick={() => {
                                        if (
                                            confirm(
                                                `¿Borrar la etiqueta "${tag.name}"? Sus ${tag.count} leads se quedan sin ella.`,
                                            )
                                        ) {
                                            router.delete(
                                                destroyTag.url(tag.id),
                                                { preserveScroll: true },
                                            );
                                        }
                                    }}
                                >
                                    <Trash2 />
                                </Button>
                            </li>
                        ))}
                    </ul>
                )}
            </DialogContent>
        </Dialog>
    );
}

export default function LeadsIndex({
    leads,
    agents,
    funnel,
    funnelAgent,
    owners,
    filters,
    canExport,
    canManageFunnels,
    stageKinds,
    stageTriggers,
    tags,
    broadcast,
    results,
    engagements,
    manageableAgents,
}: Props) {
    const [editingFunnel, setEditingFunnel] = useState(false);
    const [creating, setCreating] = useState(false);
    const [managingTags, setManagingTags] = useState(false);
    const [importing, setImporting] = useState(false);
    const [importResult, setImportResult] = useState<ImportResult | null>(null);

    // The import answers with its summary as flash data.
    useEffect(
        () =>
            router.on('flash', (event) => {
                const result = (event as CustomEvent).detail?.flash
                    ?.leadImport as ImportResult | undefined;

                if (result) {
                    setImportResult(result);
                }
            }),
        [],
    );
    const [selected, setSelected] = useState<number[]>([]);
    const [everything, setEverything] = useState(false);
    const canManage = manageableAgents.length > 0;
    const tagNames = tags.map((t) => t.name);
    const pageIds = leads.data.map((row) => row.id);
    const pageSelected =
        pageIds.length > 0 && pageIds.every((id) => selected.includes(id));
    const clearSelection = () => {
        setSelected([]);
        setEverything(false);
    };
    const filtered = Boolean(
        filters.q ||
        filters.status ||
        filters.agent ||
        filters.owner ||
        filters.stage ||
        filters.tags.length > 0 ||
        filters.broadcast ||
        filters.engagement,
    );
    const total = funnel.reduce((sum, s) => sum + s.count, 0);

    return (
        <>
            <Head title="Leads" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Leads"
                        description="Cada persona que le escribe a tu agente, con su ficha y sus conversaciones"
                    />
                    <div className="flex flex-wrap gap-2">
                        {canManage && (
                            <>
                                <Button onClick={() => setCreating(true)}>
                                    <Plus /> Nuevo lead
                                </Button>
                                <Button
                                    variant="outline"
                                    onClick={() => setImporting(true)}
                                >
                                    <Upload /> Importar CSV
                                </Button>
                            </>
                        )}
                        {funnelAgent && canManageFunnels && (
                            <Button
                                variant="outline"
                                onClick={() => setEditingFunnel(true)}
                            >
                                <Settings2 /> Editar embudo
                            </Button>
                        )}
                        {canExport && (
                            <>
                                <Button variant="outline" asChild>
                                    <a
                                        href={exportMethod.url({
                                            query: {
                                                agent:
                                                    filters.agent ?? undefined,
                                            },
                                        })}
                                    >
                                        <Download /> Exportar leads
                                    </a>
                                </Button>
                                <Button variant="outline" asChild>
                                    <a
                                        href={exportConversations.url({
                                            query: {
                                                days: 90,
                                                agent:
                                                    filters.agent ?? undefined,
                                            },
                                        })}
                                    >
                                        <Download /> Conversaciones de 90 días
                                    </a>
                                </Button>
                            </>
                        )}
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Form
                        action={index.url()}
                        method="get"
                        options={{ preserveState: true, replace: true }}
                        transform={(data) => ({
                            ...query(filters, { q: null }),
                            ...data,
                        })}
                        className="relative min-w-60 flex-1"
                    >
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            name="q"
                            defaultValue={filters.q ?? ''}
                            placeholder="Buscar por nombre, empresa, email, texto o teléfono"
                            className="pl-9"
                            aria-label="Buscar leads"
                        />
                    </Form>
                    {agents.length > 1 && (
                        <FilterSelect
                            name="agent"
                            label="Agente"
                            value={filters.agent}
                            placeholder="Todos los agentes"
                            options={agents.map((a) => ({
                                value: a.id,
                                label: a.name,
                            }))}
                        />
                    )}
                    <FilterSelect
                        name="owner"
                        label="Responsable"
                        value={filters.owner}
                        placeholder="Cualquier responsable"
                        options={[
                            { value: 'me', label: 'Asignados a mí' },
                            { value: 'none', label: 'Sin responsable' },
                            ...owners.map((o) => ({
                                value: String(o.value),
                                label: o.label,
                            })),
                        ]}
                    />
                    <FilterSelect
                        name="status"
                        label="Estado"
                        value={filters.status}
                        placeholder="Todos"
                        options={STATUSES}
                    />
                </div>

                {(canManage || tags.length > 0) && (
                    <div className="flex flex-wrap items-center gap-1.5">
                        <span className="mr-1 flex items-center gap-1.5 text-sm text-muted-foreground">
                            <Tags className="size-4" /> Etiquetas
                        </span>
                        {tags.length === 0 && (
                            <span className="text-sm text-muted-foreground">
                                Todavía no hay. Tildá leads en la lista y tocá
                                "Etiquetar", o agregalas desde la ficha de un
                                lead.
                            </span>
                        )}
                        {tags.map((tag) => {
                            const on = filters.tags.includes(tag.id);

                            return (
                                <Link
                                    key={tag.id}
                                    href={index({
                                        query: query(filters, {
                                            tags: on
                                                ? filters.tags.filter(
                                                      (id) => id !== tag.id,
                                                  )
                                                : [...filters.tags, tag.id],
                                        }),
                                    })}
                                    preserveState
                                    aria-pressed={on}
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-sm transition-colors hover:bg-muted',
                                        on &&
                                            'border-navy bg-navy text-white hover:bg-navy-2',
                                    )}
                                >
                                    {tag.name}{' '}
                                    <span className="tabular-nums opacity-70">
                                        {tag.count}
                                    </span>
                                </Link>
                            );
                        })}
                        {canManage && tags.length > 0 && (
                            <button
                                type="button"
                                className="ml-1 text-sm text-muted-foreground underline underline-offset-2"
                                onClick={() => setManagingTags(true)}
                            >
                                Administrar
                            </button>
                        )}
                    </div>
                )}

                {(broadcast || filters.engagement) && (
                    <div className="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border bg-muted/40 px-4 py-3 text-sm">
                        <span className="flex-1">
                            {broadcast ? (
                                <>
                                    Leads de la difusión{' '}
                                    <Link
                                        href={showBroadcast(broadcast.id)}
                                        className="font-medium underline underline-offset-2"
                                    >
                                        {broadcast.name}
                                    </Link>
                                    {filters.result && (
                                        <>
                                            {' '}
                                            con resultado{' '}
                                            <strong>
                                                {results[filters.result]}
                                            </strong>
                                        </>
                                    )}
                                    .
                                </>
                            ) : (
                                <>
                                    Según todas las difusiones:{' '}
                                    <strong>
                                        {engagements[filters.engagement ?? '']}
                                    </strong>
                                    .
                                </>
                            )}{' '}
                            Seleccioná todos para etiquetarlos como grupo o
                            borrarlos.
                        </span>
                        <Link
                            href={index({
                                query: query(filters, {
                                    broadcast: null,
                                    result: null,
                                    engagement: null,
                                }),
                            })}
                            className="underline underline-offset-2"
                        >
                            Quitar este filtro
                        </Link>
                    </div>
                )}

                {funnelAgent ? (
                    <div className="flex flex-wrap items-center gap-2">
                        <nav
                            aria-label="Etapas del embudo"
                            className="flex flex-1 flex-wrap gap-1.5"
                        >
                            <Link
                                href={index({
                                    query: query(filters, { stage: null }),
                                })}
                                preserveState
                                className={cn(
                                    'rounded-full border px-3 py-1 text-sm transition-colors hover:bg-muted',
                                    filters.stage === null &&
                                        'border-navy bg-navy text-white hover:bg-navy-2',
                                )}
                            >
                                Todos{' '}
                                <span className="tabular-nums opacity-70">
                                    {total}
                                </span>
                            </Link>
                            {funnel.map((stage) => (
                                <Link
                                    key={stage.id}
                                    href={index({
                                        query: query(filters, {
                                            stage: stage.id,
                                        }),
                                    })}
                                    preserveState
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-sm transition-colors hover:bg-muted',
                                        filters.stage === stage.id &&
                                            'border-navy bg-navy text-white hover:bg-navy-2',
                                    )}
                                >
                                    {stage.name}{' '}
                                    <span className="tabular-nums opacity-70">
                                        {stage.count}
                                    </span>
                                </Link>
                            ))}
                        </nav>
                    </div>
                ) : (
                    agents.length > 1 && (
                        <p className="text-sm text-muted-foreground">
                            Cada agente tiene su embudo: elegí un agente para
                            ver los leads por etapa
                            {canManageFunnels && ' o editar sus etapas'}.
                        </p>
                    )
                )}

                {leads.data.length === 0 ? (
                    <EmptyState
                        icon={UsersRound}
                        title={
                            filtered
                                ? 'No hay leads con esos filtros'
                                : 'Todavía no hay leads'
                        }
                        description={
                            filtered
                                ? undefined
                                : 'Cuando alguien le escriba a tu agente, aparece acá como lead.'
                        }
                    />
                ) : (
                    <>
                        {canManage && (
                            <div className="flex min-h-9 flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                                <label className="flex items-center gap-2">
                                    <Checkbox
                                        checked={pageSelected}
                                        onCheckedChange={(checked) => {
                                            setEverything(false);
                                            setSelected(
                                                checked === true
                                                    ? [
                                                          ...new Set([
                                                              ...selected,
                                                              ...pageIds,
                                                          ]),
                                                      ]
                                                    : selected.filter(
                                                          (id) =>
                                                              !pageIds.includes(
                                                                  id,
                                                              ),
                                                      ),
                                            );
                                        }}
                                    />
                                    Seleccionar esta página
                                </label>
                                {(selected.length > 0 || everything) && (
                                    <>
                                        <span className="text-muted-foreground tabular-nums">
                                            {everything
                                                ? `Los ${formatNumber(leads.total)} leads de este filtro`
                                                : `${formatNumber(selected.length)} seleccionados`}
                                        </span>
                                        {!everything &&
                                            leads.total > selected.length && (
                                                <button
                                                    type="button"
                                                    className="underline underline-offset-2"
                                                    onClick={() =>
                                                        setEverything(true)
                                                    }
                                                >
                                                    Seleccionar los{' '}
                                                    {formatNumber(leads.total)}{' '}
                                                    de este filtro
                                                </button>
                                            )}
                                        <LeadBulkActions
                                            ids={everything ? null : selected}
                                            count={
                                                everything
                                                    ? leads.total
                                                    : selected.length
                                            }
                                            filters={{
                                                ...filters,
                                                tags: filters.tags.join(','),
                                            }}
                                            tags={tagNames}
                                            stages={funnelAgent ? funnel : []}
                                            onDone={clearSelection}
                                        />
                                        <button
                                            type="button"
                                            className="text-muted-foreground underline underline-offset-2"
                                            onClick={clearSelection}
                                        >
                                            Cancelar
                                        </button>
                                    </>
                                )}
                            </div>
                        )}
                        <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                            {leads.data.map((row) => (
                                <li key={row.id} className="flex items-stretch">
                                    {canManage && (
                                        <label className="flex items-start pt-5 pl-4">
                                            <Checkbox
                                                checked={
                                                    everything ||
                                                    selected.includes(row.id)
                                                }
                                                disabled={everything}
                                                aria-label={`Seleccionar a ${row.name ?? row.phone}`}
                                                onCheckedChange={(checked) =>
                                                    setSelected(
                                                        checked === true
                                                            ? [
                                                                  ...selected,
                                                                  row.id,
                                                              ]
                                                            : selected.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      row.id,
                                                              ),
                                                    )
                                                }
                                            />
                                        </label>
                                    )}
                                    <Link
                                        href={show(row.id)}
                                        className="flex min-w-0 flex-1 items-start gap-3 px-4 py-3 transition-colors hover:bg-muted/40"
                                    >
                                        <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full bg-muted">
                                            <UserRound className="size-4 text-muted-foreground" />
                                        </span>
                                        <span className="min-w-0 flex-1">
                                            <span className="flex flex-wrap items-baseline gap-x-2">
                                                <span className="font-medium">
                                                    {row.name ?? row.phone}
                                                </span>
                                                {row.name && (
                                                    <span className="text-sm text-muted-foreground tabular-nums">
                                                        {row.phone}
                                                    </span>
                                                )}
                                                {row.company && (
                                                    <span className="text-sm text-muted-foreground">
                                                        · {row.company}
                                                    </span>
                                                )}
                                            </span>
                                            <span className="mt-1.5 flex flex-wrap gap-1.5">
                                                {row.stage && (
                                                    <Badge
                                                        variant="outline"
                                                        className={stageClass(
                                                            row.stage.kind,
                                                        )}
                                                    >
                                                        {row.stage.name}
                                                    </Badge>
                                                )}
                                                {row.tags.map((tag) => (
                                                    <Badge
                                                        key={tag.id}
                                                        variant="secondary"
                                                    >
                                                        {tag.name}
                                                    </Badge>
                                                ))}
                                                {agents.length > 1 &&
                                                    row.agent && (
                                                        <Badge variant="outline">
                                                            {row.agent}
                                                        </Badge>
                                                    )}
                                                {row.follow_up && (
                                                    <Badge
                                                        variant="outline"
                                                        className={cn(
                                                            row.follow_up_due &&
                                                                'border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-400',
                                                        )}
                                                    >
                                                        <CalendarClock />
                                                        {formatDate(
                                                            row.follow_up,
                                                        )}
                                                    </Badge>
                                                )}
                                                {row.handed_over && (
                                                    <Badge variant="warning">
                                                        Derivado
                                                    </Badge>
                                                )}
                                                {row.paused_until && (
                                                    <Badge
                                                        variant="secondary"
                                                        title={`El agente vuelve a responder el ${formatDateTime(row.paused_until)}`}
                                                    >
                                                        <PauseCircle /> Con el
                                                        equipo
                                                    </Badge>
                                                )}
                                            </span>
                                        </span>
                                        <span className="shrink-0 text-right text-xs text-muted-foreground">
                                            <span
                                                className="block"
                                                title={formatDateTime(
                                                    row.last_at,
                                                )}
                                            >
                                                {formatRelative(row.last_at)}
                                            </span>
                                            <span className="block tabular-nums">
                                                {row.messages > 0
                                                    ? `${row.messages} msj.`
                                                    : 'Sin mensajes'}
                                            </span>
                                            {row.owner && (
                                                <span className="mt-1 block max-w-32 truncate">
                                                    {row.owner}
                                                </span>
                                            )}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </>
                )}

                <Pagination page={leads} />
            </div>

            {canManage && (
                <>
                    <NewLeadDialog
                        agents={manageableAgents}
                        tags={tagNames}
                        open={creating}
                        onClose={() => setCreating(false)}
                    />
                    <ImportDialog
                        agents={manageableAgents}
                        tags={tagNames}
                        open={importing}
                        onClose={() => setImporting(false)}
                    />
                    <ImportResultDialog
                        result={importResult}
                        onClose={() => setImportResult(null)}
                    />
                    <TagsDialog
                        tags={tags}
                        open={managingTags}
                        onClose={() => setManagingTags(false)}
                    />
                </>
            )}

            {funnelAgent && canManageFunnels && (
                <FunnelDialog
                    key={funnel
                        .map((s) => `${s.id}${s.name}${s.kind}${s.trigger}`)
                        .join()}
                    agent={funnelAgent}
                    stages={funnel}
                    kinds={stageKinds}
                    triggers={stageTriggers}
                    open={editingFunnel}
                    onClose={() => setEditingFunnel(false)}
                />
            )}
        </>
    );
}

LeadsIndex.layout = {
    breadcrumbs: [{ title: 'Leads', href: index() }],
};
