import { Head } from '@inertiajs/react';
import { Logo } from '@/components/brand/logo';
import { LinkRow } from '@/components/public/link-row';
import type { LinkIconName } from '@/components/public/link-row';
import { Button } from '@/components/ui/button';
import { formatShortDate, formatThousands } from '@/lib/format';
import { home } from '@/routes';

type LinkPageEvent = {
    slug: string;
    name: string;
    date: string;
    /** Fotos listas: 0 mientras no se publiquen. */
    photoCount: number;
    /** La portada más pequeña; null si el evento no tiene. */
    thumbnail: string | null;
    href: string;
};

type LinkPageLink = {
    id: number;
    title: string;
    icon: LinkIconName;
    href: string;
};

type LinksProps = {
    tagline: string | null;
    events: LinkPageEvent[];
    links: LinkPageLink[];
};

function eventLine(event: LinkPageEvent): string {
    const photos =
        event.photoCount === 0
            ? 'Fotos pronto'
            : `${formatThousands(event.photoCount)} ${event.photoCount === 1 ? 'foto' : 'fotos'}`;

    return `${formatShortDate(event.date)} · ${photos}`;
}

/**
 * La página de enlaces (docs/ESPECIFICACION.md §8, tarea 1.31), a la que
 * lleva el QR de los pendones (/qr) y la bio de las redes. Una columna
 * angosta para el celular, sin el menú del sitio y siempre en modo oscuro,
 * como las páginas públicas (docs/BRAND.md §4.4).
 */
export default function Links({ tagline, events, links }: LinksProps) {
    const empty = events.length === 0 && links.length === 0;

    return (
        <div className="dark min-h-svh bg-background text-foreground">
            <Head title="Enlaces" />
            <main className="mx-auto flex min-h-svh w-full max-w-[480px] flex-col px-4 pt-12 pb-8">
                <header className="flex flex-col items-center gap-4 text-center">
                    <a href={home().url} aria-label="PhotoSpeed">
                        <Logo className="h-9 w-auto" />
                    </a>
                    {tagline && (
                        <p className="max-w-xs text-balance text-muted-foreground">
                            {tagline}
                        </p>
                    )}
                </header>

                {empty ? (
                    <div className="mt-10 flex justify-center">
                        <Button asChild size="lg">
                            <a href={`${home().url}#eventos`}>Ver eventos</a>
                        </Button>
                    </div>
                ) : (
                    <ul className="mt-8 flex flex-col gap-3">
                        {events.map((event) => (
                            <li key={event.slug}>
                                <LinkRow
                                    href={event.href}
                                    title={event.name}
                                    subtitle={eventLine(event)}
                                    thumbnail={event.thumbnail}
                                />
                            </li>
                        ))}
                        {links.map((link) => (
                            <li key={link.id}>
                                <LinkRow
                                    href={link.href}
                                    title={link.title}
                                    icon={link.icon}
                                />
                            </li>
                        ))}
                    </ul>
                )}

                <footer className="mt-auto pt-12 text-center text-xs text-muted-foreground">
                    <a href={home().url} className="hover:text-foreground">
                        Hecho con PhotoSpeed
                    </a>
                </footer>
            </main>
        </div>
    );
}
