import { Link, usePage } from '@inertiajs/react';
import {
    Camera,
    CalendarDays,
    CalendarPlus,
    CalendarSearch,
    ExternalLink,
    EyeOff,
    Images,
    Hash,
    GalleryHorizontalEnd,
    HeartHandshake,
    Landmark,
    LayoutTemplate,
    QrCode,
    Medal,
    Percent,
    ReceiptText,
    ShoppingBag,
    TicketPercent,
    UserCheck,
    Users,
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
import { index as adminCoupons } from '@/routes/admin/coupons';
import { index as adminEvents } from '@/routes/admin/events';
import { index as finances } from '@/routes/admin/finances';
import { edit as homeContent } from '@/routes/admin/home-content';
import { index as adminLinks } from '@/routes/admin/links';
import { index as hiddenPhotos } from '@/routes/admin/photos/hidden';
import { index as adminSales } from '@/routes/admin/sales';
import { index as adminSponsored } from '@/routes/admin/sponsored';
import { index as sports } from '@/routes/admin/sports';
import { edit as platformSettings } from '@/routes/admin/settings';
import { index as adminUsers } from '@/routes/admin/users';
import { index as verifications } from '@/routes/admin/verifications';
import { index as organizerEvents } from '@/routes/organizer/events';
import { index as photographerEvents } from '@/routes/photographer/events';
import { index as myPhotos } from '@/routes/photographer/photos';
import { photos as soldPhotos } from '@/routes/photographer/sales';
import { edit as photographerProfile } from '@/routes/photographer-profile';
import { index as purchases } from '@/routes/purchases';
import type { NavItem, RoleName } from '@/types';

/**
 * El panel se llama como lo que el usuario hace ahí (DashboardController).
 * Para el admin, el panel son las finanzas (1.18); para quien solo
 * organiza, sus eventos, y para el competidor, sus compras. Todos compran:
 * «Mis compras» está para todos (1.16), y quien no es fotógrafo puede pedir
 * el rol en «Vender mis fotos» (1.3b).
 */
function mainNavItems(roles: RoleName[], isSuperAdmin: boolean): NavItem[] {
    const isAdmin = roles.includes('admin');
    const isOrganizer = roles.includes('organizer');
    const isPhotographer = roles.includes('photographer');
    const financesItem: NavItem = {
        title: 'Finanzas',
        href: finances(),
        icon: Landmark,
    };
    const panel: NavItem | null = isPhotographer
        ? { title: 'Mis ventas', href: dashboard(), icon: Wallet }
        : isAdmin
          ? financesItem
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
                  {
                      title: 'Mis fotos',
                      href: myPhotos(),
                      icon: GalleryHorizontalEnd,
                  },
                  {
                      title: 'Fotos vendidas',
                      href: soldPhotos(),
                      icon: Images,
                  },
              ]
            : [
                  // Quien no es fotógrafo pide aquí el rol (1.3b).
                  {
                      title: 'Vender mis fotos',
                      href: photographerProfile(),
                      icon: Camera,
                  },
              ]),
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
                  // El admin que también es fotógrafo tiene su panel de ventas arriba.
                  ...(isPhotographer ? [financesItem] : []),
                  { title: 'Ventas', href: adminSales(), icon: ReceiptText },
                  // Los cupones de la fase 1 son solo del superadmin (1.27).
                  ...(isSuperAdmin
                      ? [
                            // Cancelar un evento publicado (1.41).
                            {
                                title: 'Eventos',
                                href: adminEvents(),
                                icon: CalendarDays,
                            },
                            {
                                title: 'Cupones',
                                href: adminCoupons(),
                                icon: TicketPercent,
                            },
                            // El evento patrocinado, solo el superadmin (1.28).
                            {
                                title: 'Patrocinados',
                                href: adminSponsored(),
                                icon: HeartHandshake,
                            },
                        ]
                      : []),
                  { title: 'Usuarios', href: adminUsers(), icon: Users },
                  {
                      title: 'Verificaciones',
                      href: verifications(),
                      icon: UserCheck,
                  },
                  { title: 'Dorsales', href: adminBibs(), icon: Hash },
                  {
                      title: 'Fotos ocultas',
                      href: hiddenPhotos(),
                      icon: EyeOff,
                  },
                  { title: 'Deportes', href: sports(), icon: Medal },
                  {
                      title: 'Inicio',
                      href: homeContent(),
                      icon: LayoutTemplate,
                  },
                  // La página de enlaces del QR de los pendones, solo el superadmin (1.31).
                  ...(isSuperAdmin
                      ? [{ title: 'Enlaces', href: adminLinks(), icon: QrCode }]
                      : []),
                  {
                      title: 'Comisiones',
                      href: platformSettings(),
                      icon: Percent,
                  },
              ]
            : []),
    ];
}

const footerNavItems: NavItem[] = [
    {
        title: 'Ir al sitio',
        href: homeRoute(),
        icon: ExternalLink,
    },
];

export function AppSidebar() {
    const page = usePage();
    const items = mainNavItems(
        page.props.auth.roles,
        page.props.auth.isSuperAdmin,
    );

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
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
