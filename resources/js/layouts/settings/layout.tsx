import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit as editOrganizerProfile } from '@/routes/organizer-profile';
import { edit as editPayoutAccount } from '@/routes/payout-account';
import { edit as editPhotographerProfile } from '@/routes/photographer-profile';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem, RoleName } from '@/types';

/**
 * Cada rol ve sus secciones. «Organizar eventos» está para todos: es por
 * donde se pide el rol de organizador.
 */
function sidebarNavItems(roles: RoleName[]): NavItem[] {
    const isPhotographer = roles.includes('photographer');
    const isOrganizer = roles.includes('organizer');

    return [
        { title: 'Perfil', href: edit(), icon: null },
        ...(isPhotographer
            ? [
                  {
                      title: 'Perfil de fotógrafo',
                      href: editPhotographerProfile(),
                      icon: null,
                  },
              ]
            : []),
        {
            title: isOrganizer ? 'Perfil de organizador' : 'Organizar eventos',
            href: editOrganizerProfile(),
            icon: null,
        },
        ...(isPhotographer || isOrganizer
            ? [
                  {
                      title: 'Datos de pago',
                      href: editPayoutAccount(),
                      icon: null,
                  },
              ]
            : []),
        { title: 'Seguridad', href: editSecurity(), icon: null },
        { title: 'Apariencia', href: editAppearance(), icon: null },
    ];
}

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { roles } = usePage().props.auth;

    return (
        <div className="px-4 py-6">
            <Heading
                title="Ajustes"
                description="Administra tu perfil y los ajustes de tu cuenta"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Ajustes"
                    >
                        {sidebarNavItems(roles).map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 md:max-w-2xl">
                    <section className="max-w-xl space-y-12">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
