import { Head, Link } from '@inertiajs/react';
import { Download, ShoppingCart } from 'lucide-react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { money, OrderItems } from '@/components/portal/order-card';
import type { Order } from '@/components/portal/order-card';
import { Pagination } from '@/components/portal/pagination';
import { formatDateTime } from '@/lib/format';
import { Button } from '@/components/ui/button';
import { show as showLead } from '@/routes/leads';
import { exportMethod as exportOrders } from '@/routes/orders';
import type { Option, Paginated } from '@/types';

type Row = Order & {
    contact: string;
    lead_id: number | null;
    agent: string | null;
};

type Props = {
    orders: Paginated<Row>;
    label: string;
    status: string;
    statuses: Option[];
    agents: { id: number; name: string }[];
    agent: number | null;
    canExport: boolean;
};

export default function OrdersIndex({
    orders,
    label,
    status,
    statuses,
    agents,
    agent,
    canExport,
}: Props) {
    const title = `${label.charAt(0).toUpperCase()}${label.slice(1)}s`;

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={title}
                        description="Lo que tomó el agente. Se toma recién cuando la persona confirma el resumen; hasta entonces figura como sin confirmar."
                    />
                    {canExport && (
                        <Button variant="outline" asChild>
                            <a
                                href={exportOrders.url(
                                    agent === null
                                        ? undefined
                                        : { query: { agent } },
                                )}
                            >
                                <Download /> Exportar a Excel (CSV)
                            </a>
                        </Button>
                    )}
                </div>
                <div className="flex flex-wrap gap-3">
                    <FilterSelect
                        name="status"
                        label="Estado"
                        value={status}
                        options={statuses}
                        placeholder="Tomados"
                    />
                    {agents.length > 1 && (
                        <FilterSelect
                            name="agent"
                            label="Agente"
                            value={agent}
                            placeholder="Todos los agentes"
                            options={agents.map((a) => ({
                                value: a.id,
                                label: a.name,
                            }))}
                        />
                    )}
                </div>

                {orders.data.length === 0 ? (
                    <EmptyState
                        icon={ShoppingCart}
                        title="No hay nada en este estado"
                        description="Cuando una persona confirme el resumen que le muestra el agente, aparece acá."
                    />
                ) : (
                    <ul className="divide-y rounded-xl border">
                        {orders.data.map((order) => (
                            <li
                                key={order.id}
                                className="grid gap-2 p-4 sm:grid-cols-[14rem_1fr_auto]"
                            >
                                <div>
                                    <p className="font-medium">
                                        {order.number === null
                                            ? 'Sin número'
                                            : `N° ${order.number}`}
                                    </p>
                                    <p className="text-sm">
                                        {order.lead_id === null ? (
                                            order.contact
                                        ) : (
                                            <Link
                                                href={showLead(order.lead_id)}
                                                className="underline underline-offset-2"
                                            >
                                                {order.contact}
                                            </Link>
                                        )}
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {formatDateTime(order.at)}
                                        {agents.length > 1 &&
                                            order.agent &&
                                            ` · ${order.agent}`}
                                    </p>
                                </div>
                                <div>
                                    <OrderItems order={order} />
                                </div>
                                <p className="font-medium tabular-nums sm:text-right">
                                    {order.total === null
                                        ? 'Total a confirmar'
                                        : money(order.total, order.currency)}
                                </p>
                            </li>
                        ))}
                    </ul>
                )}
                <Pagination page={orders} />
            </div>
        </>
    );
}
