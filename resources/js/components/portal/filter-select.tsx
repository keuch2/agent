import { router } from '@inertiajs/react';
import { NativeSelect } from '@/components/native-select';

type Option = { value: string | number; label: string };

/**
 * Select that reloads the page with ?name=value (and back to page 1).
 */
export function FilterSelect({
    name,
    value,
    options,
    placeholder,
    label,
}: {
    name: string;
    value: string | number | null | undefined;
    options: Option[];
    placeholder: string;
    label: string;
}) {
    const change = (next: string) => {
        const query = Object.fromEntries(
            new URLSearchParams(window.location.search),
        );
        delete query.page;

        if (next === '') {
            delete query[name];
        } else {
            query[name] = next;
        }

        router.get(window.location.pathname, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    return (
        <NativeSelect
            aria-label={label}
            value={value ?? ''}
            onChange={(event) => change(event.target.value)}
            options={options}
            placeholder={placeholder}
            className="w-auto min-w-40"
        />
    );
}
