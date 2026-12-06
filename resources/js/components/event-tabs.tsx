import { Link } from '@inertiajs/react';
import { edit } from '@/routes/organizer/events';
import { index as bibs } from '@/routes/organizer/events/bibs';
import { index as coupons } from '@/routes/organizer/events/coupons';
import { index as photographers } from '@/routes/organizer/events/photographers';
import { edit as editRules } from '@/routes/organizer/events/rules';
import { index as sales } from '@/routes/organizer/events/sales';
import { index as sponsorship } from '@/routes/organizer/events/sponsorship';
import { cn } from '@/lib/utils';
import type { EventStatus } from '@/types/events';
import type { RouteDefinition } from '@/wayfinder';

type EventTabsProps = {
    eventId: number;
    current:
        | 'details'
        | 'rules'
        | 'photographers'
        | 'bibs'
        | 'sales'
        | 'coupons'
        | 'sponsorship';
    status: EventStatus;
    /** Sin dorsales no hay pestaña «Dorsales» (1.23). */
    usesBibs?: boolean;
    /**
     * En el patrocinado no hay pestaña «Cupones»: nadie paga (1.28). Tiene
     * «Patrocinio», con sus paquetes de fotos (1.28b), igual que el borrador.
     */
    sponsored?: boolean;
    /** Marca la pestaña de reglas mientras falten para publicar. */
    rulesMissing?: boolean;
};

/**
 * Secciones de un evento en edición: sus datos (con la portada y el botón
 * de publicar), sus reglas, los fotógrafos inscritos y, desde que se
 * publica, la identificación de dorsales de sus fotos (si los usa), sus
 * ventas y sus cupones (1.27b). En borrador y en el evento patrocinado,
 * «Patrocinio»: sus paquetes de fotos (1.28b).
 */
export function EventTabs({
    eventId,
    current,
    status,
    usesBibs = true,
    sponsored = false,
    rulesMissing,
}: EventTabsProps) {
    // Un evento cancelado (1.41) queda en solo lectura: solo sus ventas.
    if (status === 'cancelled') {
        return (
            <TabList
                tabs={[{ key: 'sales', label: 'Ventas', href: sales(eventId) }]}
                current={current}
                rulesMissing={false}
            />
        );
    }

    const tabs = [
        { key: 'details', label: 'Datos', href: edit(eventId) },
        { key: 'rules', label: 'Reglas', href: editRules(eventId) },
        {
            key: 'photographers',
            label: 'Fotógrafos',
            href: photographers(eventId),
        },
        ...(status === 'draft'
            ? [
                  // En borrador se compra el primer paquete y así se activa
                  // el modo patrocinado (1.28b).
                  {
                      key: 'sponsorship',
                      label: 'Patrocinio',
                      href: sponsorship(eventId),
                  } as const,
              ]
            : [
                  ...(usesBibs
                      ? [
                            {
                                key: 'bibs',
                                label: 'Dorsales',
                                href: bibs(eventId),
                            } as const,
                        ]
                      : []),
                  { key: 'sales', label: 'Ventas', href: sales(eventId) },
                  ...(sponsored
                      ? [
                            {
                                key: 'sponsorship',
                                label: 'Patrocinio',
                                href: sponsorship(eventId),
                            } as const,
                        ]
                      : [
                            {
                                key: 'coupons',
                                label: 'Cupones',
                                href: coupons(eventId),
                            } as const,
                        ]),
              ]),
    ] as const;

    return (
        <TabList tabs={tabs} current={current} rulesMissing={rulesMissing} />
    );
}

function TabList({
    tabs,
    current,
    rulesMissing,
}: {
    tabs: readonly {
        key: string;
        label: string;
        href: RouteDefinition<'get'>;
    }[];
    current: EventTabsProps['current'];
    rulesMissing?: boolean;
}) {
    return (
        <nav aria-label="Secciones del evento" className="border-b">
            <ul className="-mb-px flex gap-6 overflow-x-auto">
                {tabs.map((tab) => {
                    const active = tab.key === current;

                    return (
                        <li key={tab.key}>
                            <Link
                                href={tab.href}
                                prefetch
                                preserveScroll
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-11 items-center gap-2 border-b-2 text-sm font-medium transition-colors duration-(--motion-instant)',
                                    active
                                        ? 'border-foreground text-foreground'
                                        : 'border-transparent text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {tab.label}
                                {tab.key === 'rules' && rulesMissing && (
                                    <>
                                        <span
                                            aria-hidden
                                            className="size-1.5 rounded-full bg-primary"
                                        />
                                        <span className="sr-only">
                                            (faltan para publicar)
                                        </span>
                                    </>
                                )}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
