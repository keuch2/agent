import { Head, Link } from '@inertiajs/react';
import {
    BellRing,
    CheckCircle2,
    CircleAlert,
    Download,
    ImageOff,
    ListChecks,
    Mail,
    PauseCircle,
    UserRoundCheck,
    type LucideIcon,
} from 'lucide-react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { Pagination } from '@/components/portal/pagination';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { exportMethod, index } from '@/routes/actions';
import { show } from '@/routes/conversations';
import type { AgentOption, Option, Paginated } from '@/types';

type Row = {
    type: string;
    type_label: string;
    agent: string | null;
    contact: string | null;
    phone: string;
    at: string;
    summary: string | null;
    ok: boolean | null;
    detail: string | null;
    conversation_id: number | null;
};

type Props = {
    actions: Paginated<Row>;
    agents: AgentOption[];
    types: Option[];
    filters: { agent: number | null; type: string | null };
    canExport: boolean;
};

const ICONS: Record<string, LucideIcon> = {
    derivacion: UserRoundCheck,
    aviso_email: Mail,
    aviso_whatsapp: BellRing,
    mensaje_en_pausa: PauseCircle,
    no_texto: ImageOff,
};

export default function ActionsIndex({
    actions,
    agents,
    types,
    filters,
    canExport,
}: Props) {
    return (
        <>
            <Head title="Acciones" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Acciones"
                        description="Derivaciones a tu equipo y avisos que enviaron los agentes"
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

                <div className="flex flex-wrap gap-2">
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
                        name="type"
                        label="Tipo de acción"
                        value={filters.type}
                        placeholder="Todas las acciones"
                        options={types}
                    />
                </div>

                {actions.data.length === 0 ? (
                    <EmptyState
                        icon={ListChecks}
                        title="No hay acciones para mostrar"
                        description="Cuando un agente derive una conversación o avise a tu equipo, aparece acá."
                    />
                ) : (
                    <ol className="divide-y overflow-hidden rounded-xl border bg-card">
                        {actions.data.map((row, i) => {
                            const Icon =
                                row.ok === false
                                    ? CircleAlert
                                    : (ICONS[row.type] ?? ListChecks);

                            return (
                                <li
                                    key={`${row.at}-${row.type}-${i}`}
                                    className="flex items-start gap-3 px-4 py-3"
                                >
                                    <span
                                        className={cn(
                                            'mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-full bg-muted',
                                            row.ok === false &&
                                                'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-400',
                                        )}
                                    >
                                        <Icon className="size-4" />
                                    </span>
                                    <div className="min-w-0 flex-1">
                                        <p className="flex flex-wrap items-center gap-x-2 font-medium">
                                            {row.type_label}
                                            {row.ok === true && (
                                                <CheckCircle2
                                                    className="size-4 text-emerald-600"
                                                    aria-label="Enviado"
                                                />
                                            )}
                                            {row.ok === false && (
                                                <span className="text-sm font-normal text-amber-700 dark:text-amber-400">
                                                    No se pudo enviar
                                                </span>
                                            )}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {row.contact
                                                ? `${row.contact} · ${row.phone}`
                                                : row.phone}
                                            {agents.length > 1 &&
                                                row.agent &&
                                                ` · ${row.agent}`}
                                        </p>
                                        {(row.summary || row.detail) && (
                                            <p className="mt-1 text-sm">
                                                {row.summary ?? row.detail}
                                            </p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 flex-col items-end gap-1 text-xs text-muted-foreground">
                                        <span className="tabular-nums">
                                            {formatDateTime(row.at)}
                                        </span>
                                        {row.conversation_id !== null && (
                                            <Link
                                                href={show(row.conversation_id)}
                                                className="font-medium text-foreground underline-offset-4 hover:underline"
                                            >
                                                Ver conversación
                                            </Link>
                                        )}
                                    </div>
                                </li>
                            );
                        })}
                    </ol>
                )}

                <Pagination page={actions} />
            </div>
        </>
    );
}

ActionsIndex.layout = {
    breadcrumbs: [{ title: 'Acciones', href: index() }],
};
