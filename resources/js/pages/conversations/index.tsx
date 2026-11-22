import { Form, Head, Link } from '@inertiajs/react';
import {
    Download,
    MessagesSquare,
    PauseCircle,
    Search,
    UserRound,
} from 'lucide-react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { Pagination } from '@/components/portal/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatDateTime, formatRelative } from '@/lib/format';
import { exportMethod, index, show } from '@/routes/conversations';
import type { AgentOption, Paginated } from '@/types';

type Row = {
    id: number;
    agent: string | null;
    contact: string | null;
    phone: string;
    messages: number;
    last_at: string;
    last_author: 'agent' | 'contact';
    preview: string;
    handed_over: boolean;
    paused_until: string | null;
};

type Props = {
    conversations: Paginated<Row>;
    agents: AgentOption[];
    filters: { agent: number | null; q: string | null; status: string | null };
    canExport: boolean;
};

const STATUSES = [
    { value: 'handed_over', label: 'Derivadas a una persona' },
    { value: 'paused', label: 'Atendidas por el equipo ahora' },
];

export default function ConversationsIndex({
    conversations,
    agents,
    filters,
    canExport,
}: Props) {
    const filtered = Boolean(filters.q || filters.status || filters.agent);

    return (
        <>
            <Head title="Conversaciones" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Conversaciones"
                        description="Lo que tus agentes hablaron con cada cliente por WhatsApp"
                    />
                    {canExport && (
                        <Button variant="outline" asChild>
                            <a
                                href={exportMethod.url({
                                    query: {
                                        days: 90,
                                        agent: filters.agent ?? undefined,
                                    },
                                })}
                            >
                                <Download /> Exportar 90 días
                            </a>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Form
                        action={index.url()}
                        method="get"
                        options={{ preserveState: true, replace: true }}
                        transform={(data) => ({
                            ...data,
                            agent: filters.agent ?? undefined,
                            status: filters.status ?? undefined,
                        })}
                        className="relative min-w-60 flex-1"
                    >
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            name="q"
                            defaultValue={filters.q ?? ''}
                            placeholder="Buscar por nombre, texto o teléfono"
                            className="pl-9"
                            aria-label="Buscar conversaciones"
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
                        name="status"
                        label="Estado"
                        value={filters.status}
                        placeholder="Todas"
                        options={STATUSES}
                    />
                </div>

                {conversations.data.length === 0 ? (
                    <EmptyState
                        icon={MessagesSquare}
                        title={
                            filtered
                                ? 'No hay conversaciones con esos filtros'
                                : 'Todavía no hay conversaciones'
                        }
                        description={
                            filtered
                                ? undefined
                                : 'Cuando un cliente le escriba a tu agente, la conversación aparece acá.'
                        }
                    />
                ) : (
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                        {conversations.data.map((row) => (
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
                                                {row.contact ?? row.phone}
                                            </span>
                                            {row.contact && (
                                                <span className="text-sm text-muted-foreground tabular-nums">
                                                    {row.phone}
                                                </span>
                                            )}
                                        </span>
                                        <span className="mt-0.5 block truncate text-sm text-muted-foreground">
                                            {row.last_author === 'agent' && (
                                                <span className="font-medium">
                                                    Agente:{' '}
                                                </span>
                                            )}
                                            {row.preview}
                                        </span>
                                        <span className="mt-1.5 flex flex-wrap gap-1.5">
                                            {agents.length > 1 && row.agent && (
                                                <Badge variant="outline">
                                                    {row.agent}
                                                </Badge>
                                            )}
                                            {row.handed_over && (
                                                <Badge variant="secondary">
                                                    Derivada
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
                                    </span>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination page={conversations} />
            </div>
        </>
    );
}

ConversationsIndex.layout = {
    breadcrumbs: [{ title: 'Conversaciones', href: index() }],
};
