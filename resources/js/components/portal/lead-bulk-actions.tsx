import { router } from '@inertiajs/react';
import { Tag, Tags, Trash2 } from 'lucide-react';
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
import { formatNumber } from '@/lib/format';
import { bulk } from '@/routes/leads';

type Action = 'add_tag' | 'remove_tag' | 'delete';

const TITLES: Record<Action, string> = {
    add_tag: 'Etiquetar',
    remove_tag: 'Quitar una etiqueta',
    delete: 'Borrar leads',
};

/**
 * Tag, untag or delete a group of leads: the given IDs, or (ids = null)
 * every lead that matches `filters`, the same ones the leads list uses.
 */
export function LeadBulkActions({
    ids,
    filters,
    count,
    tags,
    onDone,
}: {
    ids: number[] | null;
    filters: Record<string, string | number | null | undefined>;
    count: number;
    tags: string[];
    onDone?: () => void;
}) {
    const [action, setAction] = useState<Action | null>(null);
    const [tag, setTag] = useState('');
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const listId = useId();

    const close = () => {
        setAction(null);
        setTag('');
        setError(null);
    };

    const run = () =>
        router.post(
            bulk.url(),
            {
                action,
                tag: action === 'delete' ? null : tag,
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
                                  : 'La etiqueta se quita de estos leads; no se borra.'}
                        </DialogDescription>
                    </DialogHeader>

                    {action !== 'delete' && (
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
                                (action !== 'delete' && tag.trim() === '')
                            }
                            onClick={run}
                        >
                            {action === 'delete'
                                ? `Borrar ${leads}`
                                : action === 'add_tag'
                                  ? `Etiquetar ${leads}`
                                  : 'Quitar etiqueta'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}
