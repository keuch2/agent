import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowDownRight,
    ArrowUpRight,
    BarChart3,
    Bot,
} from 'lucide-react';
import Heading from '@/components/heading';
import { CreditsCard } from '@/components/portal/credits-card';
import type { Credits } from '@/components/portal/credits-card';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { SalesBoard } from '@/components/portal/sales-board';
import type { SalesBoardData } from '@/components/portal/sales-board';
import { Button } from '@/components/ui/button';
import { formatDuration, formatNumber, formatPercent } from '@/lib/format';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import { index as actionsIndex } from '@/routes/actions';
import type { AgentOption, Auth } from '@/types';

type Totals = {
    conversations: number;
    new_contacts: number;
    received: number;
    replies: number;
    handovers: number;
    handed_over_conversations: number;
    outside_hours: number;
    avg_delay_ms: number | null;
    failed_alerts: number;
};

type Day = {
    date: string;
    conversations: number;
    received: number;
    handovers: number;
};

type BusinessHours = { days: number[]; start: string; end: string };

type Props =
    | { hasStats: false; hasAgents: boolean; days: number; credits: Credits }
    | {
          hasStats: true;
          hasAgents: true;
          days: number;
          periods: number[];
          agents: AgentOption[];
          filters: { agent: number | null };
          range: { from: string; to: string };
          totals: Totals;
          previous: Totals;
          daily: Day[];
          heatmap: { weekday: number; hour: number; count: number }[];
          businessHours: BusinessHours;
          credits: Credits;
          board: SalesBoardData | null;
          currency: string;
      };

const WEEKDAYS = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

function shortDate(date: string, options: Intl.DateTimeFormatOptions): string {
    return new Date(`${date}T12:00:00`).toLocaleDateString('es-PY', options);
}

function Delta({ current, previous }: { current: number; previous: number }) {
    if (previous === 0) {
        return null;
    }

    const change = Math.round(((current - previous) / previous) * 100);
    const Icon = change >= 0 ? ArrowUpRight : ArrowDownRight;

    return (
        <span
            className="inline-flex items-center gap-0.5 tabular-nums"
            title="Comparado con el período anterior"
        >
            <Icon className="size-3.5" aria-hidden />
            {change > 0 ? '+' : ''}
            {change} %
        </span>
    );
}

function Kpi({
    label,
    value,
    hint,
    current,
    previous,
    tone = 'default',
}: {
    label: string;
    value: string;
    hint?: string;
    current?: number;
    previous?: number;
    tone?: 'default' | 'warning';
}) {
    return (
        <div
            className={cn(
                'flex flex-col gap-1 rounded-xl border bg-card p-4',
                tone === 'warning' &&
                    'border-amber-500/50 bg-amber-50 dark:bg-amber-950/30',
            )}
        >
            <span className="text-sm text-muted-foreground">{label}</span>
            <span className="text-2xl font-semibold tracking-tight tabular-nums">
                {value}
            </span>
            <span className="flex min-h-4 flex-wrap items-center gap-2 text-xs text-muted-foreground">
                {current !== undefined && previous !== undefined && (
                    <Delta current={current} previous={previous} />
                )}
                {hint}
            </span>
        </div>
    );
}

function DailyChart({ days }: { days: Day[] }) {
    const max = Math.max(1, ...days.map((d) => d.conversations));
    const width = 100 / days.length;
    const labelEvery = days.length > 31 ? 14 : days.length > 7 ? 5 : 1;

    return (
        <figure className="rounded-xl border bg-card p-4">
            <figcaption className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium">Conversaciones por día</span>
                <span className="flex items-center gap-4 text-xs text-muted-foreground">
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm bg-chart-2" />
                        Conversaciones
                    </span>
                    <span className="flex items-center gap-1.5">
                        <span className="size-2.5 rounded-sm bg-chart-1" />
                        Derivaciones
                    </span>
                </span>
            </figcaption>
            <div className="flex gap-2">
                <div className="flex h-48 flex-col justify-between text-right text-xs text-muted-foreground tabular-nums">
                    <span>{max}</span>
                    <span>0</span>
                </div>
                <svg
                    viewBox="0 0 100 100"
                    preserveAspectRatio="none"
                    className="h-48 flex-1 border-b border-l"
                    role="img"
                    aria-label="Conversaciones y derivaciones por día"
                >
                    {days.map((day, i) => {
                        const h = (day.conversations / max) * 100;
                        const hh = (day.handovers / max) * 100;
                        const x = i * width + width * 0.15;

                        return (
                            <g key={day.date}>
                                <title>
                                    {`${shortDate(day.date, { weekday: 'short', day: 'numeric', month: 'short' })}: ${day.conversations} conversaciones, ${day.handovers} derivaciones`}
                                </title>
                                <rect
                                    x={x}
                                    y={100 - h}
                                    width={width * 0.7}
                                    height={h}
                                    className="fill-chart-2"
                                />
                                <rect
                                    x={x}
                                    y={100 - hh}
                                    width={width * 0.7}
                                    height={hh}
                                    className="fill-chart-1"
                                />
                            </g>
                        );
                    })}
                </svg>
            </div>
            <div className="mt-2 ml-6 flex text-xs text-muted-foreground">
                {days.map((day, i) => (
                    <span
                        key={day.date}
                        className="overflow-visible text-center whitespace-nowrap"
                        style={{ width: `${width}%` }}
                    >
                        {i % labelEvery === 0
                            ? shortDate(day.date, {
                                  day: 'numeric',
                                  month: 'numeric',
                              })
                            : ''}
                    </span>
                ))}
            </div>
        </figure>
    );
}

function Heatmap({
    cells,
    businessHours,
}: {
    cells: { weekday: number; hour: number; count: number }[];
    businessHours: BusinessHours;
}) {
    const counts = new Map(
        cells.map((c) => [`${c.weekday}-${c.hour}`, c.count]),
    );
    const max = Math.max(1, ...cells.map((c) => c.count));
    const startHour = Number(businessHours.start.slice(0, 2));
    const endHour = Number(businessHours.end.slice(0, 2));

    return (
        <figure className="rounded-xl border bg-card p-4">
            <figcaption className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <span className="font-medium">
                    ¿Cuándo escriben los clientes?
                </span>
                <span className="text-xs text-muted-foreground">
                    Mensajes recibidos por día y hora · con borde: horario de
                    atención del equipo
                </span>
            </figcaption>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[640px] table-fixed border-separate border-spacing-0.5 text-xs">
                    <thead>
                        <tr>
                            <th className="w-10" />
                            {Array.from({ length: 24 }, (_, h) => (
                                <th
                                    key={h}
                                    className="font-normal text-muted-foreground tabular-nums"
                                >
                                    {h % 3 === 0 ? h : ''}
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {WEEKDAYS.map((name, d) => (
                            <tr key={name}>
                                <th className="pr-2 text-left font-normal text-muted-foreground">
                                    {name}
                                </th>
                                {Array.from({ length: 24 }, (_, h) => {
                                    const count =
                                        counts.get(`${d + 1}-${h}`) ?? 0;
                                    const open =
                                        businessHours.days.includes(d + 1) &&
                                        h >= startHour &&
                                        h < endHour;

                                    return (
                                        <td
                                            key={h}
                                            title={`${name} ${h}:00 · ${count} ${count === 1 ? 'mensaje' : 'mensajes'}`}
                                            className={cn(
                                                'h-5 rounded-sm',
                                                open &&
                                                    'ring-1 ring-foreground/30 ring-inset',
                                            )}
                                            style={{
                                                backgroundColor:
                                                    count === 0
                                                        ? 'var(--muted)'
                                                        : `color-mix(in oklch, var(--chart-2) ${Math.round(25 + (count / max) * 75)}%, transparent)`,
                                            }}
                                        />
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </figure>
    );
}

export default function Dashboard(props: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const firstName = auth.user.name.split(' ')[0];

    if (!props.hasStats) {
        return (
            <>
                <Head title="Inicio" />
                <div className="flex flex-col gap-6 p-4">
                    <Heading
                        title={`Hola, ${firstName}`}
                        description={auth.tenant?.name}
                    />
                    {props.hasAgents && <CreditsCard credits={props.credits} />}
                    <EmptyState
                        icon={props.hasAgents ? BarChart3 : Bot}
                        title={
                            props.hasAgents
                                ? 'No tenés acceso a las estadísticas'
                                : 'Todavía no tenés agentes asignados'
                        }
                        description={
                            props.hasAgents
                                ? 'Podés ver las conversaciones y las acciones desde el menú.'
                                : 'Cuando el administrador de tu empresa te asigne un agente, vas a ver acá su actividad.'
                        }
                    />
                </div>
            </>
        );
    }

    const { totals, previous, days } = props;
    const resolved = totals.conversations - totals.handed_over_conversations;
    const setDays = (value: number) =>
        router.get(
            dashboard.url({
                query: {
                    days: value,
                    agent: props.filters.agent ?? undefined,
                },
            }),
            {},
            { preserveScroll: true, preserveState: true, replace: true },
        );

    return (
        <>
            <Head title="Inicio" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={`Hola, ${firstName}`}
                        description={`Actividad de tus agentes en los últimos ${days} días`}
                    />
                    <div className="flex flex-wrap items-center gap-2">
                        {props.agents.length > 1 && (
                            <FilterSelect
                                name="agent"
                                label="Agente"
                                value={props.filters.agent}
                                placeholder="Todos los agentes"
                                options={props.agents.map((a) => ({
                                    value: a.id,
                                    label: a.name,
                                }))}
                            />
                        )}
                        <div
                            className="inline-flex rounded-lg border p-0.5"
                            role="group"
                            aria-label="Período"
                        >
                            {props.periods.map((value) => (
                                <Button
                                    key={value}
                                    size="sm"
                                    variant={
                                        value === days ? 'secondary' : 'ghost'
                                    }
                                    onClick={() => setDays(value)}
                                    aria-pressed={value === days}
                                >
                                    {value} días
                                </Button>
                            ))}
                        </div>
                    </div>
                </div>

                {totals.failed_alerts > 0 && (
                    <div className="flex flex-wrap items-center gap-3 rounded-xl border border-amber-500/50 bg-amber-50 p-4 text-sm dark:bg-amber-950/30">
                        <AlertTriangle className="size-5 shrink-0 text-amber-600" />
                        <span className="flex-1">
                            {totals.failed_alerts === 1
                                ? 'Un aviso de derivación no le llegó al equipo.'
                                : `${totals.failed_alerts} avisos de derivación no le llegaron al equipo.`}{' '}
                            Revisá que nadie haya quedado sin atender.
                        </span>
                        {auth.can.viewActions && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={actionsIndex()}>Ver acciones</Link>
                            </Button>
                        )}
                    </div>
                )}

                <CreditsCard credits={props.credits} />

                <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                    <Kpi
                        label="Conversaciones"
                        value={formatNumber(totals.conversations)}
                        current={totals.conversations}
                        previous={previous.conversations}
                        hint={`${formatNumber(totals.new_contacts)} contactos nuevos`}
                    />
                    <Kpi
                        label="Resueltas por el agente"
                        value={formatPercent(resolved, totals.conversations)}
                        hint={`${formatNumber(resolved)} sin derivar a una persona`}
                    />
                    <Kpi
                        label="Derivaciones al equipo"
                        value={formatNumber(totals.handovers)}
                        current={totals.handovers}
                        previous={previous.handovers}
                    />
                    <Kpi
                        label="Mensajes fuera de horario"
                        value={formatPercent(
                            totals.outside_hours,
                            totals.received,
                        )}
                        hint={`${formatNumber(totals.outside_hours)} de ${formatNumber(totals.received)} recibidos`}
                    />
                    <Kpi
                        label="Mensajes recibidos"
                        value={formatNumber(totals.received)}
                        current={totals.received}
                        previous={previous.received}
                    />
                    <Kpi
                        label="Respuestas del agente"
                        value={formatNumber(totals.replies)}
                        current={totals.replies}
                        previous={previous.replies}
                    />
                    <Kpi
                        label="Demora media de respuesta"
                        value={formatDuration(totals.avg_delay_ms)}
                        hint="Desde que llega el mensaje"
                    />
                    <Kpi
                        label="Avisos fallidos"
                        value={formatNumber(totals.failed_alerts)}
                        tone={totals.failed_alerts > 0 ? 'warning' : 'default'}
                        hint="Email y WhatsApp al equipo"
                    />
                </div>

                <DailyChart days={props.daily} />
                <Heatmap
                    cells={props.heatmap}
                    businessHours={props.businessHours}
                />
                {props.board && (
                    <SalesBoard board={props.board} currency={props.currency} />
                )}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Inicio', href: dashboard() }],
};
