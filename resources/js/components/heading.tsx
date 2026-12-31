/**
 * Title of a page or of one of its sections, in the display type of the
 * Mister Co. design system.
 */
export default function Heading({
    title,
    description,
    variant = 'default',
}: {
    title: string;
    description?: string;
    variant?: 'default' | 'small';
}) {
    return (
        <header className={variant === 'small' ? '' : 'mb-8 space-y-1'}>
            {variant === 'small' ? (
                <h2 className="mb-0.5 text-base font-bold">{title}</h2>
            ) : (
                <h1 className="text-[1.75rem] leading-tight font-extrabold">
                    {title}
                </h1>
            )}
            {description && (
                <p className="text-sm text-muted-foreground">{description}</p>
            )}
        </header>
    );
}
