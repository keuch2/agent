import { formatDateTime } from '@/lib/format';

export type Order = {
    id: number;
    number: number | null;
    status: string;
    total: number | null;
    currency: string;
    notes: string;
    at: string;
    items: {
        description: string;
        code: string | null;
        quantity: number;
        price: number | null;
        out_of_stock: boolean;
    }[];
};

export function money(value: number, currency: string): string {
    return currency === 'PYG'
        ? `Gs. ${new Intl.NumberFormat('es-PY', { maximumFractionDigits: 0 }).format(value)}`
        : `${currency} ${new Intl.NumberFormat('es-PY', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(value)}`;
}

const quantity = new Intl.NumberFormat('es-PY', { maximumFractionDigits: 2 });

/** The lines of an order or quote, as the contact saw them. */
export function OrderItems({ order }: { order: Order }) {
    return (
        <>
            <ul className="space-y-0.5 text-sm">
                {order.items.map((item, i) => (
                    <li key={i}>
                        {quantity.format(item.quantity)} × {item.description}
                        {item.price !== null && (
                            <span className="text-muted-foreground">
                                {' '}
                                —{' '}
                                {money(
                                    item.price * item.quantity,
                                    order.currency,
                                )}
                            </span>
                        )}
                        {item.out_of_stock && (
                            <span className="text-amber-700 dark:text-amber-400">
                                {' '}
                                · sin stock cargado
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            {order.notes && (
                <p className="mt-1 text-sm text-muted-foreground">
                    {order.notes}
                </p>
            )}
        </>
    );
}

/** An order of a contact, for the lead page. */
export function OrderCard({ order, label }: { order: Order; label: string }) {
    return (
        <li className="py-2">
            <p className="flex justify-between gap-3 text-sm font-medium">
                <span className="first-letter:uppercase">
                    {label} N° {order.number}
                </span>
                <span className="tabular-nums">
                    {order.total === null
                        ? 'Total a confirmar'
                        : money(order.total, order.currency)}
                </span>
            </p>
            <p className="mb-1 text-xs text-muted-foreground">
                {formatDateTime(order.at)}
            </p>
            <OrderItems order={order} />
        </li>
    );
}
