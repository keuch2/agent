import { Link, usePage } from '@inertiajs/react';
import {
    Bot,
    Building2,
    LayoutGrid,
    ListChecks,
    Mail,
    MessagesSquare,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { index as actionsIndex } from '@/routes/actions';
import { index as agentsIndex } from '@/routes/admin/agents';
import { edit as mailSettings } from '@/routes/admin/settings/mail';
import { index as tenantsIndex } from '@/routes/admin/tenants';
import { index as conversationsIndex } from '@/routes/conversations';
import { index as usersIndex } from '@/routes/users';
import type { Auth, NavItem } from '@/types';

function navigation(auth: Auth): {
    label: string;
    home: NavItem['href'];
    items: NavItem[];
} {
    if (auth.user.is_superadmin && !auth.tenant) {
        return {
            label: 'Mister Co.',
            home: tenantsIndex(),
            items: [
                { title: 'Empresas', href: tenantsIndex(), icon: Building2 },
                { title: 'Agentes', href: agentsIndex(), icon: Bot },
                { title: 'Correo', href: mailSettings(), icon: Mail },
            ],
        };
    }

    const items: NavItem[] = [
        { title: 'Inicio', href: dashboard(), icon: LayoutGrid },
    ];

    if (auth.can.viewConversations) {
        items.push({
            title: 'Conversaciones',
            href: conversationsIndex(),
            icon: MessagesSquare,
        });
    }

    if (auth.can.viewActions) {
        items.push({
            title: 'Acciones',
            href: actionsIndex(),
            icon: ListChecks,
        });
    }

    if (auth.can.manageUsers) {
        items.push({ title: 'Usuarios', href: usersIndex(), icon: Users });
    }

    return { label: auth.tenant?.name ?? 'Empresa', home: dashboard(), items };
}

export function AppSidebar() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const nav = navigation(auth);

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={nav.home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={nav.items} label={nav.label} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
