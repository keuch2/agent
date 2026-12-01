import { AlertTriangle, Sparkles } from 'lucide-react';
import { formatCredits } from '@/lib/format';
import { cn } from '@/lib/utils';

export type Credits = {
    limit: number | null;
    used: number;
    available: number | null;
    percent: number | null;
    level: 'unlimited' | 'ok' | 'warning' | 'exhausted';
    period_start: string;
    renews_on: string;
    agents: { id: number; name: string; used: number }[];
};

function longDate(date: string): string {
    return new Date(`${date}T12:00:00`).toLocaleDateString('es-PY', {
        day: 'numeric',
        month: 'long',
    });
}

/**
 * AI credits of the month: the company-wide quota set by CODEXPY, how much of
 * it the agents used and, when it runs out, that the agent hands everything
 * over to a person.
 */
export function CreditsCard({ credits }: { credits: Credits }) {
    const { level, limit, used, available, percent } = credits;

    return (
        <section
            className={cn(
                'flex flex-col gap-3 rounded-xl border bg-card p-4',
                level === 'warning' &&
                    'border-amber-500/50 bg-amber-50 dark:bg-amber-950/30',
                level === 'exhausted' &&
                    'border-destructive/50 bg-destructive/5',
            )}
            aria-label="Créditos de IA de este mes"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <span className="flex items-center gap-1.5 text-sm text-muted-foreground">
                    <Sparkles className="size-4" aria-hidden />
                    Créditos de IA de este mes
                </span>
                <span className="text-xs text-muted-foreground">
                    {limit === null
                        ? 'Sin límite mensual'
                        : `Se renueva el ${longDate(credits.renews_on)}`}
                </span>
            </div>

            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span className="text-2xl font-semibold tracking-tight tabular-nums">
                    {formatCredits(used)}
                    {limit !== null && (
                        <span className="text-base font-normal text-muted-foreground">
                            {' '}
                            / {formatCredits(limit)}
                        </span>
                    )}
                </span>
                <span className="text-sm text-muted-foreground">
                    {limit === null
                        ? 'consumidos'
                        : `consumidos · ${formatCredits(available ?? 0)} disponibles`}
                </span>
            </div>

            {percent !== null && (
                <div
                    className="h-2 overflow-hidden rounded-full bg-muted"
                    role="progressbar"
                    aria-label="Créditos usados"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={percent}
                >
                    <div
                        className={cn(
                            'h-full rounded-full bg-chart-2',
                            level === 'warning' && 'bg-amber-500',
                            level === 'exhausted' && 'bg-destructive',
                        )}
                        style={{ width: `${percent}%` }}
                    />
                </div>
            )}

            {level === 'warning' && (
                <p className="flex items-center gap-2 text-sm">
                    <AlertTriangle className="size-4 shrink-0 text-amber-600" />
                    Ya se usó el {Math.round(percent ?? 0)} % del cupo del mes.
                </p>
            )}
            {level === 'exhausted' && (
                <p className="flex items-center gap-2 text-sm">
                    <AlertTriangle className="size-4 shrink-0 text-destructive" />
                    Créditos agotados: hasta el {longDate(credits.renews_on)} el
                    agente deriva todos los mensajes a una persona del equipo.
                </p>
            )}

            {credits.agents.length > 1 && (
                <ul className="grid gap-1 border-t pt-3 text-sm">
                    {credits.agents.map((agent) => (
                        <li
                            key={agent.id}
                            className="flex items-center justify-between gap-2"
                        >
                            <span className="truncate">{agent.name}</span>
                            <span className="text-muted-foreground tabular-nums">
                                {formatCredits(agent.used)}
                            </span>
                        </li>
                    ))}
                </ul>
            )}

            <p className="text-xs text-muted-foreground">
                1 crédito = US$ 0,01 de uso de inteligencia artificial.
            </p>
        </section>
    );
}
