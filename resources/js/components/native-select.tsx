import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Option = { value: string | number; label: string };

/**
 * Native <select> styled like <Input>, so it submits with Inertia <Form>.
 */
export function NativeSelect({
    options,
    placeholder,
    className,
    ...props
}: ComponentProps<'select'> & { options: Option[]; placeholder?: string }) {
    return (
        <select
            className={cn(
                'flex h-[42px] w-full rounded-[10px] border border-input bg-background px-3 py-1 text-base outline-none focus-visible:border-electric focus-visible:ring-[3px] focus-visible:ring-electric/25 disabled:cursor-not-allowed disabled:opacity-50 aria-invalid:border-destructive md:text-[0.95rem]',
                className,
            )}
            {...props}
        >
            {placeholder && <option value="">{placeholder}</option>}
            {options.map((option) => (
                <option key={option.value} value={option.value}>
                    {option.label}
                </option>
            ))}
        </select>
    );
}
