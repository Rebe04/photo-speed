import { Link, usePage } from '@inertiajs/react';
import {
    CalendarPlus,
    CalendarSearch,
    ExternalLink,
    Hash,
    Medal,
    Percent,
    ShieldCheck,
    ShoppingBag,
    UserCheck,
    Wallet,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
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
import { dashboard, home as homeRoute } from '@/routes';
import { index as adminBibs } from '@/routes/admin/bibs';
import { index as sports } from '@/routes/admin/sports';
import { edit as platformSettings } from '@/routes/admin/settings';
import { index as verifications } from '@/routes/admin/verifications';
import { index as organizerEvents } from '@/routes/organizer/events';
import { index as photographerEvents } from '@/routes/photographer/events';
import { index as purchases } from '@/routes/purchases';
import styleguide from '@/routes/styleguide';
import type { NavItem, RoleName } from '@/types';

/**
 * El panel se llama como lo que el usuario hace ahí (DashboardController).
 * Para quien solo organiza, el panel son sus eventos, y para el competidor,
 * sus compras. Todos compran: «Mis compras» está para todos (1.16).
 */
function mainNavItems(roles: RoleName[]): NavItem[] {
    const isAdmin = roles.includes('admin');
    const isOrganizer = roles.includes('organizer');
    const isPhotographer = roles.includes('photographer');
    const panel: NavItem | null = isPhotographer
        ? { title: 'Mis ventas', href: dashboard(), icon: Wallet }
        : isAdmin
          ? { title: 'Administración', href: dashboard(), icon: ShieldCheck }
          : null;

    return [
        ...(panel ? [panel] : []),
        { title: 'Mis compras', href: purchases(), icon: ShoppingBag },
        ...(isPhotographer
            ? [
                  {
                      title: 'Eventos',
                      href: photographerEvents(),
                      icon: CalendarSearch,
                  },
              ]
            : []),
        ...(isOrganizer
            ? [
                  {
                      title: 'Mis eventos',
                      href: organizerEvents(),
                      icon: CalendarPlus,
                  },
              ]
            : []),
        ...(isAdmin
            ? [
                  {
                      title: 'Verificaciones',
                      href: verifications(),
                      icon: UserCheck,
                  },
                  { title: 'Dorsales', href: adminBibs(), icon: Hash },
                  { title: 'Deportes', href: sports(), icon: Medal },
                  {
                      title: 'Comisiones',
                      href: platformSettings(),
                      icon: Percent,
                  },
              ]
            : []),
    ];
}

// Pantallas de muestra del fotógrafo (/styleguide, solo en local).
const demoNavItems: NavItem[] = [
    {
        title: 'Mis ventas',
        href: styleguide.photographer.dashboard(),
        icon: Wallet,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Ir al sitio',
        href: homeRoute(),
        icon: ExternalLink,
    },
];

export function AppSidebar() {
    const page = usePage();
    const isDemo = page.url.startsWith('/styleguide');
    const items = isDemo ? demoNavItems : mainNavItems(page.props.auth.roles);
    const home = isDemo ? styleguide.photographer.dashboard() : dashboard();

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={home} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={items} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
