import { Form, Head, Link } from '@inertiajs/react';
import {
    CalendarClock,
    Download,
    PauseCircle,
    Search,
    Settings2,
    UserRound,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { FunnelDialog, stageClass } from '@/components/portal/funnel-dialog';
import type { Stage } from '@/components/portal/funnel-dialog';
import { Pagination } from '@/components/portal/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDate, formatDateTime, formatRelative } from '@/lib/format';
import { cn } from '@/lib/utils';
import { exportConversations, exportMethod, index, show } from '@/routes/leads';
import type { AgentOption, Option, Paginated } from '@/types';

type Row = {
    id: number;
    name: string | null;
    phone: string;
    agent: string | null;
    company: string | null;
    stage: Stage | null;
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
};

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
        Object.entries(next).filter(([, v]) => v !== null && v !== ''),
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
}: Props) {
    const [editingFunnel, setEditingFunnel] = useState(false);
    const filtered = Boolean(
        filters.q ||
        filters.status ||
        filters.agent ||
        filters.owner ||
        filters.stage,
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
                        {funnelAgent && canManageFunnels && (
                            <Button onClick={() => setEditingFunnel(true)}>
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
                                        'border-foreground bg-foreground text-background hover:bg-foreground/90',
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
                                            'border-foreground bg-foreground text-background hover:bg-foreground/90',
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
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                        {leads.data.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={show(row.id)}
                                    className="flex items-start gap-3 px-4 py-3 transition-colors hover:bg-muted/40"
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
                                            {agents.length > 1 && row.agent && (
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
                                                    {formatDate(row.follow_up)}
                                                </Badge>
                                            )}
                                            {row.handed_over && (
                                                <Badge variant="secondary">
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
                                            title={formatDateTime(row.last_at)}
                                        >
                                            {formatRelative(row.last_at)}
                                        </span>
                                        <span className="block tabular-nums">
                                            {row.messages} msj.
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
                )}

                <Pagination page={leads} />
            </div>

            {funnelAgent && canManageFunnels && (
                <FunnelDialog
                    key={funnel.map((s) => `${s.id}${s.name}${s.kind}`).join()}
                    agent={funnelAgent}
                    stages={funnel}
                    kinds={stageKinds}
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
