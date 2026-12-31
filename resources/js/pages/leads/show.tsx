import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BadgeDollarSign,
    Trash2,
    UserRoundCheck,
} from 'lucide-react';
import { useState } from 'react';
import LeadController from '@/actions/App/Http/Controllers/Portal/LeadController';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
import { money, OrderCard } from '@/components/portal/order-card';
import type { Order } from '@/components/portal/order-card';
import { ConversationThread } from '@/components/portal/conversation-thread';
import type { Event, Message } from '@/components/portal/conversation-thread';
import { stageClass } from '@/components/portal/funnel-dialog';
import { TagsField } from '@/components/portal/tags-field';
import type { Stage } from '@/components/portal/funnel-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, index, tags as tagsRoute } from '@/routes/leads';

type Lead = {
    id: number;
    display_name: string | null;
    name: string | null;
    profile_name: string | null;
    phone: string;
    channel: 'whatsapp' | 'facebook' | 'instagram';
    agent: string;
    email: string | null;
    contact_phone: string | null;
    company: string | null;
    interest: string | null;
    notes: string | null;
    next_follow_up_on: string | null;
    lead_stage_id: number | null;
    owner_id: number | null;
    first_message_at: string | null;
    last_message_at: string | null;
    message_count: number;
    handed_over: boolean;
    paused_until: string | null;
    source: 'agent' | 'manual';
    tags: string[];
};

type Props = {
    lead: Lead;
    allTags: string[];
    stages: Stage[];
    owners: { value: number; label: string }[];
    canEdit: boolean;
    canEditContactPhone: boolean;
    messages: Message[];
    profile: {
        fields: { label: string; value: string }[];
        origin: {
            type: string;
            title: string | null;
            url: string | null;
        } | null;
    } | null;
    orders: { label: string; rows: Order[] } | null;
    seller: { name: string; since: string } | null;
    crm: {
        history: {
            id: number;
            at: string;
            from: string | null;
            to: string;
            kind: string;
            author: string;
            note: string | null;
        }[];
        sales: {
            id: number;
            at: string;
            amount: number;
            currency: string;
            note: string | null;
        }[];
        currency: string;
        canSell: boolean;
        canLose: boolean;
    } | null;
    events: Event[];
};

const CHANNELS = {
    whatsapp: 'WhatsApp',
    facebook: 'Messenger de Facebook',
    instagram: 'Instagram',
};

function Field({
    id,
    label,
    error,
    children,
}: {
    id: string;
    label: string;
    error?: string;
    children: React.ReactNode;
}) {
    return (
        <div className="grid gap-1.5">
            <Label htmlFor={id}>{label}</Label>
            {children}
            <InputError message={error} />
        </div>
    );
}

function Fact({ label, value }: { label: string; value: React.ReactNode }) {
    return (
        <div className="flex justify-between gap-3 py-1.5 text-sm">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right tabular-nums">{value}</dd>
        </div>
    );
}

export default function LeadShow({
    lead,
    allTags,
    stages,
    owners,
    canEdit,
    canEditContactPhone,
    messages,
    profile,
    orders,
    seller,
    crm,
    events,
}: Props) {
    const [closing, setClosing] = useState<'sale' | 'lost' | null>(null);
    const title = lead.display_name ?? lead.phone;
    const stage = stages.find((s) => s.id === lead.lead_stage_id);
    const [tags, setTags] = useState(lead.tags);
    const saveTags = (next: string[]) => {
        setTags(next);
        router.put(
            tagsRoute.url(lead.id),
            { tags: next },
            { preserveScroll: true, preserveState: true },
        );
    };

    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="ghost" size="icon" asChild>
                        <Link href={index()} aria-label="Volver a leads">
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-xl font-semibold tracking-tight">
                            {title}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {lead.display_name && (
                                <span className="tabular-nums">
                                    {lead.phone} ·{' '}
                                </span>
                            )}
                            {lead.agent}
                        </p>
                    </div>
                    {stage && (
                        <Badge
                            variant="outline"
                            className={cn('py-1', stageClass(stage.kind))}
                        >
                            {stage.name}
                        </Badge>
                    )}
                    {lead.paused_until && (
                        <Badge variant="secondary" className="py-1">
                            <UserRoundCheck /> Lo atiende el equipo hasta el{' '}
                            {formatDateTime(lead.paused_until)}
                        </Badge>
                    )}
                </div>

                <div className="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_22rem]">
                    <section
                        aria-label="Ficha del lead"
                        className="rounded-xl border bg-card p-4 lg:order-2"
                    >
                        {crm &&
                            (crm.canSell ||
                                crm.canLose ||
                                crm.sales.length > 0) && (
                                <div className="mb-5 border-b pb-4">
                                    <h2 className="mb-2 font-medium">Venta</h2>
                                    {crm.sales.length > 0 && (
                                        <ul className="divide-y text-sm">
                                            {crm.sales.map((sale) => (
                                                <li
                                                    key={sale.id}
                                                    className="flex justify-between gap-3 py-1.5"
                                                >
                                                    <span className="text-muted-foreground">
                                                        {formatDateTime(
                                                            sale.at,
                                                        )}
                                                        {sale.note &&
                                                            ` · ${sale.note}`}
                                                    </span>
                                                    <span className="font-medium tabular-nums">
                                                        {money(
                                                            sale.amount,
                                                            sale.currency,
                                                        )}
                                                    </span>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                    {(crm.canSell || crm.canLose) && (
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {crm.canSell && (
                                                <Button
                                                    size="sm"
                                                    onClick={() =>
                                                        setClosing('sale')
                                                    }
                                                >
                                                    <BadgeDollarSign /> Marcar
                                                    venta
                                                </Button>
                                            )}
                                            {crm.canLose && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        setClosing('lost')
                                                    }
                                                >
                                                    No se concretó
                                                </Button>
                                            )}
                                        </div>
                                    )}
                                </div>
                            )}
                        <h2 className="mb-3 font-medium">Etiquetas</h2>
                        <div className="mb-5">
                            {!canEdit && tags.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Sin etiquetas.
                                </p>
                            ) : (
                                <TagsField
                                    value={tags}
                                    onChange={saveTags}
                                    suggestions={allTags}
                                    disabled={!canEdit}
                                />
                            )}
                        </div>
                        <h2 className="mb-3 font-medium">Ficha</h2>
                        <Form
                            {...LeadController.update.form(lead.id)}
                            options={{ preserveScroll: true }}
                            className="space-y-4"
                        >
                            {({ processing, errors, isDirty }) => (
                                <fieldset
                                    disabled={!canEdit}
                                    className="space-y-4"
                                >
                                    <Field
                                        id="lead_stage_id"
                                        label="Etapa"
                                        error={errors.lead_stage_id}
                                    >
                                        <NativeSelect
                                            key={lead.lead_stage_id}
                                            id="lead_stage_id"
                                            name="lead_stage_id"
                                            defaultValue={
                                                lead.lead_stage_id ?? ''
                                            }
                                            options={stages.map((s) => ({
                                                value: s.id,
                                                label: s.name,
                                            }))}
                                        />
                                    </Field>
                                    <div className="grid grid-cols-2 gap-3">
                                        <Field
                                            id="owner_id"
                                            label="Responsable"
                                            error={errors.owner_id}
                                        >
                                            <NativeSelect
                                                key={lead.owner_id}
                                                id="owner_id"
                                                name="owner_id"
                                                defaultValue={
                                                    lead.owner_id ?? ''
                                                }
                                                placeholder="Sin asignar"
                                                options={owners}
                                            />
                                        </Field>
                                        <Field
                                            id="next_follow_up_on"
                                            label="Próximo seguimiento"
                                            error={errors.next_follow_up_on}
                                        >
                                            <Input
                                                id="next_follow_up_on"
                                                name="next_follow_up_on"
                                                type="date"
                                                defaultValue={
                                                    lead.next_follow_up_on ?? ''
                                                }
                                            />
                                        </Field>
                                    </div>
                                    <Field
                                        id="name"
                                        label="Nombre"
                                        error={errors.name}
                                    >
                                        <Input
                                            id="name"
                                            name="name"
                                            defaultValue={lead.name ?? ''}
                                            placeholder={
                                                lead.profile_name ?? undefined
                                            }
                                            autoComplete="off"
                                        />
                                    </Field>
                                    <Field
                                        id="email"
                                        label="Email"
                                        error={errors.email}
                                    >
                                        <Input
                                            id="email"
                                            name="email"
                                            type="email"
                                            defaultValue={lead.email ?? ''}
                                            autoComplete="off"
                                        />
                                    </Field>
                                    {canEditContactPhone && (
                                        <Field
                                            id="contact_phone"
                                            label="Teléfono de contacto"
                                            error={errors.contact_phone}
                                        >
                                            <Input
                                                id="contact_phone"
                                                name="contact_phone"
                                                type="tel"
                                                defaultValue={
                                                    lead.contact_phone ?? ''
                                                }
                                                autoComplete="off"
                                            />
                                        </Field>
                                    )}
                                    <Field
                                        id="company"
                                        label="Empresa"
                                        error={errors.company}
                                    >
                                        <Input
                                            id="company"
                                            name="company"
                                            defaultValue={lead.company ?? ''}
                                            autoComplete="off"
                                        />
                                    </Field>
                                    <Field
                                        id="interest"
                                        label="Servicio de interés"
                                        error={errors.interest}
                                    >
                                        <Input
                                            id="interest"
                                            name="interest"
                                            defaultValue={lead.interest ?? ''}
                                            autoComplete="off"
                                        />
                                    </Field>
                                    <Field
                                        id="notes"
                                        label="Notas"
                                        error={errors.notes}
                                    >
                                        <textarea
                                            id="notes"
                                            name="notes"
                                            rows={5}
                                            maxLength={5000}
                                            defaultValue={lead.notes ?? ''}
                                            className="w-full rounded-md border border-input bg-transparent px-3 py-2 text-base shadow-xs outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 md:text-sm dark:bg-input/30"
                                        />
                                    </Field>
                                    {canEdit ? (
                                        <Button
                                            disabled={processing || !isDirty}
                                            className="w-full"
                                        >
                                            Guardar ficha
                                        </Button>
                                    ) : (
                                        <p className="text-sm text-muted-foreground">
                                            Podés ver la ficha, pero no
                                            editarla.
                                        </p>
                                    )}
                                </fieldset>
                            )}
                        </Form>

                        <dl className="mt-4 divide-y border-t pt-2">
                            <Fact
                                label="Canal"
                                value={CHANNELS[lead.channel]}
                            />
                            {lead.profile_name && (
                                <Fact
                                    label="Nombre de perfil"
                                    value={lead.profile_name}
                                />
                            )}
                            <Fact
                                label="Primer mensaje"
                                value={formatDateTime(lead.first_message_at)}
                            />
                            <Fact
                                label="Último mensaje"
                                value={formatDateTime(lead.last_message_at)}
                            />
                            <Fact label="Mensajes" value={lead.message_count} />
                            {seller && (
                                <Fact
                                    label="Vendedor asignado"
                                    value={`${seller.name}, desde el ${formatDateTime(seller.since)}`}
                                />
                            )}
                            <Fact
                                label="Derivado al equipo"
                                value={lead.handed_over ? 'Sí' : 'No'}
                            />
                            <Fact
                                label="Origen"
                                value={
                                    lead.source === 'manual'
                                        ? 'Cargado por el equipo'
                                        : 'Le escribió al agente'
                                }
                            />
                        </dl>
                        {crm && crm.history.length > 0 && (
                            <div className="mt-4 border-t pt-3">
                                <h3 className="text-sm font-medium">
                                    Historial de etapas
                                </h3>
                                <ol className="divide-y text-sm">
                                    {crm.history.map((change) => (
                                        <li key={change.id} className="py-1.5">
                                            <p>
                                                {change.from &&
                                                change.from !== change.to
                                                    ? `${change.from} → `
                                                    : ''}
                                                <span className="font-medium">
                                                    {change.to}
                                                </span>
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {formatDateTime(change.at)} ·{' '}
                                                {change.author}
                                                {change.note &&
                                                    ` · ${change.note}`}
                                            </p>
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        )}
                        {profile && (
                            <div className="mt-4 border-t pt-3">
                                <h3 className="text-sm font-medium">
                                    Datos que tomó el agente
                                </h3>
                                <dl className="divide-y">
                                    {profile.fields.map((field) => (
                                        <Fact
                                            key={field.label}
                                            label={field.label}
                                            value={field.value}
                                        />
                                    ))}
                                    {profile.origin && (
                                        <Fact
                                            label="Llegó desde"
                                            value={
                                                profile.origin.url ? (
                                                    <a
                                                        href={
                                                            profile.origin.url
                                                        }
                                                        target="_blank"
                                                        rel="noreferrer"
                                                        className="underline underline-offset-2"
                                                    >
                                                        {profile.origin.type}
                                                        {profile.origin.title &&
                                                            `: ${profile.origin.title}`}
                                                    </a>
                                                ) : (
                                                    `${profile.origin.type}${profile.origin.title ? `: ${profile.origin.title}` : ''}`
                                                )
                                            }
                                        />
                                    )}
                                </dl>
                            </div>
                        )}
                        {orders && orders.rows.length > 0 && (
                            <div className="mt-4 border-t pt-3">
                                <h3 className="text-sm font-medium">
                                    Lo que le tomó el agente
                                </h3>
                                <ul className="divide-y">
                                    {orders.rows.map((order) => (
                                        <OrderCard
                                            key={order.id}
                                            order={order}
                                            label={orders.label}
                                        />
                                    ))}
                                </ul>
                            </div>
                        )}
                        {canEdit && (
                            <Button
                                variant="ghost"
                                size="sm"
                                className="mt-3 text-destructive hover:text-destructive"
                                onClick={() => {
                                    if (
                                        confirm(
                                            '¿Borrar este lead? Deja de aparecer en la lista y en las difusiones. Si vuelve a escribirle al agente, reaparece.',
                                        )
                                    ) {
                                        router.delete(destroy.url(lead.id));
                                    }
                                }}
                            >
                                <Trash2 /> Borrar lead
                            </Button>
                        )}
                    </section>

                    <section
                        aria-label="Historial de conversaciones"
                        className="flex flex-col gap-3 lg:order-1"
                    >
                        <h2 className="font-medium">
                            Historial de conversaciones
                        </h2>
                        <ConversationThread
                            messages={messages}
                            events={events}
                        />
                    </section>
                </div>
            </div>
            {crm && (
                <ClosingDialog
                    leadId={lead.id}
                    kind={closing}
                    currency={crm.currency}
                    onClose={() => setClosing(null)}
                />
            )}
        </>
    );
}

function ClosingDialog({
    leadId,
    kind,
    currency,
    onClose,
}: {
    leadId: number;
    kind: 'sale' | 'lost' | null;
    currency: string;
    onClose: () => void;
}) {
    const sale = kind === 'sale';

    return (
        <Dialog
            open={kind !== null}
            onOpenChange={(value) => !value && onClose()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {sale ? 'Marcar venta' : 'No se concretó'}
                    </DialogTitle>
                    <DialogDescription>
                        {sale
                            ? 'El lead pasa a la etapa de venta y el monto queda en su historial.'
                            : 'El lead pasa a la etapa de no concretado, con el motivo.'}
                    </DialogDescription>
                </DialogHeader>
                {kind !== null && (
                    <Form
                        {...(sale
                            ? LeadController.sale.form(leadId)
                            : LeadController.lose.form(leadId))}
                        options={{ preserveScroll: true }}
                        onSuccess={onClose}
                        className="space-y-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {sale && (
                                    <Field
                                        id="amount"
                                        label={`Monto (${currency})`}
                                        error={errors.amount}
                                    >
                                        <Input
                                            id="amount"
                                            name="amount"
                                            type="number"
                                            min={0}
                                            step="0.01"
                                            required
                                        />
                                    </Field>
                                )}
                                <Field
                                    id="note"
                                    label={sale ? 'Nota (opcional)' : 'Motivo'}
                                    error={errors.note}
                                >
                                    <Input
                                        id="note"
                                        name="note"
                                        maxLength={500}
                                        required={!sale}
                                    />
                                </Field>
                                <DialogFooter>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={onClose}
                                    >
                                        Cancelar
                                    </Button>
                                    <Button disabled={processing}>
                                        Guardar
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                )}
            </DialogContent>
        </Dialog>
    );
}

LeadShow.layout = {
    breadcrumbs: [{ title: 'Leads', href: index() }],
};
