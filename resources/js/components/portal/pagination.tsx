import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginated } from '@/types';

export function Pagination<T>({ page }: { page: Paginated<T> }) {
    if (!page.prev_page_url && !page.next_page_url) {
        return null;
    }

    return (
        <div className="flex items-center justify-between text-sm text-muted-foreground">
            <span className="tabular-nums">
                {page.from}–{page.to} de {page.total.toLocaleString('es-PY')}
            </span>
            <div className="flex gap-2">
                {(['prev', 'next'] as const).map((which) => {
                    const url =
                        which === 'prev'
                            ? page.prev_page_url
                            : page.next_page_url;
                    const label = which === 'prev' ? 'Anterior' : 'Siguiente';

                    return (
                        <Button
                            key={which}
                            variant="outline"
                            size="sm"
                            disabled={!url}
                            asChild={!!url}
                        >
                            {url ? (
                                <Link href={url} preserveScroll>
                                    {label}
                                </Link>
                            ) : (
                                <span>{label}</span>
                            )}
                        </Button>
                    );
                })}
            </div>
        </div>
    );
}
