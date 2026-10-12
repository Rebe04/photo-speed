import { Head, Link } from '@inertiajs/react';
import {
    Camera,
    CircleCheck,
    Clock,
    Images,
    Trophy,
    Upload,
    Wallet,
} from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { Button } from '@/components/ui/button';
import {
    formatCameraTime,
    formatMonthPeriod,
    formatShortDate,
} from '@/lib/format';
import { dashboard } from '@/routes';
import { index as photographerEvents } from '@/routes/photographer/events';
import { photos as soldPhotos } from '@/routes/photographer/sales';
import { edit as editProfile } from '@/routes/profile';
import type { Balances, Thumb } from '@/types/sales';

/** Una foto suelta o un paquete al que aportó fotos (GetPhotographerDashboard). */
type Sale = {
    id: number;
    /** La primera de sus fotos en la venta. */
    thumb: Thumb;
    /** Dorsal del paquete; null en una foto suelta o un paquete por selfie. */
    bib: string | null;
    type: 'photo' | 'package';
    /** Sus fotos en la venta: 1 en una foto suelta. */
    photos: number;
    /** Lo que recibe el fotógrafo, en pesos enteros. */
    net: number;
    /** ISO 8601: el pago de la foto o el reparto del paquete. */
    soldAt: string;
};

type DashboardProps = {
    /** Mes del resumen, AAAA-MM. */
    period: string;
    /** Evento de su última venta o, sin ventas, el más reciente donde está aprobado. */
    event: { slug: string; name: string; date: string } | null;
    /** Pesos colombianos enteros. */
    balances: Balances;
    /** Las fotos de un paquete cuentan una por una. */
    month: { sales: number; net: number; photos: number };
    sales: Sale[];
    /** Subidor del evento, mientras la subida esté abierta. */
    uploadUrl: string | null;
    /** Ranking del evento, si está aprobado en él. */
    rankingUrl: string | null;
};

/**
 * Panel del fotógrafo: herramienta de trabajo. El movimiento es sobrio: solo
 * las cifras ruedan al cargar (docs/BRAND.md §9.4).
 *
 * Las cifras salen del libro contable y de las ventas de sus fotos
 * (GetPhotographerDashboard, tarea 1.17). Un paquete cuenta desde que se
 * reparte, al cerrar la subida.
 */
export default function PhotographerDashboard({
    period,
    event,
    balances,
    month,
    sales,
    uploadUrl,
    rankingUrl,
}: DashboardProps) {
    // Los textos no prometen plazos: los días de retención y el día de
    // liquidación aún no están definidos (especificación, sección 12).
    const balanceCards = [
        {
            label: 'Disponible',
            value: balances.available,
            icon: Wallet,
            hint: 'Lo que ya puedes cobrar.',
        },
        {
            label: 'Pendiente',
            value: balances.pending,
            icon: Clock,
            hint: 'Ventas recientes que se liberan en unos días.',
        },
        {
            label: 'Pagado',
            value: balances.paid,
            icon: CircleCheck,
            hint: 'Lo que ya te transferimos.',
        },
    ];

    return (
        <>
            <Head title="Mis ventas" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-exif text-muted-foreground first-letter:uppercase">
                            {formatMonthPeriod(period)}
                        </p>
                        <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                            Mis ventas
                        </h1>
                    </div>
                    {uploadUrl && (
                        <Button asChild size="lg" className="h-11">
                            <Link href={uploadUrl}>
                                <Upload />
                                Subir fotos
                            </Link>
                        </Button>
                    )}
                </header>

                {/* Sin eventos, el siguiente paso va primero: en el celular,
                    las cifras en cero no deben empujarlo bajo el pliegue. */}
                {event === null && (
                    <EmptyState
                        icon={Camera}
                        title="Aún no tienes ventas"
                        description="Cuando te inscribas en un evento y subas tus fotos, aquí vas a ver cada venta y lo que recibes por ella. Mientras tanto, busca eventos con inscripciones abiertas y deja listo tu perfil."
                        actions={
                            <>
                                <Button asChild className="h-11">
                                    <Link href={photographerEvents()}>
                                        Ver eventos
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11"
                                >
                                    <Link href={editProfile()}>
                                        Completar mi perfil
                                    </Link>
                                </Button>
                            </>
                        }
                    />
                )}

                <section
                    aria-label="Saldo"
                    className="grid gap-3 sm:grid-cols-3"
                >
                    {balanceCards.map((card) => (
                        <div
                            key={card.label}
                            className="rounded-lg border bg-card p-4"
                        >
                            <p className="flex items-center gap-2 text-exif text-muted-foreground">
                                <card.icon aria-hidden className="size-3.5" />
                                {card.label}
                            </p>
                            <p className="mt-2 text-3xl">
                                <NumberRoll
                                    value={card.value}
                                    format="cop"
                                    rollOnMount
                                />
                            </p>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {card.hint}
                            </p>
                        </div>
                    ))}
                </section>

                <section
                    aria-label="Resumen del mes"
                    className="grid grid-cols-2 rounded-lg border bg-card sm:grid-cols-3"
                >
                    <div className="p-4">
                        <p className="text-exif text-muted-foreground">
                            Ventas
                        </p>
                        <p className="mt-1 text-2xl">
                            <NumberRoll value={month.sales} rollOnMount />
                        </p>
                    </div>
                    <div className="border-l p-4">
                        <p className="text-exif text-muted-foreground">
                            Fotos vendidas
                        </p>
                        <p className="mt-1 text-2xl">
                            <NumberRoll value={month.photos} rollOnMount />
                        </p>
                    </div>
                    <div className="col-span-2 border-t p-4 sm:col-span-1 sm:border-t-0 sm:border-l">
                        <p className="text-exif text-muted-foreground">
                            Neto del mes
                        </p>
                        <p className="mt-1 text-2xl">
                            <NumberRoll
                                value={month.net}
                                format="cop"
                                rollOnMount
                            />
                        </p>
                    </div>
                </section>

                {event !== null && <RecentSales event={event} sales={sales} />}

                {event !== null && (
                    <nav
                        aria-label="Más de tus ventas"
                        className="flex flex-col gap-2 sm:flex-row"
                    >
                        <Button asChild variant="outline" className="h-11">
                            <Link href={soldPhotos()}>
                                <Images />
                                Fotos vendidas
                            </Link>
                        </Button>
                        {rankingUrl && (
                            <Button asChild variant="outline" className="h-11">
                                <Link href={rankingUrl}>
                                    <Trophy />
                                    Ranking del evento
                                </Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

function RecentSales({
    event,
    sales,
}: {
    event: NonNullable<DashboardProps['event']>;
    sales: Sale[];
}) {
    return (
        <section className="rounded-lg border bg-card">
            <header className="flex flex-col gap-1 border-b p-4 sm:flex-row sm:items-baseline sm:justify-between sm:gap-3">
                <h2 className="font-medium">Últimas ventas</h2>
                <p className="truncate text-sm text-muted-foreground">
                    {event.name} · {formatShortDate(event.date)}
                </p>
            </header>
            {sales.length === 0 ? (
                <p className="p-4 text-sm text-muted-foreground">
                    Todavía no tienes ventas en este evento. Los paquetes
                    cuentan cuando se reparten, al cerrar la subida.
                </p>
            ) : (
                <ul className="divide-y">
                    {sales.map((sale) => (
                        <li
                            key={sale.id}
                            className="flex items-center gap-3 p-3 sm:px-4"
                        >
                            <img
                                src={sale.thumb.src}
                                width={sale.thumb.width}
                                height={sale.thumb.height}
                                alt=""
                                loading="lazy"
                                decoding="async"
                                className="aspect-[2/3] w-10 shrink-0 rounded-sm bg-muted object-cover"
                            />
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm">
                                    {sale.type === 'package'
                                        ? 'Paquete'
                                        : 'Foto suelta'}
                                    {sale.bib && (
                                        <>
                                            {' · dorsal '}
                                            <span className="text-figure">
                                                {sale.bib}
                                            </span>
                                        </>
                                    )}
                                    {sale.type === 'package' && (
                                        <>
                                            {' · '}
                                            <span className="text-figure">
                                                {sale.photos}
                                            </span>
                                            {sale.photos === 1
                                                ? ' foto tuya'
                                                : ' fotos tuyas'}
                                        </>
                                    )}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {formatShortDate(sale.soldAt)} ·{' '}
                                    {formatCameraTime(sale.soldAt, false)}
                                </p>
                            </div>
                            <p className="text-figure text-sm">
                                +{formatFigure(sale.net, 'cop')}
                            </p>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );
}

PhotographerDashboard.layout = {
    breadcrumbs: [{ title: 'Mis ventas', href: dashboard() }],
};
