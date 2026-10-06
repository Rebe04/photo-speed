import { Head, Link } from '@inertiajs/react';
import { CircleCheck, Clock, Upload, Wallet } from 'lucide-react';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import { formatCameraTime, formatShortDate } from '@/lib/format';
import styleguide from '@/routes/styleguide';
import type { Picture } from '@/types/demo';

type Sale = {
    id: string;
    thumb: Picture;
    bib: string | null;
    type: 'photo' | 'package';
    /** Lo que recibe el fotógrafo, en pesos enteros. */
    net: number;
    soldAt: string;
};

type DashboardProps = {
    demo: boolean;
    event: { slug: string; name: string; date: string };
    balances: { pending: number; available: number; paid: number };
    month: { sales: number; net: number; photos: number };
    sales: Sale[];
};

/**
 * Panel del fotógrafo: herramienta de trabajo. El movimiento es sobrio: solo
 * las cifras ruedan al cargar (docs/BRAND.md §9.4).
 */
export default function PhotographerDashboard({
    event,
    balances,
    month,
    sales,
}: DashboardProps) {
    const balanceCards = [
        {
            label: 'Disponible',
            value: balances.available,
            icon: Wallet,
            hint: 'Se liquida el próximo lunes.',
        },
        {
            label: 'Pendiente',
            value: balances.pending,
            icon: Clock,
            hint: 'Pasa a disponible 8 días después del pago.',
        },
        {
            label: 'Pagado',
            value: balances.paid,
            icon: CircleCheck,
            hint: 'Total liquidado desde que empezaste.',
        },
    ];

    return (
        <>
            <Head title="Mis ventas" />

            <div className="flex flex-1 flex-col gap-6 p-4 lg:p-6">
                <header className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-exif text-muted-foreground">
                            Octubre de 2026
                        </p>
                        <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                            Mis ventas
                        </h1>
                    </div>
                    <Button asChild size="lg" className="h-11">
                        <Link href={styleguide.photographer.uploads()}>
                            <Upload />
                            Subir fotos
                        </Link>
                    </Button>
                </header>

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

                <section className="rounded-lg border bg-card">
                    <header className="flex flex-col gap-1 border-b p-4 sm:flex-row sm:items-baseline sm:justify-between sm:gap-3">
                        <h2 className="font-medium">Últimas ventas</h2>
                        <p className="truncate text-sm text-muted-foreground">
                            {event.name} · {formatShortDate(event.date)}
                        </p>
                    </header>
                    {sales.length === 0 ? (
                        <p className="p-4 text-sm text-muted-foreground">
                            Todavía no tienes ventas en este evento.
                        </p>
                    ) : (
                        <ul className="divide-y">
                            {sales.map((sale) => (
                                <li
                                    key={sale.id}
                                    className="flex items-center gap-3 p-3 sm:px-4"
                                >
                                    <ResponsiveImage
                                        picture={sale.thumb}
                                        sizes="40px"
                                        className="aspect-[2/3] w-10 shrink-0 rounded-sm object-cover"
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
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {formatShortDate(sale.soldAt)} ·{' '}
                                            {formatCameraTime(
                                                sale.soldAt,
                                                false,
                                            )}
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
            </div>
        </>
    );
}

PhotographerDashboard.layout = {
    breadcrumbs: [
        { title: 'Mis ventas', href: styleguide.photographer.dashboard() },
    ],
};
