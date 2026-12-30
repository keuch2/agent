import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, Bot, Plus, Settings2 } from 'lucide-react';
import Heading from '@/components/heading';
import { EmptyState } from '@/components/portal/empty-state';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatRelative } from '@/lib/format';
import { create, edit, index } from '@/routes/admin/agents';

type AgentRow = {
    id: number;
    name: string;
    workflow_id: string;
    tenant: string;
    status: 'active' | 'testing' | 'inactive';
    status_label: string;
    phone_numbers: string[];
    last_message: string | null;
    failed_alerts_24h: number;
    silent: boolean;
};

type Props = {
    agents: AgentRow[];
    unknownNumbers: {
        phone_number_id: string;
        conversations: number;
        last_message: string;
    }[];
    dataError: boolean;
    silenceHours: number;
};

const statusVariant = {
    active: 'default',
    testing: 'secondary',
    inactive: 'outline',
} as const;

export default function AgentsIndex({
    agents,
    unknownNumbers,
    dataError,
    silenceHours,
}: Props) {
    return (
        <>
            <Head title="Agentes" />
            <div className="flex flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Agentes"
                        description="Agentes de WhatsApp creados en n8n (agentic.codexpy.com) y la empresa que los ve en el portal"
                    />
                    <Button asChild>
                        <Link href={create()}>
                            <Plus /> Registrar agente
                        </Link>
                    </Button>
                </div>

                {dataError && (
                    <div className="flex items-center gap-3 rounded-xl border border-amber-500/50 bg-amber-50 p-4 text-sm dark:bg-amber-950/30">
                        <AlertTriangle className="size-5 shrink-0 text-amber-600" />
                        No se pudo leer la base de agentes de n8n: no se muestra
                        la actividad. Revisá la conexión AGENTES_DB_*.
                    </div>
                )}

                {agents.length === 0 ? (
                    <EmptyState
                        icon={Bot}
                        title="Todavía no hay agentes registrados"
                        description="Creá el agente en n8n y registralo acá con el ID del workflow. El Phone Number ID de Meta se puede cargar después."
                    />
                ) : (
                    <div className="overflow-x-auto rounded-xl border">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/50 text-left text-muted-foreground">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Agente
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Empresa
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Números
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Estado
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Último mensaje
                                    </th>
                                    <th className="px-4 py-3">
                                        <span className="sr-only">
                                            Acciones
                                        </span>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                {agents.map((agent) => (
                                    <tr
                                        key={agent.id}
                                        className="border-t hover:bg-muted/30"
                                    >
                                        <td className="px-4 py-3">
                                            <Link
                                                href={edit(agent.id)}
                                                className="font-medium hover:underline"
                                            >
                                                {agent.name}
                                            </Link>
                                            <p className="font-mono text-xs text-muted-foreground">
                                                {agent.workflow_id}
                                            </p>
                                        </td>
                                        <td className="px-4 py-3">
                                            {agent.tenant}
                                        </td>
                                        <td className="px-4 py-3 tabular-nums">
                                            {agent.phone_numbers.join(', ') || (
                                                <span className="text-muted-foreground">
                                                    Sin número
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <Badge
                                                variant={
                                                    statusVariant[agent.status]
                                                }
                                            >
                                                {agent.status_label}
                                            </Badge>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span
                                                className="flex items-center gap-1.5"
                                                title={formatDateTime(
                                                    agent.last_message,
                                                )}
                                            >
                                                {agent.silent && (
                                                    <AlertTriangle
                                                        className="size-4 text-amber-600"
                                                        aria-label={`Sin mensajes en ${silenceHours} h`}
                                                    />
                                                )}
                                                {formatRelative(
                                                    agent.last_message,
                                                )}
                                            </span>
                                            {agent.failed_alerts_24h > 0 && (
                                                <p className="text-xs text-amber-700 dark:text-amber-400">
                                                    {agent.failed_alerts_24h}{' '}
                                                    avisos fallidos en 24 h
                                                </p>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                            >
                                                <Link href={edit(agent.id)}>
                                                    <Settings2 /> Configurar
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {unknownNumbers.length > 0 && (
                    <section className="rounded-xl border p-4">
                        <Heading
                            variant="small"
                            title="Números con conversaciones sin agente registrado"
                            description="Sus conversaciones no las ve ninguna empresa. Registralos en el agente que corresponda."
                        />
                        <ul className="mt-3 divide-y text-sm">
                            {unknownNumbers.map((n) => (
                                <li
                                    key={n.phone_number_id}
                                    className="flex flex-wrap justify-between gap-2 py-2"
                                >
                                    <span className="font-mono">
                                        {n.phone_number_id}
                                    </span>
                                    <span className="text-muted-foreground">
                                        {n.conversations} conversaciones ·
                                        último {formatRelative(n.last_message)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}
            </div>
        </>
    );
}

AgentsIndex.layout = {
    breadcrumbs: [{ title: 'Agentes', href: index() }],
};
