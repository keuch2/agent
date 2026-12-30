import { Head } from '@inertiajs/react';
import Heading from '@/components/heading';
import { guide } from '@/routes/admin';

type Entry = { level: number; id: string; title: string };

type Props = {
    title: string;
    html: string;
    toc: Entry[];
};

export default function Guide({ title, html, toc }: Props) {
    return (
        <>
            <Head title={title} />
            <div className="flex flex-col gap-6 p-4">
                <Heading
                    title={title}
                    description="Referencia para sumar un cliente: qué pedirle y qué hacer en Meta, en n8n y en este portal. Los enlaces a otros sitios se abren en una pestaña nueva."
                />
                <div className="grid gap-8 lg:grid-cols-[16rem_minmax(0,1fr)]">
                    <nav
                        aria-label="Índice de la guía"
                        className="text-sm lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:self-start lg:overflow-y-auto"
                    >
                        <p className="mb-2 font-medium">Índice</p>
                        <ul className="space-y-1.5">
                            {toc.map((entry) => (
                                <li
                                    key={entry.id}
                                    className={
                                        entry.level === 3 ? 'pl-4' : undefined
                                    }
                                >
                                    <a
                                        href={`#${entry.id}`}
                                        className="text-muted-foreground hover:text-foreground hover:underline"
                                    >
                                        {entry.title}
                                    </a>
                                </li>
                            ))}
                        </ul>
                    </nav>
                    {/* The HTML comes from a Markdown file of this repository, rendered on the server with raw HTML escaped. */}
                    <article
                        className="guia max-w-3xl min-w-0"
                        dangerouslySetInnerHTML={{ __html: html }}
                    />
                </div>
            </div>
        </>
    );
}

Guide.layout = {
    breadcrumbs: [{ title: 'Guía de alta', href: guide() }],
};
