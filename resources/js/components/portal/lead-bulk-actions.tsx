import { router } from '@inertiajs/react';
import { ArrowRightLeft, Tag, Tags, Trash2 } from 'lucide-react';
import { useId, useState } from 'react';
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
import { NativeSelect } from '@/components/native-select';
import { formatNumber } from '@/lib/format';
import { bulk } from '@/routes/leads';

type Action = 'add_tag' | 'remove_tag' | 'move_stage' | 'delete';

const TITLES: Record<Action, string> = {
    add_tag: 'Etiquetar',
    remove_tag: 'Quitar una etiqueta',
    move_stage: 'Cambiar de etapa',
    delete: 'Borrar leads',
};

/**
 * Tag, untag, move to a funnel stage or delete a group of leads: the given
 * IDs, or (ids = null) every lead that matches `filters`, the same ones the
 * leads list uses. `stages` is the funnel of the agent being listed; without
 * it (leads of several agents) there is no stage to move them to.
 */
export function LeadBulkActions({
    ids,
    filters,
    count,
    tags,
    stages = [],
    onDone,
}: {
    ids: number[] | null;
    filters: Record<string, string | number | null | undefined>;
    count: number;
    tags: string[];
    stages?: { id: number; name: string }[];
    onDone?: () => void;
}) {
    const [action, setAction] = useState<Action | null>(null);
    const [tag, setTag] = useState('');
    const [stage, setStage] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const listId = useId();

    const close = () => {
        setAction(null);
        setTag('');
        setStage('');
        setError(null);
    };

    const run = () =>
        router.post(
            bulk.url(),
            {
                action,
                tag:
                    action === 'add_tag' || action === 'remove_tag'
                        ? tag
                        : null,
                stage: action === 'move_stage' ? Number(stage) : null,
                all: ids === null,
                ids: ids ?? [],
                filters: Object.fromEntries(
                    Object.entries(filters).filter(
                        ([, v]) => v !== null && v !== undefined && v !== '',
                    ),
                ),
            },
            {
                preserveScroll: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) =>
                    setError(Object.values(errors)[0] ?? 'No se pudo aplicar.'),
                onSuccess: () => {
                    close();
                    onDone?.();
                },
            },
        );

    const disabled = count === 0;
    const leads = `${formatNumber(count)} ${count === 1 ? 'lead' : 'leads'}`;

    return (
        <>
            <div className="flex flex-wrap gap-2">
                <Button
                    size="sm"
                    variant="outline"
                    disabled={disabled}
                    onClick={() => setAction('add_tag')}
                >
                    <Tag /> Etiquetar
                </Button>
                <Button
                    size="sm"
                    variant="outline"
                    disabled={disabled || tags.length === 0}
                    onClick={() => setAction('remove_tag')}
                >
                    <Tags /> Quitar etiqueta
                </Button>
                {stages.length > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={disabled}
                        onClick={() => setAction('move_stage')}
                    >
                        <ArrowRightLeft /> Cambiar etapa
                    </Button>
                )}
                <Button
                    size="sm"
                    variant="outline"
                    disabled={disabled}
                    onClick={() => setAction('delete')}
                    className="text-destructive hover:text-destructive"
                >
                    <Trash2 /> Borrar
                </Button>
            </div>

            <Dialog
                open={action !== null}
                onOpenChange={(open) => !open && close()}
            >
                <DialogContent className="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>
                            {action ? TITLES[action] : ''} · {leads}
                        </DialogTitle>
                        <DialogDescription>
                            {action === 'delete'
                                ? 'Los leads dejan de aparecer en la lista y en las difusiones. Sus conversaciones no se borran: si alguno vuelve a escribirle al agente, reaparece.'
                                : action === 'add_tag'
                                  ? 'Elegí una etiqueta existente o escribí una nueva. Después podés filtrar por ella o usarla en una difusión.'
                                  : action === 'move_stage'
                                    ? 'Todos pasan a la etapa que elijas. El cambio queda en el historial de cada lead.'
                                    : 'La etiqueta se quita de estos leads; no se borra.'}
                        </DialogDescription>
                    </DialogHeader>

                    {action === 'move_stage' && (
                        <NativeSelect
                            aria-label="Etapa"
                            value={stage}
                            placeholder="Elegí la etapa"
                            options={stages.map((s) => ({
                                value: s.id,
                                label: s.name,
                            }))}
                            onChange={(event) => setStage(event.target.value)}
                        />
                    )}
                    {(action === 'add_tag' || action === 'remove_tag') && (
                        <>
                            <Input
                                value={tag}
                                list={listId}
                                maxLength={40}
                                placeholder="Etiqueta"
                                aria-label="Etiqueta"
                                autoComplete="off"
                                autoFocus
                                onChange={(event) => setTag(event.target.value)}
                                onKeyDown={(event) => {
                                    if (
                                        event.key === 'Enter' &&
                                        tag.trim() !== ''
                                    ) {
                                        run();
                                    }
                                }}
                            />
                            <datalist id={listId}>
                                {tags.map((t) => (
                                    <option key={t} value={t} />
                                ))}
                            </datalist>
                        </>
                    )}
                    {error && (
                        <p className="text-sm text-destructive">{error}</p>
                    )}

                    <DialogFooter>
                        <Button variant="outline" onClick={close}>
                            Cancelar
                        </Button>
                        <Button
                            variant={
                                action === 'delete' ? 'destructive' : 'default'
                            }
                            disabled={
                                processing ||
                                (action === 'move_stage'
                                    ? stage === ''
                                    : action !== 'delete' && tag.trim() === '')
                            }
                            onClick={run}
                        >
                            {action === 'delete'
                                ? `Borrar ${leads}`
                                : action === 'add_tag'
                                  ? `Etiquetar ${leads}`
                                  : action === 'move_stage'
                                    ? `Mover ${leads}`
                                    : 'Quitar etiqueta'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
