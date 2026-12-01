import AppLogoIcon from '@/components/app-logo-icon';

/**
 * Brand in the sidebar and header: the wordmark already carries the name.
 * In the collapsed (icon) sidebar there is no room for it.
 */
export default function AppLogo() {
    return (
        <AppLogoIcon className="h-7 max-w-full group-data-[collapsible=icon]:hidden" />
    );
}
