import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { formatLegalVersion, legalDocuments } from '@/lib/legal';
import type { LegalDocumentKey } from '@/lib/legal';
import { cn } from '@/lib/utils';

export type LegalSectionEntry = { id: string; title: string };

/**
 * Página de un documento legal (tarea 1.19): el menú entre los cuatro
 * documentos, el título con la fecha desde la que rige, el índice y las
 * secciones. Se lee en el celular: una columna, cuerpo de 16 px y enlaces
 * de 44 px.
 */
export function LegalDocument({
    current,
    title,
    version,
    intro,
    sections,
    children,
}: {
    current: LegalDocumentKey;
    title: string;
    /** AAAA-MM-DD (config('photospeed.terms_version')). */
    version: string;
    intro: ReactNode;
    /** El índice, en el orden de las secciones. */
    sections: LegalSectionEntry[];
    children: ReactNode;
}) {
    return (
        <div className="mx-auto flex max-w-3xl flex-col gap-8 px-4 pt-6 pb-16 sm:px-6 lg:pt-10">
            <nav aria-label="Documentos legales">
                <ul className="-mx-1 flex flex-wrap gap-1">
                    {legalDocuments.map((document) => (
                        <li key={document.key}>
                            <Link
                                href={document.url()}
                                aria-current={
                                    document.key === current
                                        ? 'page'
                                        : undefined
                                }
                                className="inline-flex h-11 items-center rounded-md px-3 text-sm text-muted-foreground hover:text-foreground aria-[current=page]:bg-muted aria-[current=page]:text-foreground"
                            >
                                {document.title}
                            </Link>
                        </li>
                    ))}
                </ul>
            </nav>

            <header className="flex flex-col gap-3">
                <p className="text-exif text-muted-foreground">
                    Vigente desde el {formatLegalVersion(version)}
                </p>
                <h1 className="font-display text-4xl leading-[0.95] font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-5xl">
                    {title}
                </h1>
                <div className="flex flex-col gap-3 text-foreground/85">
                    {intro}
                </div>
            </header>

            <nav
                aria-label="En este documento"
                className="rounded-lg border border-border bg-card p-4"
            >
                <p className="text-exif text-muted-foreground">
                    En este documento
                </p>
                <ol className="mt-2 grid list-decimal gap-x-6 pl-5 text-sm marker:text-muted-foreground sm:grid-cols-2">
                    {sections.map((section) => (
                        <li key={section.id}>
                            <a
                                href={`#${section.id}`}
                                className="inline-flex min-h-11 items-center text-foreground/85 hover:text-foreground sm:min-h-9"
                            >
                                {section.title}
                            </a>
                        </li>
                    ))}
                </ol>
            </nav>

            <div className="flex flex-col gap-10">{children}</div>
        </div>
    );
}

/** Una sección del documento, con su ancla para el índice y los enlaces. */
export function LegalSection({
    id,
    title,
    children,
    className,
}: {
    id: string;
    title: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <section
            id={id}
            aria-labelledby={`${id}-title`}
            className={cn(
                'flex scroll-mt-24 flex-col gap-3 leading-relaxed text-foreground/85',
                '[&_li]:pl-1 [&_ol]:flex [&_ol]:list-decimal [&_ol]:flex-col [&_ol]:gap-2 [&_ol]:pl-5 [&_strong]:font-medium [&_strong]:text-foreground [&_ul]:flex [&_ul]:list-disc [&_ul]:flex-col [&_ul]:gap-2 [&_ul]:pl-5',
                className,
            )}
        >
            <h2
                id={`${id}-title`}
                className="font-display text-2xl leading-tight font-bold text-foreground font-stretch-semi-expanded"
            >
                {title}
            </h2>
            {children}
        </section>
    );
}

/** Enlace dentro del texto legal: a otro documento o a una sección. */
export function LegalLink({
    href,
    children,
}: {
    href: string;
    children: ReactNode;
}) {
    const className = 'text-foreground underline underline-offset-4';

    // Un ancla de la misma página no es una visita de Inertia.
    if (href.startsWith('#')) {
        return (
            <a href={href} className={className}>
                {children}
            </a>
        );
    }

    return (
        <Link href={href} className={className}>
            {children}
        </Link>
    );
}
