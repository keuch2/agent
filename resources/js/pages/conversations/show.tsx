import { Head, Link } from '@inertiajs/react';
import {
    ArrowLeft,
    BellRing,
    Bot,
    CircleAlert,
    Mail,
    PauseCircle,
    UserRoundCheck,
} from 'lucide-react';
import { Fragment } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatDay, formatTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import { index } from '@/routes/conversations';

type Message = {
    id: number;
    author: 'agent' | 'contact';
    text: string;
    handover: string | null;
    at: string | null;
};

type Event = {
    type: string;
    at: string;
    data: { ok?: boolean; error?: string; tipo?: string };
};

type Props = {
    conversation: {
        id: number;
        agent: string;
        contact: string | null;
        phone: string;
        paused_until: string | null;
    };
    messages: Message[];
    events: Event[];
};

const EVENT_LABELS: Record<string, string> = {
    aviso_email: 'Aviso al equipo por email',
    aviso_whatsapp: 'Aviso al equipo por WhatsApp',
    mensaje_en_pausa: 'El cliente escribió mientras lo atendía el equipo',
    no_texto: 'El cliente envió un mensaje que no es texto',
};

type Item =
    | { kind: 'message'; at: string | null; message: Message }
    | { kind: 'event'; at: string; event: Event };

function EventNote({ event }: { event: Event }) {
    const failed = event.data.ok === false;
    const Icon = failed
        ? CircleAlert
        : event.type === 'aviso_email'
          ? Mail
          : event.type === 'aviso_whatsapp'
            ? BellRing
            : PauseCircle;

    return (
        <div className="flex justify-center">
            <span
                className={cn(
                    'inline-flex max-w-full items-center gap-1.5 rounded-full border bg-background px-3 py-1 text-xs text-muted-foreground',
                    failed &&
                        'border-amber-500/50 text-amber-700 dark:text-amber-400',
                )}
            >
                <Icon className="size-3.5 shrink-0" />
                <span className="truncate">
                    {EVENT_LABELS[event.type] ?? event.type}
                    {failed && ' · no se pudo enviar'}
                    {event.data.tipo && ` (${event.data.tipo})`}
                </span>
                <span className="tabular-nums">{formatTime(event.at)}</span>
            </span>
        </div>
    );
}

export default function ConversationShow({
    conversation,
    messages,
    events,
}: Props) {
    const items: Item[] = [
        ...messages.map((message) => ({
            kind: 'message' as const,
            at: message.at,
            message,
        })),
        ...events.map((event) => ({
            kind: 'event' as const,
            at: event.at,
            event,
        })),
    ].sort((a, b) => (a.at ?? '').localeCompare(b.at ?? ''));

    let lastDay = '';

    return (
        <>
            <Head title={conversation.contact ?? conversation.phone} />
            <div className="flex flex-col gap-4 p-4">
                <div className="flex flex-wrap items-center gap-3">
                    <Button variant="ghost" size="icon" asChild>
                        <Link
                            href={index()}
                            aria-label="Volver a conversaciones"
                        >
                            <ArrowLeft />
                        </Link>
                    </Button>
                    <div className="min-w-0 flex-1">
                        <h1 className="truncate text-xl font-semibold tracking-tight">
                            {conversation.contact ?? conversation.phone}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {conversation.contact && (
                                <span className="tabular-nums">
                                    {conversation.phone} ·{' '}
                                </span>
                            )}
                            {conversation.agent}
                        </p>
                    </div>
                    {conversation.paused_until && (
                        <Badge variant="secondary" className="py-1">
                            <UserRoundCheck /> La atiende el equipo hasta el{' '}
                            {formatDateTime(conversation.paused_until)}
                        </Badge>
                    )}
                </div>

                <div className="flex flex-col gap-3 rounded-xl border bg-muted/30 p-4 sm:p-6">
                    {items.map((item) => {
                        const day = item.at ? formatDay(item.at) : '';
                        const showDay = day !== '' && day !== lastDay;
                        lastDay = day || lastDay;

                        return (
                            <Fragment
                                key={
                                    item.kind === 'message'
                                        ? `m${item.message.id}`
                                        : `e${item.at}${item.event.type}`
                                }
                            >
                                {showDay && (
                                    <div className="my-2 text-center text-xs font-medium text-muted-foreground first-letter:uppercase">
                                        {day}
                                    </div>
                                )}
                                {item.kind === 'event' ? (
                                    <EventNote event={item.event} />
                                ) : (
                                    <>
                                        {item.message.text !== '' && (
                                            <div
                                                className={cn(
                                                    'flex',
                                                    item.message.author ===
                                                        'agent'
                                                        ? 'justify-end'
                                                        : 'justify-start',
                                                )}
                                            >
                                                <div
                                                    className={cn(
                                                        'max-w-[85%] rounded-2xl px-4 py-2 text-sm shadow-xs sm:max-w-[70%]',
                                                        item.message.author ===
                                                            'agent'
                                                            ? 'rounded-br-sm bg-primary text-primary-foreground'
                                                            : 'rounded-bl-sm border bg-card',
                                                    )}
                                                >
                                                    {item.message.author ===
                                                        'agent' && (
                                                        <span className="mb-0.5 flex items-center gap-1 text-xs opacity-75">
                                                            <Bot className="size-3" />{' '}
                                                            Agente
                                                        </span>
                                                    )}
                                                    <p className="break-words whitespace-pre-wrap">
                                                        {item.message.text}
                                                    </p>
                                                    <span className="mt-1 block text-right text-[11px] tabular-nums opacity-60">
                                                        {formatTime(
                                                            item.message.at,
                                                        )}
                                                    </span>
                                                </div>
                                            </div>
                                        )}
                                        {item.message.handover !== null && (
                                            <div className="mx-auto w-full max-w-xl rounded-xl border border-chart-1/40 bg-card p-3 text-sm">
                                                <p className="flex items-center gap-1.5 font-medium">
                                                    <UserRoundCheck className="size-4 text-chart-1" />
                                                    Derivada a una persona del
                                                    equipo
                                                </p>
                                                {item.message.handover !==
                                                    '' && (
                                                    <p className="mt-1 text-muted-foreground">
                                                        {item.message.handover}
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                    </>
                                )}
                            </Fragment>
                        );
                    })}
                </div>
            </div>
        </>
    );
}

ConversationShow.layout = {
    breadcrumbs: [{ title: 'Conversaciones', href: index() }],
};
