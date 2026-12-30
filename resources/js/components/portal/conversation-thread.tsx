import {
    BellRing,
    Bot,
    CircleAlert,
    Mail,
    Megaphone,
    Mic,
    PauseCircle,
    UserRoundCheck,
} from 'lucide-react';
import { Fragment } from 'react';
import { formatDay, formatTime } from '@/lib/format';
import { cn } from '@/lib/utils';

export type Message = {
    id: number;
    author: 'agent' | 'contact';
    text: string;
    handover: string | null;
    broadcast?: boolean;
    at: string | null;
};

export type Event = {
    type: string;
    at: string;
    data: { ok?: boolean; error?: string; tipo?: string };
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

/** Mark the agent puts on each line that was an audio (n8n, module Audios). */
const AUDIO_MARK = '[audio] ';

/** What the agent was told about messages it could not read (n8n, modules). */
const UNREAD_NOTE =
    /\n\n\[La persona también mandó (\d+) mensaje\(s\) que no son texto[^\]]*\]$/;

/**
 * A contact's message. Audios arrive transcribed, one per line, and are shown
 * with a microphone; the note about unreadable messages, as a footnote.
 */
function ContactText({ text }: { text: string }) {
    const unread = text.match(UNREAD_NOTE);
    const lines = (unread ? text.slice(0, unread.index) : text).split('\n');

    return (
        <>
            <p className="break-words whitespace-pre-wrap">
                {lines.map((line, i) => (
                    <Fragment key={i}>
                        {i > 0 && '\n'}
                        {line.startsWith(AUDIO_MARK) ? (
                            <>
                                <Mic
                                    className="mr-1 inline size-3.5 align-[-2px] text-muted-foreground"
                                    aria-label="Audio transcrito:"
                                />
                                {line.slice(AUDIO_MARK.length)}
                            </>
                        ) : (
                            line
                        )}
                    </Fragment>
                ))}
            </p>
            {unread && (
                <p className="mt-1 text-xs text-muted-foreground">
                    {unread[1] === '1'
                        ? 'También mandó un mensaje que no es texto.'
                        : `También mandó ${unread[1]} mensajes que no son texto.`}
                </p>
            )}
        </>
    );
}

/**
 * The conversation of a contact with an agent: messages, handover summaries
 * and the events (alerts, messages while with the team) in time order.
 */
export function ConversationThread({
    messages,
    events,
}: {
    messages: Message[];
    events: Event[];
}) {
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

    if (items.length === 0) {
        return (
            <p className="rounded-xl border border-dashed p-6 text-center text-sm text-muted-foreground">
                Todavía no hay mensajes.
            </p>
        );
    }

    return (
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
                                            item.message.author === 'agent'
                                                ? 'justify-end'
                                                : 'justify-start',
                                        )}
                                    >
                                        <div
                                            className={cn(
                                                'max-w-[85%] rounded-2xl px-4 py-2 text-sm shadow-xs sm:max-w-[70%]',
                                                item.message.author === 'agent'
                                                    ? 'rounded-br-sm bg-primary text-primary-foreground'
                                                    : 'rounded-bl-sm border bg-card',
                                            )}
                                        >
                                            {item.message.author ===
                                                'agent' && (
                                                <span className="mb-0.5 flex items-center gap-1 text-xs opacity-75">
                                                    {item.message.broadcast ? (
                                                        <>
                                                            <Megaphone className="size-3" />{' '}
                                                            Difusión
                                                        </>
                                                    ) : (
                                                        <>
                                                            <Bot className="size-3" />{' '}
                                                            Agente
                                                        </>
                                                    )}
                                                </span>
                                            )}
                                            {item.message.author === 'agent' ? (
                                                <p className="break-words whitespace-pre-wrap">
                                                    {item.message.text}
                                                </p>
                                            ) : (
                                                <ContactText
                                                    text={item.message.text}
                                                />
                                            )}
                                            <span className="mt-1 block text-right text-[11px] tabular-nums opacity-60">
                                                {formatTime(item.message.at)}
                                            </span>
                                        </div>
                                    </div>
                                )}
                                {item.message.handover !== null && (
                                    <div className="mx-auto w-full max-w-xl rounded-xl border border-chart-1/40 bg-card p-3 text-sm">
                                        <p className="flex items-center gap-1.5 font-medium">
                                            <UserRoundCheck className="size-4 text-chart-1" />
                                            Derivada a una persona del equipo
                                        </p>
                                        {item.message.handover !== '' && (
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
    );
}
