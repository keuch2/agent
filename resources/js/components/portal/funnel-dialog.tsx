import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import LeadStageController from '@/actions/App/Http/Controllers/Portal/LeadStageController';
import InputError from '@/components/input-error';
import { NativeSelect } from '@/components/native-select';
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
import type { Option } from '@/types';

export type Stage = {
    id: number;
    name: string;
    kind: StageKind;
    trigger?: string | null;
};

export type StageKind = 'open' | 'won' | 'lost';

type Row = {
    key: string;
    id: number | null;
    name: string;
    kind: StageKind;
    trigger: string;
};

const MAX_STAGES = 12;

/**
 * Tenant admins edit the funnel of one agent: names, order and whether each
 * stage is in progress, won or lost. The first stage receives new leads.
 */
export function FunnelDialog({
    agent,
    stages,
    kinds,
    triggers = [],
    open,
    onClose,
}: {
    agent: { id: number; name: string };
    stages: Stage[];
    kinds: Option[];
    /** CRM module: what the agent does that moves a lead to a stage. */
    triggers?: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const initial = () =>
        stages.map((s) => ({
            key: String(s.id),
            id: s.id,
            name: s.name,
            kind: s.kind,
            trigger: s.trigger ?? '',
        }));
    const [rows, setRows] = useState<Row[]>(initial);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [processing, setProcessing] = useState(false);

    const update = (key: string, change: Partial<Row>) =>
        setRows((current) =>
            current.map((row) =>
                row.key === key ? { ...row, ...change } : row,
            ),
        );

    const move = (index: number, by: number) =>
        setRows((current) => {
            const next = [...current];
            const [row] = next.splice(index, 1);
            next.splice(index + by, 0, row);

            return next;
        });

    const add = () =>
        setRows((current) => [
            ...current,
            {
                key: `new-${Date.now()}`,
                id: null,
                name: '',
                kind: 'open',
                trigger: '',
            },
        ]);

    const save = () =>
        router.put(
            LeadStageController.update.url(agent.id),
            {
                stages: rows.map(({ id, name, kind, trigger }) => ({
                    id,
                    name,
                    kind,
                    ...(triggers.length > 0
                        ? { trigger: kind === 'open' ? trigger || null : null }
                        : {}),
                })),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: setErrors,
                onSuccess: onClose,
            },
        );

    const removed = stages.filter(
        (s) => !rows.some((row) => row.id === s.id),
    ).length;

    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                if (!value) {
                    onClose();
                    setRows(initial());
                    setErrors({});
                }
            }}
        >
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Embudo de {agent.name}</DialogTitle>
                    <DialogDescription>
                        Los leads nuevos entran en la primera etapa. Si borrás
                        una etapa, sus leads vuelven a la primera.
                    </DialogDescription>
                </DialogHeader>

                <ol className="space-y-2">
                    {rows.map((row, index) => (
                        <li key={row.key} className="flex items-start gap-2">
                            <span className="mt-2 w-5 shrink-0 text-right text-sm text-muted-foreground tabular-nums">
                                {index + 1}
                            </span>
                            <div className="grid flex-1 gap-1">
                                <Input
                                    value={row.name}
                                    maxLength={40}
                                    onChange={(e) =>
                                        update(row.key, {
                                            name: e.target.value,
                                        })
                                    }
                                    placeholder="Nombre de la etapa"
                                    aria-label={`Nombre de la etapa ${index + 1}`}
                                    aria-invalid={Boolean(
                                        errors[`stages.${index}.name`],
                                    )}
                                />
                                <InputError
                                    message={errors[`stages.${index}.name`]}
                                />
                                {triggers.length > 0 &&
                                    row.kind === 'open' &&
                                    index > 0 && (
                                        <NativeSelect
                                            value={row.trigger}
                                            onChange={(e) =>
                                                update(row.key, {
                                                    trigger: e.target.value,
                                                })
                                            }
                                            options={triggers}
                                            placeholder="El lead llega acá a mano"
                                            aria-label={`Qué mueve un lead a la etapa ${index + 1}`}
                                            className="text-muted-foreground"
                                        />
                                    )}
                                <InputError
                                    message={errors[`stages.${index}.trigger`]}
                                />
                            </div>
                            <NativeSelect
                                value={row.kind}
                                onChange={(e) =>
                                    update(row.key, {
                                        kind: e.target.value as StageKind,
                                    })
                                }
                                options={kinds}
                                aria-label={`Tipo de la etapa ${index + 1}`}
                                className="w-32 shrink-0"
                            />
                            <div className="flex shrink-0">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={index === 0}
                                    onClick={() => move(index, -1)}
                                    aria-label="Subir"
                                >
                                    <ArrowUp />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={index === rows.length - 1}
                                    onClick={() => move(index, 1)}
                                    aria-label="Bajar"
                                >
                                    <ArrowDown />
                                </Button>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    disabled={rows.length === 1}
                                    onClick={() =>
                                        setRows((current) =>
                                            current.filter(
                                                (r) => r.key !== row.key,
                                            ),
                                        )
                                    }
                                    aria-label="Borrar etapa"
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </li>
                    ))}
                </ol>

                <InputError message={errors.stages} />

                <div className="flex flex-wrap items-center justify-between gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={add}
                        disabled={rows.length >= MAX_STAGES}
                    >
                        <Plus /> Agregar etapa
                    </Button>
                    {removed > 0 && (
                        <p className="text-sm text-amber-700 dark:text-amber-400">
                            {removed === 1
                                ? 'Vas a borrar 1 etapa.'
                                : `Vas a borrar ${removed} etapas.`}
                        </p>
                    )}
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" onClick={onClose}>
                        Cancelar
                    </Button>
                    <Button onClick={save} disabled={processing}>
                        Guardar embudo
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Badge colors of a stage by kind. */
export function stageClass(kind: StageKind): string {
    return kind === 'won'
        ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400'
        : kind === 'lost'
          ? 'border-muted-foreground/30 bg-muted text-muted-foreground'
          : 'border-chart-1/40 bg-chart-1/10 text-foreground';
}
