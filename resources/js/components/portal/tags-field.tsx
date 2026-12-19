import { X } from 'lucide-react';
import { useId, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Input } from '@/components/ui/input';

/**
 * Tags as removable chips plus an input that suggests the existing ones.
 * Enter or a comma adds what was typed (new tags are created on save).
 */
export function TagsField({
    value,
    onChange,
    suggestions,
    disabled = false,
    id,
}: {
    value: string[];
    onChange: (tags: string[]) => void;
    suggestions: string[];
    disabled?: boolean;
    id?: string;
}) {
    const [draft, setDraft] = useState('');
    const listId = useId();

    const add = (raw: string) => {
        const name = raw.replace(/\s+/g, ' ').trim().slice(0, 40);
        setDraft('');

        if (
            name !== '' &&
            !value.some((t) => t.toLowerCase() === name.toLowerCase())
        ) {
            onChange([...value, name]);
        }
    };

    return (
        <div className="space-y-2">
            {value.length > 0 && (
                <div className="flex flex-wrap gap-1.5">
                    {value.map((tag) => (
                        <Badge key={tag} variant="secondary" className="gap-1">
                            {tag}
                            {!disabled && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        onChange(value.filter((t) => t !== tag))
                                    }
                                    aria-label={`Quitar la etiqueta ${tag}`}
                                    className="rounded-full hover:text-destructive"
                                >
                                    <X className="size-3" />
                                </button>
                            )}
                        </Badge>
                    ))}
                </div>
            )}
            {!disabled && (
                <>
                    <Input
                        id={id}
                        value={draft}
                        list={listId}
                        maxLength={40}
                        placeholder="Escribí una etiqueta y Enter"
                        autoComplete="off"
                        onChange={(event) => {
                            const next = event.target.value;

                            if (next.endsWith(',')) {
                                add(next.slice(0, -1));
                            } else {
                                setDraft(next);
                            }
                        }}
                        onKeyDown={(event) => {
                            if (event.key === 'Enter') {
                                event.preventDefault();
                                add(draft);
                            }
                        }}
                        onBlur={() => add(draft)}
                    />
                    <datalist id={listId}>
                        {suggestions
                            .filter((s) => !value.includes(s))
                            .map((s) => (
                                <option key={s} value={s} />
                            ))}
                    </datalist>
                </>
            )}
        </div>
    );
}
