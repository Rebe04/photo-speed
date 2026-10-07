import { Link, usePage } from '@inertiajs/react';
import {
    CalendarPlus,
    ExternalLink,
    Images,
    ShieldCheck,
    UserCheck,
    Upload,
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
import { index as verifications } from '@/routes/admin/verifications';
import styleguide from '@/routes/styleguide';
import type { NavItem, RoleName } from '@/types';

/** El panel se llama como lo que el usuario hace ahí (DashboardController). */
function mainNavItems(roles: RoleName[]): NavItem[] {
    const [title, icon] = roles.includes('photographer')
        ? ['Mis ventas', Wallet]
        : roles.includes('admin')
          ? ['Administración', ShieldCheck]
          : roles.includes('organizer')
            ? ['Mis eventos', CalendarPlus]
            : ['Mis fotos', Images];

    return [
        { title, href: dashboard(), icon },
        ...(roles.includes('admin')
            ? [
                  {
                      title: 'Verificaciones',
                      href: verifications(),
                      icon: UserCheck,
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
    {
        title: 'Subir fotos',
        href: styleguide.photographer.uploads(),
        icon: Upload,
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
