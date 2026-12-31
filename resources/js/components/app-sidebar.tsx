import { Link, router, usePage } from '@inertiajs/react';
import {
    AlarmClock,
    BookOpen,
    Bot,
    Building2,
    ClipboardList,
    Contact,
    LayoutGrid,
    ListChecks,
    LogOut,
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
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useInitials } from '@/hooks/use-initials';
import { cn, toUrl } from '@/lib/utils';
import { dashboard, logout } from '@/routes';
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
import { edit as editProfile } from '@/routes/profile';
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
            label: 'Admin',
            home: tenantsIndex(),
            items: [
                { title: 'Empresas', href: tenantsIndex(), icon: Building2 },
                { title: 'Agentes', href: agentsIndex(), icon: Bot },
                {
                    title: 'Administradores',
                    short: 'Admins',
                    href: superadminsIndex(),
                    icon: ShieldCheck,
                },
                { title: 'Correo', href: mailSettings(), icon: Mail },
                {
                    title: 'Guía de alta',
                    short: 'Guía',
                    href: adminGuide(),
                    icon: BookOpen,
                },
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
            short: 'Datos',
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
                  short: 'Plantillas',
                  href: templatesIndex(),
                  icon: MessageSquareText,
              },
              {
                  title: 'Realizar difusión',
                  short: 'Difundir',
                  href: broadcastsCreate(),
                  icon: Send,
              },
              {
                  title: 'Difusiones anteriores',
                  short: 'Difusiones',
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

/**
 * Top band of the Mister Co. frame: brand, the section the user is in, their
 * profile and the way out. Same piece as `.topbar` in Mister Reports.
 */
export function AppTopbar() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const getInitials = useInitials();
    const nav = navigation(auth);

    return (
        <header className="sticky top-0 z-50 flex min-h-[60px] items-center justify-between gap-4 bg-navy py-2.5 pr-4 pl-4 text-white md:pr-6">
            <Link
                href={nav.home}
                prefetch
                className="flex min-w-0 items-center gap-3"
            >
                <img
                    src="/images/mister-co-blanco.png"
                    alt="Mister Co."
                    width={228}
                    height={51}
                    className="h-[26px] w-auto shrink-0"
                />
                <span className="rotulo truncate border-l border-white/25 pl-3 text-on-navy-muted">
                    {nav.label}
                </span>
            </Link>
            <div className="flex shrink-0 items-center gap-2">
                <Link
                    href={editProfile()}
                    prefetch
                    aria-current={
                        isCurrentOrParentUrl('/settings') ? 'page' : undefined
                    }
                    className="flex items-center gap-2 rounded-full py-1 pr-2.5 pl-1 text-[0.92rem] font-semibold transition-colors hover:bg-white/10 aria-[current=page]:bg-white/15"
                    data-test="profile-link"
                >
                    <span className="grid size-[34px] place-items-center rounded-full bg-sun text-[0.8rem] font-bold tracking-wide text-navy">
                        {getInitials(auth.user.name)}
                    </span>
                    <span className="max-md:sr-only">{auth.user.name}</span>
                </Link>
                <Link
                    href={logout()}
                    as="button"
                    onClick={() => router.flushAll()}
                    className="inline-flex h-9 cursor-pointer items-center gap-2 rounded-full border border-white/20 bg-white/10 px-3.5 text-[0.88rem] font-bold transition-colors hover:bg-white/15"
                    data-test="logout-button"
                >
                    <LogOut className="size-4" />
                    <span className="max-md:sr-only">Salir</span>
                </Link>
            </div>
        </header>
    );
}

/**
 * Navy rail with the sections, icon over name (`.rail` in Mister Reports).
 * On a phone it turns into a strip under the top band.
 */
export function AppRail() {
    const { auth } = usePage<{ auth: Auth }>().props;
    const { currentUrl } = useCurrentUrl();
    const nav = navigation(auth);
    const all = [...nav.items, ...(nav.broadcasts ?? [])];
    // The section of a page is the longest entry its address starts with
    // (/broadcasts/create is "Difundir", not "Difusiones").
    const current = all
        .map((item) => toUrl(item.href))
        .filter((url) => currentUrl === url || currentUrl.startsWith(`${url}/`))
        .sort((a, b) => b.length - a.length)[0];

    const link = (item: NavItem) => (
        <Link
            key={item.title}
            href={item.href}
            prefetch
            title={item.title}
            aria-current={toUrl(item.href) === current ? 'page' : undefined}
            className={cn(
                'flex shrink-0 items-center gap-2 rounded-xl px-3 py-2 text-[0.85rem] leading-tight font-semibold whitespace-nowrap text-on-navy-muted transition-colors hover:bg-white/10 hover:text-white',
                'md:flex-col md:gap-1 md:px-1 md:py-2.5 md:text-center md:text-[0.72rem]',
                'aria-[current=page]:bg-electric aria-[current=page]:text-white',
            )}
        >
            {item.icon && <item.icon className="size-[22px] shrink-0" />}
            <span>{item.short ?? item.title}</span>
        </Link>
    );

    return (
        <nav
            aria-label="Secciones"
            className="z-40 bg-navy max-md:sticky max-md:top-[60px] md:w-[5.25rem] md:shrink-0"
        >
            <div className="flex gap-1 overflow-x-auto px-3 pt-1 pb-2 md:sticky md:top-[60px] md:max-h-[calc(100svh-60px)] md:flex-col md:overflow-x-hidden md:overflow-y-auto md:px-2 md:py-3">
                {nav.items.map(link)}
                {nav.broadcasts && (
                    <>
                        <span
                            aria-hidden
                            className="shrink-0 bg-white/15 max-md:mx-1 max-md:w-px md:mx-2 md:my-1.5 md:h-px"
                        />
                        {nav.broadcasts.map(link)}
                    </>
                )}
            </div>
        </nav>
    );
}
