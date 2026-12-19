import {
    ExternalLink,
    FileText,
    Image,
    Phone,
    Reply,
    Video,
} from 'lucide-react';
import { Fragment } from 'react';

export type TemplatePreviewData = {
    header: string | null;
    media: 'image' | 'video' | 'document' | null;
    body: string;
    footer: string | null;
    buttons: { type: string; text: string }[];
};

const MEDIA = {
    image: { icon: Image, label: 'Imagen' },
    video: { icon: Video, label: 'Video' },
    document: { icon: FileText, label: 'Documento' },
};

const BUTTON_ICONS: Record<string, typeof Reply> = {
    QUICK_REPLY: Reply,
    URL: ExternalLink,
    PHONE_NUMBER: Phone,
};

/** Text with each {{n}} replaced by its value (or left as a marker). */
function Filled({ text, values }: { text: string; values?: string[] }) {
    return (
        <>
            {text.split(/(\{\{\s*\d+\s*\}\})/).map((part, i) => {
                const match = part.match(/^\{\{\s*(\d+)\s*\}\}$/);

                if (!match) {
                    return <Fragment key={i}>{part}</Fragment>;
                }

                const value = values?.[Number(match[1]) - 1];

                return (
                    <mark
                        key={i}
                        className="rounded bg-emerald-500/20 px-0.5 text-inherit"
                    >
                        {value || part}
                    </mark>
                );
            })}
        </>
    );
}

/**
 * A template as the contact sees it in WhatsApp. `values` fills the
 * variables of the header and the body.
 */
export function TemplatePreview({
    preview,
    values,
}: {
    preview: TemplatePreviewData;
    values?: { header?: string[]; body?: string[] };
}) {
    const media = preview.media ? MEDIA[preview.media] : null;

    return (
        <div className="rounded-xl bg-[#e9e2d8] p-4 dark:bg-zinc-900">
            <div className="max-w-sm overflow-hidden rounded-lg rounded-tl-none bg-white text-sm text-zinc-900 shadow-sm dark:bg-zinc-800 dark:text-zinc-100">
                {media && (
                    <div className="flex h-28 items-center justify-center gap-2 bg-zinc-200 text-zinc-500 dark:bg-zinc-700 dark:text-zinc-300">
                        <media.icon className="size-5" /> {media.label}
                    </div>
                )}
                <div className="space-y-1.5 px-3 py-2">
                    {preview.header && (
                        <p className="font-semibold break-words">
                            <Filled
                                text={preview.header}
                                values={values?.header}
                            />
                        </p>
                    )}
                    <p className="break-words whitespace-pre-wrap">
                        {preview.body ? (
                            <Filled text={preview.body} values={values?.body} />
                        ) : (
                            <span className="text-zinc-400">
                                El mensaje aparece acá…
                            </span>
                        )}
                    </p>
                    {preview.footer && (
                        <p className="text-xs text-zinc-500 dark:text-zinc-400">
                            {preview.footer}
                        </p>
                    )}
                </div>
                {preview.buttons.map((button, i) => {
                    const Icon = BUTTON_ICONS[button.type] ?? Reply;

                    return (
                        <div
                            key={i}
                            className="flex items-center justify-center gap-1.5 border-t border-zinc-200 px-3 py-2 font-medium text-sky-600 dark:border-zinc-700 dark:text-sky-400"
                        >
                            <Icon className="size-3.5" />
                            {button.text || 'Botón'}
                        </div>
                    );
                })}
            </div>
        </div>
    );
}
