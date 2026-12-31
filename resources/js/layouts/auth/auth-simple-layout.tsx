import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/**
 * Sign-in screens: the card of the Mister Co. design system, with the navy
 * brand band on top (`.auth-card` in Mister Reports).
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh place-items-center bg-page p-4">
            <div className="w-full max-w-[420px]">
                <div className="overflow-hidden rounded-2xl bg-card shadow-md">
                    <div className="bg-navy px-8 pt-7 pb-6 text-center">
                        <Link href={home()} className="inline-block">
                            <img
                                src="/images/mister-co-blanco.png"
                                alt="Mister Co."
                                width={228}
                                height={51}
                                className="mx-auto h-[34px] w-auto"
                            />
                        </Link>
                        <p className="mt-3 text-sm text-on-navy-muted">
                            Plataforma de Agentes
                        </p>
                    </div>
                    <div className="px-8 pt-7 pb-10">
                        {title && (
                            <div className="mb-6 space-y-1 text-center">
                                <h1 className="text-lg font-bold">{title}</h1>
                                {description && (
                                    <p className="text-sm text-muted-foreground">
                                        {description}
                                    </p>
                                )}
                            </div>
                        )}
                        {children}
                        <p className="mt-6 text-center text-sm text-muted-foreground">
                            © {new Date().getFullYear()} Mister Co. ·
                            mister.com.py
                        </p>
                    </div>
                </div>
            </div>
        </div>
    );
}
