import { Head, Link, router } from '@inertiajs/react';
import { MessageSquareText, Plus, RefreshCw, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { FilterSelect } from '@/components/portal/filter-select';
import { TemplatePreview } from '@/components/portal/template-preview';
import type { TemplatePreviewData } from '@/components/portal/template-preview';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { create as createBroadcast } from '@/routes/broadcasts';
import { create, destroy, index, sync } from '@/routes/broadcasts/templates';

export type Template = {
    id: number;
    agent_id: number;
    name: string;
    language: string;
    category: string;
    category_label: string;
    status: string;
    status_label: string;
    rejected_reason: string | null;
    preview: TemplatePreviewData;
    variables: { header: number; body: number; media: string | null };
    unsupported: string | null;
    created_at: string | null;
};

export type BroadcastAgent = {
    id: number;
    name: string;
    configured: boolean;
    numbers: { id: string; label: string }[];
};

type Props = {
    templates: Template[];
    agents: BroadcastAgent[];
    filters: { agent: number | null };
    syncErrors: string[];
};

export function statusClass(status: string): string {
    if (status === 'APPROVED') {
        return 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400';
    }

    if (['REJECTED', 'DISABLED', 'PAUSED'].includes(status)) {
        return 'border-destructive/40 bg-destructive/10 text-destructive';
    }

    return 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-400';
}

export default function TemplatesIndex({
    templates,
    agents,
    filters,
    syncErrors,
}: Props) {
    const [syncing, setSyncing] = useState(false);
    const configured = agents.filter((a) => a.configured);
    const agentName = (id: number) => agents.find((a) => a.id === id)?.name;

    return (
        <>
            <Head title="Plantillas WhatsApp" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Plantillas WhatsApp"
                        description="Los mensajes que Meta te aprueba para escribirle primero a un lead. Una difusión siempre envía una plantilla aprobada."
                    />
                    {configured.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus /> Nueva plantilla
                                </Link>
                            </Button>
                            <Button
                                variant="outline"
                                disabled={syncing}
                                onClick={() =>
                                    router.post(
                                        sync.url(),
                                        {},
                                        {
                                            preserveScroll: true,
                                            onStart: () => setSyncing(true),
                                            onFinish: () => setSyncing(false),
                                        },
                                    )
                                }
                            >
                                <RefreshCw
                                    className={cn(syncing && 'animate-spin')}
                                />{' '}
                                Actualizar desde Meta
                            </Button>
                        </div>
                    )}
                </div>

                {configured.length < agents.length && (
                    <Alert>
                        <AlertTitle>
                            {configured.length === 0
                                ? 'Falta conectar la cuenta de WhatsApp Business'
                                : 'Hay agentes sin cuenta de WhatsApp Business conectada'}
                        </AlertTitle>
                        <AlertDescription>
                            Para crear plantillas y enviar difusiones,{' '}
                            {agents
                                .filter((a) => !a.configured)
                                .map((a) => a.name)
                                .join(', ')}{' '}
                            necesita su cuenta de WhatsApp Business conectada.
                            Pedíselo a Mister Co.
                        </AlertDescription>
                    </Alert>
                )}

                {syncErrors.length > 0 && (
                    <Alert variant="destructive">
                        <AlertTitle>
                            No se pudo leer las plantillas de Meta
                        </AlertTitle>
                        <AlertDescription>
                            {syncErrors.join(' ')} Se muestra lo último que se
                            había leído.
                        </AlertDescription>
                    </Alert>
                )}

                {agents.length > 1 && (
                    <div>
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
                    </div>
                )}

                {templates.length === 0 ? (
                    <EmptyState
                        icon={MessageSquareText}
                        title="Todavía no hay plantillas"
                        description={
                            configured.length > 0
                                ? 'Creá la primera: Meta la revisa (suele tardar unos minutos) y, una vez aprobada, podés usarla en una difusión.'
                                : undefined
                        }
                    />
                ) : (
                    <ul className="grid gap-4 lg:grid-cols-2">
                        {templates.map((template) => (
                            <li
                                key={template.id}
                                className="flex flex-col gap-3 rounded-xl border bg-card p-4"
                            >
                                <div className="flex flex-wrap items-start gap-2">
                                    <div className="min-w-0 flex-1">
                                        <p className="truncate font-mono text-sm font-medium">
                                            {template.name}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {template.category_label} ·{' '}
                                            {template.language}
                                            {agents.length > 1 &&
                                                ` · ${agentName(template.agent_id)}`}
                                        </p>
                                    </div>
                                    <Badge
                                        variant="outline"
                                        className={statusClass(template.status)}
                                    >
                                        {template.status_label}
                                    </Badge>
                                </div>
                                <TemplatePreview preview={template.preview} />
                                {template.rejected_reason && (
                                    <p className="text-sm text-destructive">
                                        Motivo de Meta:{' '}
                                        {template.rejected_reason}
                                    </p>
                                )}
                                {template.status === 'APPROVED' &&
                                    template.unsupported && (
                                        <p className="text-sm text-muted-foreground">
                                            {template.unsupported}
                                        </p>
                                    )}
                                <div className="mt-auto flex flex-wrap gap-2">
                                    {template.status === 'APPROVED' &&
                                        !template.unsupported && (
                                            <Button size="sm" asChild>
                                                <Link
                                                    href={createBroadcast({
                                                        query: {
                                                            agent: template.agent_id,
                                                            template:
                                                                template.id,
                                                        },
                                                    })}
                                                >
                                                    <Send /> Usar en una
                                                    difusión
                                                </Link>
                                            </Button>
                                        )}
                                    <Button
                                        size="sm"
                                        variant="ghost"
                                        className="text-destructive hover:text-destructive"
                                        onClick={() => {
                                            if (
                                                confirm(
                                                    `¿Borrar la plantilla "${template.name}"? También se borra en Meta y no se puede volver a usar ese nombre por 30 días.`,
                                                )
                                            ) {
                                                router.delete(
                                                    destroy.url(template.id),
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        <Trash2 /> Borrar
                                    </Button>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}

TemplatesIndex.layout = {
    breadcrumbs: [{ title: 'Plantillas WhatsApp', href: index() }],
};
