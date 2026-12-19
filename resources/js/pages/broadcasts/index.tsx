import { Head, Link } from '@inertiajs/react';
import { Megaphone, Send } from 'lucide-react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { Pagination } from '@/components/portal/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { create, index, show } from '@/routes/broadcasts';
import { index as leadsIndex } from '@/routes/leads';
import type { Paginated } from '@/types';

export type Counts = Record<
    | 'total'
    | 'processed'
    | 'failed'
    | 'sent'
    | 'delivered'
    | 'read'
    | 'unread'
    | 'replied'
    | 'no_reply'
    | 'positive'
    | 'neutral'
    | 'negative',
    number
>;

export type BroadcastRow = {
    id: number;
    name: string;
    agent_id: number;
    agent: string | null;
    template: string;
    status: string;
    status_label: string;
    created_by: string | null;
    created_at: string | null;
    finished_at: string | null;
    counts: Counts;
};

type Props = {
    broadcasts: Paginated<BroadcastRow>;
    engagement: { kind: string; label: string; count: number }[];
    canViewLeads: boolean;
};

export function broadcastStatusClass(status: string): string {
    if (status === 'completed') {
        return 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
    }

    if (status === 'failed') {
        return 'border-destructive/40 bg-destructive/10 text-destructive';
    }

    if (status === 'canceled') {
        return '';
    }

    return 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-400';
}

function Stat({
    label,
    value,
    of,
}: {
    label: string;
    value: number;
    of: number;
}) {
    return (
        <div className="min-w-16">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium tabular-nums">
                {formatNumber(value)}{' '}
                <span className="font-normal text-muted-foreground">
                    {of > 0 && formatPercent(value, of)}
                </span>
            </dd>
        </div>
    );
}

export default function BroadcastsIndex({
    broadcasts,
    engagement,
    canViewLeads,
}: Props) {
    return (
        <>
            <Head title="Difusiones anteriores" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Difusiones anteriores"
                        description="Qué pasó con cada envío: a cuántos les llegó, cuántos lo leyeron y qué respondieron."
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Send /> Realizar difusión
                        </Link>
                    </Button>
                </div>

                {canViewLeads && broadcasts.total > 0 && (
                    <section aria-label="Grupos según las difusiones">
                        <h2 className="mb-2 text-sm font-medium">
                            Grupos de leads según todas las difusiones
                        </h2>
                        <ul className="grid gap-3 sm:grid-cols-3">
                            {engagement.map((group) => (
                                <li key={group.kind}>
                                    <Link
                                        href={leadsIndex({
                                            query: { engagement: group.kind },
                                        })}
                                        className="flex h-full flex-col gap-1 rounded-xl border bg-card p-4 transition-colors hover:bg-muted/40"
                                    >
                                        <span className="text-2xl font-semibold tabular-nums">
                                            {formatNumber(group.count)}
                                        </span>
                                        <span className="text-sm">
                                            {group.label}
                                        </span>
                                        <span className="mt-auto pt-1 text-xs text-muted-foreground">
                                            Ver en Leads para etiquetarlos o
                                            borrarlos
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {broadcasts.data.length === 0 ? (
                    <EmptyState
                        icon={Megaphone}
                        title="Todavía no enviaste difusiones"
                        description="Elegí una plantilla aprobada y a quién enviarla; acá vas a ver el resultado de cada envío."
                    />
                ) : (
                    <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                        {broadcasts.data.map((row) => (
                            <li key={row.id}>
                                <Link
                                    href={show(row.id)}
                                    className="flex flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3 transition-colors hover:bg-muted/40"
                                >
                                    <span className="min-w-56 flex-1">
                                        <span className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium">
                                                {row.name}
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className={broadcastStatusClass(
                                                    row.status,
                                                )}
                                            >
                                                {row.status_label}
                                            </Badge>
                                        </span>
                                        <span className="mt-0.5 block text-xs text-muted-foreground">
                                            {formatDateTime(row.created_at)} ·{' '}
                                            <span className="font-mono">
                                                {row.template}
                                            </span>
                                            {row.agent && ` · ${row.agent}`}
                                            {row.created_by &&
                                                ` · ${row.created_by}`}
                                        </span>
                                    </span>
                                    <dl className="flex flex-wrap gap-x-5 gap-y-2">
                                        <Stat
                                            label="Leads"
                                            value={row.counts.total}
                                            of={0}
                                        />
                                        <Stat
                                            label="Entregados"
                                            value={row.counts.delivered}
                                            of={row.counts.total}
                                        />
                                        <Stat
                                            label="Leídos"
                                            value={row.counts.read}
                                            of={row.counts.total}
                                        />
                                        <Stat
                                            label="Respondieron"
                                            value={row.counts.replied}
                                            of={row.counts.total}
                                        />
                                        <Stat
                                            label="Fallidos"
                                            value={row.counts.failed}
                                            of={row.counts.total}
                                        />
                                    </dl>
                                </Link>
                            </li>
                        ))}
                    </ul>
                )}

                <Pagination page={broadcasts} />
            </div>
        </>
    );
}

BroadcastsIndex.layout = {
    breadcrumbs: [{ title: 'Difusiones anteriores', href: index() }],
};
