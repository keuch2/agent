import { money } from '@/components/portal/order-card';
import { formatNumber } from '@/lib/format';

type Count = { label: string; count: number };

type Day = { date: string; count: number };

export type SalesBoardData = {
    new: {
        total: number;
        by_day: { date: string; count: number }[];
        by_country: Count[];
        by_origin: Count[];
        by_type: { label: string; rows: Count[] } | null;
    };
    sellers:
        | {
              name: string;
              assigned: number;
              orders: number;
              order_total: number;
              sales: number;
              sales_total: number;
              conversion: number | null;
          }[]
        | null;
    with_orders: boolean;
    pending: {
        unanswered: number;
        follow_ups: number | null;
        repurchases: number | null;
    };
    usage: {
        conversations: number;
        price: number;
        currency: string;
        total: number;
        month_start: string;
    };
};

/** A ranked list with a bar per row, proportional to the largest. */
function Breakdown({ title, rows }: { title: string; rows: Count[] }) {
    const max = Math.max(1, ...rows.map((row) => row.count));

    return (
        <figure className="rounded-xl border bg-card p-4">
            <figcaption className="mb-3 text-sm font-medium">
                {title}
            </figcaption>
            {rows.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Sin personas nuevas en el período.
                </p>
            ) : (
                <ul className="space-y-2 text-sm">
                    {rows.slice(0, 8).map((row) => (
                        <li key={row.label}>
                            <div className="flex justify-between gap-3">
                                <span className="truncate">{row.label}</span>
                                <span className="tabular-nums">
                                    {formatNumber(row.count)}
                                </span>
                            </div>
                            <div
                                className="mt-1 h-1.5 rounded-full bg-muted"
                                aria-hidden
                            >
                                <div
                                    className="h-full rounded-full bg-primary"
                                    style={{
                                        width: `${(row.count / max) * 100}%`,
                                    }}
                                />
                            </div>
                        </li>
                    ))}
                </ul>
            )}
        </figure>
    );
}

/** New contacts of each day of the period, as bars. */
function NewPerDay({ days, total }: { days: Day[]; total: number }) {
    const max = Math.max(1, ...days.map((day) => day.count));
    const label = (date: string) =>
        new Date(`${date}T12:00:00`).toLocaleDateString('es-PY', {
            day: 'numeric',
            month: 'numeric',
        });

    return (
        <figure className="rounded-xl border bg-card p-4">
            <figcaption className="mb-3 flex flex-wrap justify-between gap-2 text-sm font-medium">
                Personas nuevas por día
                <span className="font-normal text-muted-foreground">
                    {formatNumber(total)} en el período · el día más alto,{' '}
                    {formatNumber(max === 1 && total === 0 ? 0 : max)}
                </span>
            </figcaption>
            <div
                className="flex h-24 items-end gap-px"
                role="img"
                aria-label={`Personas nuevas por día: ${formatNumber(total)} en el período`}
            >
                {days.map((day) => (
                    <div
                        key={day.date}
                        title={`${label(day.date)}: ${formatNumber(day.count)}`}
                        className="flex-1 rounded-t-sm bg-primary"
                        style={{
                            height: `${Math.max(day.count > 0 ? 4 : 1, (day.count / max) * 100)}%`,
                            opacity: day.count > 0 ? 1 : 0.15,
                        }}
                    />
                ))}
            </div>
            <div className="mt-1 flex justify-between text-xs text-muted-foreground tabular-nums">
                <span>{days.length > 0 && label(days[0].date)}</span>
                <span>
                    {days.length > 0 && label(days[days.length - 1].date)}
                </span>
            </div>
        </figure>
    );
}

function Fact({
    label,
    value,
    hint,
}: {
    label: string;
    value: string;
    hint?: string;
}) {
    return (
        <div className="flex flex-col gap-1 rounded-xl border bg-card p-4">
            <span className="text-sm text-muted-foreground">{label}</span>
            <span className="text-2xl font-semibold tracking-tight tabular-nums">
                {value}
            </span>
            {hint && (
                <span className="text-xs text-muted-foreground">{hint}</span>
            )}
        </div>
    );
}

/**
 * Sales board of the dashboard (module "tablero"). Each block shows only if
 * the tenant has the module that feeds it.
 */
export function SalesBoard({
    board,
    currency,
}: {
    board: SalesBoardData;
    currency: string;
}) {
    const { usage, pending } = board;
    const month = new Date(`${usage.month_start}T12:00:00`).toLocaleDateString(
        'es-PY',
        { month: 'long' },
    );

    return (
        <section className="flex flex-col gap-4" aria-label="Ventas">
            <h2 className="text-lg font-semibold tracking-tight">Ventas</h2>

            <div className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
                <Fact
                    label="Esperando respuesta"
                    value={formatNumber(pending.unanswered)}
                    hint="Conversaciones de la última semana con el último mensaje sin contestar"
                />
                {pending.follow_ups !== null && (
                    <Fact
                        label="Seguimientos en curso"
                        value={formatNumber(pending.follow_ups)}
                        hint="Personas a las que el agente les va a volver a escribir"
                    />
                )}
                {pending.repurchases !== null && (
                    <Fact
                        label="Recompras cerca"
                        value={formatNumber(pending.repurchases)}
                        hint="Les toca volver a comprar en los próximos 14 días, o ya les tocaba"
                    />
                )}
                <Fact
                    label={`Conversaciones de ${month}`}
                    value={formatNumber(usage.conversations)}
                    hint={
                        usage.price > 0
                            ? `${money(usage.price, usage.currency)} cada una: ${money(usage.total, usage.currency)} en el mes`
                            : 'Cada persona atendida cuenta una vez por cada 24 horas'
                    }
                />
            </div>

            <NewPerDay days={board.new.by_day} total={board.new.total} />

            <div className="grid gap-4 lg:grid-cols-3">
                <Breakdown
                    title={`Personas nuevas por país (${formatNumber(board.new.total)})`}
                    rows={board.new.by_country}
                />
                <Breakdown
                    title="Personas nuevas por origen"
                    rows={board.new.by_origin}
                />
                {board.new.by_type && (
                    <Breakdown
                        title={`Personas nuevas por ${board.new.by_type.label.toLowerCase()}`}
                        rows={board.new.by_type.rows}
                    />
                )}
            </div>

            {board.sellers && (
                <div className="overflow-x-auto rounded-xl border">
                    <table className="w-full text-sm">
                        <caption className="border-b bg-card p-4 text-left font-medium">
                            Por vendedor, en el período
                        </caption>
                        <thead className="bg-muted/50 text-left text-xs text-muted-foreground">
                            <tr>
                                <th className="px-4 py-2 font-medium">
                                    Vendedor
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Personas asignadas
                                </th>
                                {board.with_orders && (
                                    <th className="px-4 py-2 text-right font-medium">
                                        Pedidos
                                    </th>
                                )}
                                <th className="px-4 py-2 text-right font-medium">
                                    Ventas
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Monto vendido
                                </th>
                                <th className="px-4 py-2 text-right font-medium">
                                    Conversión
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {board.sellers.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-4 py-6 text-center text-muted-foreground"
                                    >
                                        Sin asignaciones ni ventas en el
                                        período.
                                    </td>
                                </tr>
                            )}
                            {board.sellers.map((seller) => (
                                <tr key={seller.name} className="border-t">
                                    <td className="px-4 py-2 font-medium">
                                        {seller.name}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {formatNumber(seller.assigned)}
                                    </td>
                                    {board.with_orders && (
                                        <td className="px-4 py-2 text-right tabular-nums">
                                            {formatNumber(seller.orders)}
                                            {seller.order_total > 0 && (
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    ·{' '}
                                                    {money(
                                                        seller.order_total,
                                                        currency,
                                                    )}
                                                </span>
                                            )}
                                        </td>
                                    )}
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {formatNumber(seller.sales)}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {money(seller.sales_total, currency)}
                                    </td>
                                    <td className="px-4 py-2 text-right tabular-nums">
                                        {seller.conversion === null
                                            ? '—'
                                            : `${seller.conversion.toLocaleString('es-PY')} %`}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}
