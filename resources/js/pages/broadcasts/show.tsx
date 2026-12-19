import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Ban, Play, UsersRound } from 'lucide-react';
import { useEffect } from 'react';
import { EmptyState } from '@/components/portal/empty-state';
import { LeadBulkActions } from '@/components/portal/lead-bulk-actions';
import { Pagination } from '@/components/portal/pagination';
import { TemplatePreview } from '@/components/portal/template-preview';
import type { TemplatePreviewData } from '@/components/portal/template-preview';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatNumber, formatPercent } from '@/lib/format';
import { cn } from '@/lib/utils';
import { cancel, index, resume, show } from '@/routes/broadcasts';
import { index as leadsIndex, show as showLead } from '@/routes/leads';
import type { Paginated } from '@/types';
import { broadcastStatusClass } from './index';
import type { BroadcastRow, Counts } from './index';

type Recipient = {
    id: number;
    lead_id: number | null;
    name: string | null;
    phone: string;
    status: 'pending' | 'sent' | 'delivered' | 'read' | 'failed';
    error: string | null;
    error_code: number | null;
    at: string | null;
    reply: string | null;
    replied: boolean;
    sentiment: 'positive' | 'neutral' | 'negative' | null;
};

type Props = {
    broadcast: BroadcastRow & {
        error: string | null;
        preview: TemplatePreviewData;
        segment: { tags: string[]; match: 'any' | 'all'; exclude: string[] };
    };
    recipients: Paginated<Recipient>;
    results: Record<string, string>;
    filters: { result: string | null };
    canViewLeads: boolean;
    canManageLeads: boolean;
    sentimentEnabled: boolean;
    tags: string[];
};

const STATUS: Record<Recipient['status'], string> = {
    pending: 'Pendiente',
    sent: 'Enviado',
    delivered: 'Entregado',
    read: 'Leído',
    failed: 'Falló',
};

const SENTIMENT = {
    positive: {
        label: 'Positiva',
        className:
            'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400',
    },
    neutral: { label: 'Neutra', className: '' },
    negative: {
        label: 'Negativa',
        className: 'border-destructive/40 bg-destructive/10 text-destructive',
    },
};

function Tile({
    label,
    value,
    total,
    hint,
}: {
    label: string;
    value: number;
    total?: number;
    hint?: string;
}) {
    return (
        <div className="rounded-xl border bg-card p-4" title={hint}>
            <dt className="text-sm text-muted-foreground">{label}</dt>
            <dd className="mt-1 flex items-baseline gap-2">
                <span className="text-2xl font-semibold tabular-nums">
                    {formatNumber(value)}
                </span>
                {total !== undefined && total > 0 && (
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {formatPercent(value, total)}
                    </span>
                )}
            </dd>
        </div>
    );
}

export default function BroadcastShow({
    broadcast,
    recipients,
    results,
    filters,
    canViewLeads,
    canManageLeads,
    sentimentEnabled,
    tags,
}: Props) {
    const counts = broadcast.counts;
    const running = ['queued', 'sending'].includes(broadcast.status);
    const groupCount = filters.result
        ? (counts[filters.result as keyof Counts] ?? 0)
        : counts.total;
    const unclassified =
        counts.replied - counts.positive - counts.neutral - counts.negative;

    // While it is being sent, and for a while after (statuses keep arriving).
    useEffect(() => {
        const interval = setInterval(
            () =>
                router.reload({
                    only: ['broadcast', 'recipients'],
                }),
            running ? 4000 : 30000,
        );

        return () => clearInterval(interval);
    }, [running]);

    const segment = broadcast.segment;

    return (
        <>
            <Head title={broadcast.name} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="ghost" size="icon" asChild>
                        <Link href={index()} aria-label="Volver a difusiones">
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-xl font-semibold tracking-tight">
                            {broadcast.name}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {formatDateTime(broadcast.created_at)}
                            {broadcast.agent && ` · ${broadcast.agent}`}
                            {broadcast.created_by &&
                                ` · enviada por ${broadcast.created_by}`}
                        </p>
                    </div>
                    <Badge
                        variant="outline"
                        className={cn(
                            'py-1',
                            broadcastStatusClass(broadcast.status),
                        )}
                    >
                        {broadcast.status_label}
                        {running &&
                            ` · ${formatNumber(counts.processed)} de ${formatNumber(counts.total)}`}
                    </Badge>
                    {broadcast.status === 'failed' && (
                        <Button
                            onClick={() =>
                                router.post(resume.url(broadcast.id))
                            }
                        >
                            <Play /> Reanudar
                        </Button>
                    )}
                    {(running || broadcast.status === 'failed') && (
                        <Button
                            variant="outline"
                            onClick={() => {
                                if (
                                    confirm(
                                        '¿Cancelar la difusión? Los mensajes que todavía no salieron no se envían.',
                                    )
                                ) {
                                    router.post(cancel.url(broadcast.id));
                                }
                            }}
                        >
                            <Ban /> Cancelar envío
                        </Button>
                    )}
                </div>

                {broadcast.error && (
                    <Alert variant="destructive">
                        <AlertTitle>El envío se detuvo</AlertTitle>
                        <AlertDescription>
                            {broadcast.error} Quedaron{' '}
                            {formatNumber(counts.total - counts.processed)}{' '}
                            mensajes sin enviar. Cuando esté resuelto, tocá
                            Reanudar.
                        </AlertDescription>
                    </Alert>
                )}

                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    <Tile label="Leads" value={counts.total} />
                    <Tile
                        label="Enviados"
                        value={counts.sent}
                        total={counts.total}
                        hint="Mensajes que Meta aceptó"
                    />
                    <Tile
                        label="Entregados"
                        value={counts.delivered}
                        total={counts.total}
                    />
                    <Tile
                        label="Leídos"
                        value={counts.read}
                        total={counts.total}
                        hint="Quien oculta la confirmación de lectura no figura como leído, salvo que responda"
                    />
                    <Tile
                        label="Respondieron"
                        value={counts.replied}
                        total={counts.total}
                    />
                    <Tile
                        label="Fallidos"
                        value={counts.failed}
                        total={counts.total}
                    />
                </dl>

                <div className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <section className="space-y-4" aria-label="Leads">
                        {counts.replied > 0 && (
                            <p className="text-sm text-muted-foreground">
                                Respuestas positivas:{' '}
                                <strong className="text-foreground tabular-nums">
                                    {counts.positive}
                                </strong>{' '}
                                · neutras:{' '}
                                <span className="tabular-nums">
                                    {counts.neutral}
                                </span>{' '}
                                · negativas:{' '}
                                <strong className="text-foreground tabular-nums">
                                    {counts.negative}
                                </strong>
                                {unclassified > 0 &&
                                    (sentimentEnabled
                                        ? `. ${unclassified} todavía se están analizando`
                                        : `. ${unclassified} sin analizar: falta configurar el análisis de respuestas`)}
                                .
                            </p>
                        )}

                        <nav
                            aria-label="Resultado"
                            className="flex flex-wrap gap-1.5"
                        >
                            {[
                                [null, 'Todos', counts.total] as const,
                                ...Object.entries(results).map(
                                    ([key, label]) =>
                                        [
                                            key,
                                            label,
                                            counts[key as keyof Counts] ?? 0,
                                        ] as const,
                                ),
                            ].map(([key, label, count]) => (
                                <Link
                                    key={key ?? 'all'}
                                    href={show(broadcast.id, {
                                        query: key ? { result: key } : {},
                                    })}
                                    preserveScroll
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-sm transition-colors hover:bg-muted',
                                        filters.result === key &&
                                            'border-foreground bg-foreground text-background hover:bg-foreground/90',
                                    )}
                                >
                                    {label}{' '}
                                    <span className="tabular-nums opacity-70">
                                        {formatNumber(count)}
                                    </span>
                                </Link>
                            ))}
                        </nav>

                        {canViewLeads && groupCount > 0 && (
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl border bg-muted/40 px-4 py-3 text-sm">
                                <span className="flex-1">
                                    {filters.result
                                        ? `Con los ${formatNumber(groupCount)} leads de este resultado:`
                                        : `Con los ${formatNumber(groupCount)} leads de la difusión:`}
                                </span>
                                {canManageLeads && (
                                    <LeadBulkActions
                                        ids={null}
                                        count={groupCount}
                                        filters={{
                                            agent: broadcast.agent_id,
                                            broadcast: broadcast.id,
                                            result: filters.result,
                                        }}
                                        tags={tags}
                                    />
                                )}
                                <Button size="sm" variant="outline" asChild>
                                    <Link
                                        href={leadsIndex({
                                            query: {
                                                agent: broadcast.agent_id,
                                                broadcast: broadcast.id,
                                                ...(filters.result
                                                    ? { result: filters.result }
                                                    : {}),
                                            },
                                        })}
                                    >
                                        <UsersRound /> Ver en Leads
                                    </Link>
                                </Button>
                            </div>
                        )}

                        {recipients.data.length === 0 ? (
                            <EmptyState
                                icon={UsersRound}
                                title="Ningún lead con ese resultado"
                            />
                        ) : (
                            <ul className="divide-y overflow-hidden rounded-xl border bg-card">
                                {recipients.data.map((row) => (
                                    <li
                                        key={row.id}
                                        className="flex flex-wrap items-start gap-x-4 gap-y-1 px-4 py-3 text-sm"
                                    >
                                        <div className="min-w-48 flex-1">
                                            {row.lead_id ? (
                                                <Link
                                                    href={showLead(row.lead_id)}
                                                    className="font-medium hover:underline"
                                                >
                                                    {row.name ?? row.phone}
                                                </Link>
                                            ) : (
                                                <span className="font-medium">
                                                    {row.name ?? row.phone}
                                                </span>
                                            )}
                                            {row.name && (
                                                <span className="ml-2 text-muted-foreground tabular-nums">
                                                    {row.phone}
                                                </span>
                                            )}
                                            {row.error && (
                                                <p className="text-destructive">
                                                    {row.error}
                                                    {row.error_code &&
                                                        ` (código ${row.error_code})`}
                                                </p>
                                            )}
                                            {row.reply && (
                                                <p className="mt-1 line-clamp-3 rounded-lg bg-muted px-3 py-1.5 whitespace-pre-wrap">
                                                    {row.reply}
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex shrink-0 flex-wrap items-center gap-1.5">
                                            {row.sentiment && (
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        SENTIMENT[row.sentiment]
                                                            .className
                                                    }
                                                >
                                                    {
                                                        SENTIMENT[row.sentiment]
                                                            .label
                                                    }
                                                </Badge>
                                            )}
                                            {row.replied && (
                                                <Badge variant="secondary">
                                                    Respondió
                                                </Badge>
                                            )}
                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    row.status === 'failed' &&
                                                        'border-destructive/40 bg-destructive/10 text-destructive',
                                                )}
                                                title={formatDateTime(row.at)}
                                            >
                                                {STATUS[row.status]}
                                            </Badge>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                        <Pagination page={recipients} />
                    </section>

                    <aside className="space-y-3">
                        <p className="text-sm font-medium">
                            Plantilla{' '}
                            <span className="font-mono font-normal text-muted-foreground">
                                {broadcast.template}
                            </span>
                        </p>
                        <TemplatePreview preview={broadcast.preview} />
                        <p className="text-sm text-muted-foreground">
                            Enviada a{' '}
                            {segment.tags.length === 0
                                ? 'todos los leads de WhatsApp'
                                : `los leads con ${segment.match === 'all' ? 'todas estas etiquetas' : 'alguna de estas etiquetas'}: ${segment.tags.join(', ')}`}
                            {segment.exclude.length > 0 &&
                                `, sin los que tienen: ${segment.exclude.join(', ')}`}
                            .
                        </p>
                    </aside>
                </div>
            </div>
        </>
    );
}

BroadcastShow.layout = {
    breadcrumbs: [{ title: 'Difusiones anteriores', href: index() }],
};
