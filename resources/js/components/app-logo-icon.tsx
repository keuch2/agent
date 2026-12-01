import type { ImgHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/**
 * Mister Co. wordmark (black on transparent). Inverted in dark mode so it
 * reads white. Set the height with className; the width follows.
 */
export default function AppLogoIcon({
    className,
    ...props
}: ImgHTMLAttributes<HTMLImageElement>) {
    return (
        <img
            src="/images/mister-co.png"
            alt="Mister Co."
            width={228}
            height={51}
            className={cn('h-8 w-auto dark:invert', className)}
            {...props}
        />
    );
}
