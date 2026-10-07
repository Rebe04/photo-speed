import { Link } from '@inertiajs/react';
import { edit } from '@/routes/organizer/events';
import { index as photographers } from '@/routes/organizer/events/photographers';
import { edit as editRules } from '@/routes/organizer/events/rules';
import { cn } from '@/lib/utils';

type EventTabsProps = {
    eventId: number;
    current: 'details' | 'rules' | 'photographers';
    /** Marca la pestaña de reglas mientras falten para publicar. */
    rulesMissing?: boolean;
};

/**
 * Secciones de un evento en edición: sus datos (con la portada y el botón
 * de publicar), sus reglas y los fotógrafos inscritos.
 */
export function EventTabs({ eventId, current, rulesMissing }: EventTabsProps) {
    const tabs = [
        { key: 'details', label: 'Datos', href: edit(eventId) },
        { key: 'rules', label: 'Reglas', href: editRules(eventId) },
        {
            key: 'photographers',
            label: 'Fotógrafos',
            href: photographers(eventId),
        },
    ] as const;

    return (
        <nav aria-label="Secciones del evento" className="border-b">
            <ul className="-mb-px flex gap-6">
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
