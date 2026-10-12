import { Form, Head, Link } from '@inertiajs/react';
import { LazyMotion, domMax } from 'motion/react';
import { ArrowLeft, ArrowRight, LoaderCircle } from 'lucide-react';
import type { ReactNode } from 'react';
import EmptyPackageController from '@/actions/App/Http/Controllers/Packages/EmptyPackageController';
import EmptyPackageSelfieController from '@/actions/App/Http/Controllers/Packages/EmptyPackageSelfieController';
import { PhotoGrid } from '@/components/public/photo-grid';
import { SelfieSearch } from '@/components/public/selfie-search';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { formatCop, formatDeadline } from '@/lib/format';
import events from '@/routes/events';
import packages from '@/routes/packages';
import type { EventPhoto, PublicEvent } from '@/types/media';
import type { EmptyPackage } from '@/types/packages';

type EmptyPackagePageProps = {
    event: PublicEvent;
    package: EmptyPackage;
    /** Las fotos de su paquete, cuando ya no está abierto. */
    photos: EventPhoto[];
    /** El resultado de su selfie, mientras está abierto. */
    selfie: { found: boolean; photos: EventPhoto[] } | null;
    errors?: Record<string, string>;
};

/**
 * Un paquete que quedó sin fotos al cerrar la subida (EmptyPackageController,
 * §3.3, tarea 1.15b). Mientras está abierto, los tres pasos: buscarse con un
 * selfie, elegir fotos sin identificar o pedir la devolución. Después, cómo
 * se resolvió.
 */
export default function EmptyPackagePage({
    event,
    package: pkg,
    photos,
    selfie,
    errors = {},
}: EmptyPackagePageProps) {
    const who = pkg.bib ? `con el dorsal ${pkg.bib}` : 'tuyas';

    return (
        // El arrastre del visor necesita domMax, como en los resultados.
        <LazyMotion features={domMax}>
            <Head title={`Tu paquete · ${event.name}`} />

            <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
                    className="inline-flex h-11 items-center gap-2 self-start text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        Paquete
                        {pkg.bib ? ` · dorsal ${pkg.bib}` : ' por selfie'}
                    </p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Tu paquete
                    </h1>
                </header>

                {errors.package && (
                    <StatusNotice tone="error" title="No pudimos hacerlo">
                        {errors.package}
                    </StatusNotice>
                )}

                {pkg.state === 'open' ? (
                    <>
                        <p className="max-w-2xl text-lg text-foreground/85">
                            Cerró la subida de fotos y todavía no encontramos
                            fotos {who}. Tienes hasta el{' '}
                            <span className="text-foreground">
                                {pkg.deadline && formatDeadline(pkg.deadline)}
                            </span>{' '}
                            para encontrarlas o pedir la devolución. Lo que
                            elijas es definitivo: con eso repartimos lo que
                            pagaste entre los fotógrafos.
                        </p>

                        <Step number={1} title="Búscate con un selfie">
                            <SelfieStep
                                event={event}
                                pkg={pkg}
                                selfie={selfie}
                            />
                        </Step>

                        <Step
                            number={2}
                            title="Elige tus fotos sin identificar"
                        >
                            {event.unidentifiedCount > 0 ? (
                                <>
                                    <p>
                                        Revisa las {event.unidentifiedCount}{' '}
                                        fotos del evento en las que no
                                        identificamos ningún dorsal y elige
                                        hasta 20 en las que sales. Quedan en tu
                                        paquete.
                                    </p>
                                    <Button
                                        asChild
                                        variant="outline"
                                        size="lg"
                                        className="h-12 bg-transparent text-base"
                                    >
                                        <Link
                                            href={packages.photos.show(pkg.id)}
                                        >
                                            Revisar las fotos sin identificar
                                            <ArrowRight aria-hidden />
                                        </Link>
                                    </Button>
                                </>
                            ) : (
                                <p>
                                    Este evento no tiene fotos sin identificar.
                                </p>
                            )}
                        </Step>

                        <Step number={3} title="Pide la devolución">
                            <p>
                                Si no sales en ninguna foto, te devolvemos{' '}
                                <span className="text-figure text-foreground">
                                    {formatCop(pkg.refundAmount)}
                                </span>
                                : lo que pagaste ({formatCop(pkg.price)}) menos
                                la comisión de la plataforma. La comisión de la
                                pasarela de pagos no se te descuenta.
                            </p>
                            <RefundDialog pkg={pkg} />
                        </Step>
                    </>
                ) : (
                    <Outcome pkg={pkg} count={photos.length} />
                )}

                {photos.length > 0 && <PhotoGrid photos={photos} />}
            </div>
        </LazyMotion>
    );
}

function Step({
    number,
    title,
    children,
}: {
    number: number;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="flex flex-col gap-4 rounded-lg border bg-card p-5 text-foreground/85">
            <h2 className="flex items-baseline gap-3 font-display text-xl font-bold text-foreground font-stretch-semi-expanded">
                <span className="text-figure text-muted-foreground">
                    {number}
                </span>
                {title}
            </h2>
            {children}
        </section>
    );
}

function SelfieStep({
    event,
    pkg,
    selfie,
}: {
    event: PublicEvent;
    pkg: EmptyPackage;
    selfie: EmptyPackagePageProps['selfie'];
}) {
    const search = EmptyPackageSelfieController.store.url(pkg.id);

    if (!event.selfieSearch) {
        return (
            <p>La búsqueda por selfie ya no está disponible en este evento.</p>
        );
    }

    if (selfie?.found) {
        return (
            <>
                <p>
                    Encontramos {selfie.photos.length}{' '}
                    {selfie.photos.length === 1 ? 'foto' : 'fotos'} donde
                    podrías salir. Si eres tú, agrégalas a tu paquete: también
                    entran las fotos tuyas que se encuentren después.
                </p>
                <PhotoGrid photos={selfie.photos} />
                <Form
                    {...EmptyPackageSelfieController.confirm.form(pkg.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            type="submit"
                            size="lg"
                            className="h-12 w-full text-base sm:w-auto"
                            disabled={processing}
                        >
                            {processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Soy yo: agregar a mi paquete
                        </Button>
                    )}
                </Form>
                <p className="text-sm text-muted-foreground">
                    ¿No eres tú? Prueba con otra foto donde se vea bien tu cara.
                </p>
                <SelfieSearch action={search} />
            </>
        );
    }

    return (
        <>
            {selfie && !selfie.found ? (
                <p>
                    No te encontramos con ese selfie. Prueba con otra foto donde
                    se vea bien tu cara.
                </p>
            ) : (
                <p>
                    Te buscamos por reconocimiento facial en las fotos del
                    evento, también en las que no se ve tu dorsal.
                </p>
            )}
            <SelfieSearch action={search} />
        </>
    );
}

function RefundDialog({ pkg }: { pkg: EmptyPackage }) {
    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button
                    variant="outline"
                    size="lg"
                    className="h-12 bg-transparent text-base"
                >
                    Pedir la devolución
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>¿Pedir la devolución?</DialogTitle>
                <DialogDescription>
                    Te devolvemos {formatCop(pkg.refundAmount)} y tu paquete se
                    cancela: ya no podrás buscar tus fotos con él, aunque
                    aparezcan después. Es definitivo.
                </DialogDescription>
                <Form
                    {...EmptyPackageController.refund.form(pkg.id)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Volver
                                </Button>
                            </DialogClose>
                            <Button variant="destructive" disabled={processing}>
                                Pedir la devolución
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/** Cómo se resolvió el paquete, o que venció. */
function Outcome({ pkg, count }: { pkg: EmptyPackage; count: number }) {
    const photos = `${count} ${count === 1 ? 'foto' : 'fotos'}`;

    switch (pkg.state) {
        case 'refund':
            return (
                <StatusNotice tone="success" title="Pediste la devolución">
                    Te devolvemos {formatCop(pkg.refundAmount)}. La hacemos a
                    mano y te escribimos al correo de tu compra para
                    coordinarla.
                </StatusNotice>
            );
        case 'expired':
            return (
                <StatusNotice tone="warning" title="El plazo terminó">
                    El plazo para buscar tus fotos o pedir la devolución terminó
                    el {pkg.deadline && formatDeadline(pkg.deadline)}.
                    {count > 0 && ` Tu paquete tiene ${photos}.`}
                </StatusNotice>
            );
        default:
            return (
                <StatusNotice tone="success" title="Encontramos tus fotos">
                    {pkg.state === 'photos'
                        ? `Las fotos que elegiste quedaron en tu paquete: ${photos}.`
                        : `Tu paquete ya tiene ${photos}.`}
                </StatusNotice>
            );
    }
}
