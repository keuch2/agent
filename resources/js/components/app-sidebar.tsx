import { Link, usePage } from '@inertiajs/react';
import {
    AlarmClock,
    BookOpen,
    Bot,
    Building2,
    ClipboardList,
    Contact,
    LayoutGrid,
    ListChecks,
    Mail,
    Megaphone,
    MessageSquareText,
    Package,
    Repeat,
    ShoppingCart,
    Tags,
    Send,
    ShieldCheck,
    Users,
    UsersRound,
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
import {
    create as broadcastsCreate,
    index as broadcastsIndex,
} from '@/routes/broadcasts';
import { index as templatesIndex } from '@/routes/broadcasts/templates';
import { guide as adminGuide } from '@/routes/admin';
import { index as agentsIndex } from '@/routes/admin/agents';
import { edit as mailSettings } from '@/routes/admin/settings/mail';
import { index as superadminsIndex } from '@/routes/admin/superadmins';
import { index as tenantsIndex } from '@/routes/admin/tenants';
import { index as catalogIndex } from '@/routes/catalog';
import { index as followUpsIndex } from '@/routes/follow-ups';
import { index as leadFieldsIndex } from '@/routes/lead-fields';
import { index as leadsIndex } from '@/routes/leads';
import { index as ordersIndex } from '@/routes/orders';
import { index as repurchasesIndex } from '@/routes/repurchases';
import { index as sellersIndex } from '@/routes/sellers';
import { index as topicsIndex } from '@/routes/topics';
import { index as usersIndex } from '@/routes/users';
import type { Auth, NavItem } from '@/types';

function navigation(auth: Auth): {
    label: string;
    home: NavItem['href'];
    items: NavItem[];
    broadcasts?: NavItem[];
} {
    if (auth.user.is_superadmin && !auth.tenant) {
        return {
            label: 'Mister Co.',
            home: tenantsIndex(),
            items: [
                { title: 'Empresas', href: tenantsIndex(), icon: Building2 },
                { title: 'Agentes', href: agentsIndex(), icon: Bot },
                {
                    title: 'Administradores',
                    href: superadminsIndex(),
                    icon: ShieldCheck,
                },
                { title: 'Correo', href: mailSettings(), icon: Mail },
                { title: 'Guía de alta', href: adminGuide(), icon: BookOpen },
            ],
        };
    }

    const items: NavItem[] = [
        { title: 'Inicio', href: dashboard(), icon: LayoutGrid },
    ];

    if (auth.can.viewConversations) {
        items.push({
            title: 'Leads',
            href: leadsIndex(),
            icon: UsersRound,
        });
    }

    if (auth.can.viewActions) {
        items.push({
            title: 'Acciones',
            href: actionsIndex(),
            icon: ListChecks,
        });
    }

    if (auth.can.viewOrders) {
        items.push({
            title: 'Pedidos',
            href: ordersIndex(),
            icon: ShoppingCart,
        });
    }

    if (auth.can.manageCatalog) {
        items.push({ title: 'Catálogo', href: catalogIndex(), icon: Package });
    }

    if (auth.can.manageLeadFields) {
        items.push({
            title: 'Datos a pedir',
            href: leadFieldsIndex(),
            icon: ClipboardList,
        });
    }

    if (auth.can.manageSellers) {
        items.push({
            title: 'Vendedores',
            href: sellersIndex(),
            icon: Contact,
        });
    }

    if (auth.can.manageFollowUps) {
        items.push({
            title: 'Seguimiento',
            href: followUpsIndex(),
            icon: AlarmClock,
        });
    }

    if (auth.can.manageRepurchases) {
        items.push({
            title: 'Recompra',
            href: repurchasesIndex(),
            icon: Repeat,
        });
    }

    if (auth.can.manageTopics) {
        items.push({ title: 'Temas', href: topicsIndex(), icon: Tags });
    }

    if (auth.can.manageUsers) {
        items.push({ title: 'Usuarios', href: usersIndex(), icon: Users });
    }

    const broadcasts: NavItem[] | undefined = auth.can.manageBroadcasts
        ? [
              {
                  title: 'Plantillas WhatsApp',
                  href: templatesIndex(),
                  icon: MessageSquareText,
              },
              {
                  title: 'Realizar difusión',
                  href: broadcastsCreate(),
                  icon: Send,
              },
              {
                  title: 'Difusiones anteriores',
                  href: broadcastsIndex(),
                  icon: Megaphone,
              },
          ]
        : undefined;

    return {
        label: auth.tenant?.name ?? 'Empresa',
        home: dashboard(),
        items,
        broadcasts,
    };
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
                {nav.broadcasts && (
                    <NavMain
                        items={nav.broadcasts}
                        label="Difusiones WhatsApp"
                    />
                )}
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
