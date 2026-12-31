import { AppRail, AppTopbar } from '@/components/app-sidebar';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SupportBanner } from '@/components/support-banner';
import type { AppLayoutProps } from '@/types';

/**
 * Frame of every page, the one of the Mister Co. design system: navy band on
 * top, navy rail on the left, content on white.
 */
export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col bg-background">
            <AppTopbar />
            <SupportBanner />
            <div className="flex min-h-0 flex-1 flex-col md:flex-row">
                <AppRail />
                <main className="min-w-0 flex-1 overflow-x-clip">
                    <div className="mx-auto w-full max-w-[1440px] md:px-4 md:pt-2 md:pb-10">
                        {/* The page says its own name: a trail is only worth it with more than one step. */}
                        {breadcrumbs.length > 1 && (
                            <div className="px-4 pt-4">
                                <Breadcrumbs breadcrumbs={breadcrumbs} />
                            </div>
                        )}
                        {children}
                    </div>
                </main>
            </div>
        </div>
    );
}
