import * as Dialog from '@radix-ui/react-dialog';
import {
    AnimatePresence,
    animate,
    m,
    useMotionValue,
    useReducedMotionConfig,
    useTransform,
} from 'motion/react';
import type { MotionValue, PanInfo } from 'motion/react';
import { Check, ChevronLeft, ChevronRight, X } from 'lucide-react';
import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import type { ReactNode, RefObject } from 'react';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ShutterFlash } from '@/components/motion/shutter-transition';
import { PhotoCredit } from '@/components/photo/photo-credit';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import { exposureLine, formatCameraTime } from '@/lib/format';
import { SWIPE, duration, spring, transition } from '@/lib/motion';
import type { EventPhoto } from '@/types/media';

/**
 * sales-ended: ya pasó el fin de ventas del evento; la foto se ve pero no se vende.
 * free: evento patrocinado (1.28); no se vende suelta, va gratis con todas tus fotos.
 * presale-only: las ventas no han abierto (1.33); por ahora solo se vende el paquete en preventa.
 */
export type PhotoCartState =
    | 'available'
    | 'in-cart'
    | 'in-package'
    | 'sales-ended'
    | 'free'
    | 'presale-only';

type PhotoViewerProps = {
    photos: EventPhoto[];
    /** Foto abierta, o null si el visor está cerrado. */
    index: number | null;
    onIndexChange: (index: number) => void;
    onClose: () => void;
    price: number;
    cartState: (photo: EventPhoto) => PhotoCartState;
    onAdd: (photo: EventPhoto) => void;
    /**
     * Reemplaza el botón de compra: PhotoGrid sin carrito solo muestra las
     * fotos.
     */
    action?: (photo: EventPhoto) => ReactNode;
};

type Flight = {
    x: MotionValue<number>;
    y: MotionValue<number>;
    scale: MotionValue<number>;
};

/** Miniatura de la grilla (marcada con data-photo-id) para el viaje de ida y vuelta. */
function thumbnailRect(id: number): DOMRect | null {
    const thumb = document.querySelector(`[data-photo-id="${id}"] img`);
    const rect = thumb?.getBoundingClientRect();

    // Solo si la miniatura está en pantalla; si no, la foto solo se funde.
    if (!rect || rect.bottom < 0 || rect.top > window.innerHeight) {
        return null;
    }

    return rect;
}

/** Transformación que lleva la caja `to` a la caja `from` (escala uniforme: ambas son 2:3). */
function flip(from: DOMRect, to: DOMRect) {
    return {
        x: from.left + from.width / 2 - (to.left + to.width / 2),
        y: from.top + from.height / 2 - (to.top + to.height / 2),
        scale: from.width / to.width,
    };
}

function useViewportWidth(): number {
    const [width, setWidth] = useState(() =>
        typeof window === 'undefined' ? 0 : window.innerWidth,
    );

    useEffect(() => {
        const update = () => setWidth(window.innerWidth);
        window.addEventListener('resize', update);

        return () => window.removeEventListener('resize', update);
    }, []);

    return width;
}

/**
 * Vista ampliada de una foto.
 * - Elemento compartido: la foto viaja desde su miniatura hasta el visor (y de
 *   vuelta al cerrar) con FLIP explícito sobre transform, y el obturador
 *   dispara cuando llega. Es lo que hace layoutId por dentro, pero sin
 *   depender del árbol de proyección de Motion (que aquí no animaba).
 * - En móvil: deslizar a los lados cambia de foto (con inercia) y deslizar
 *   hacia abajo cierra. En escritorio: flechas y teclado.
 * El arrastre requiere domMax (<LazyMotion features={domMax}>) en un ancestro.
 */
export function PhotoViewer(props: PhotoViewerProps) {
    return (
        <AnimatePresence>
            {props.index !== null && (
                <ViewerDialog key="viewer" {...props} index={props.index} />
            )}
        </AnimatePresence>
    );
}

function ViewerDialog({
    photos,
    index,
    onIndexChange,
    onClose,
    price,
    cartState,
    onAdd,
    action,
}: Omit<PhotoViewerProps, 'index'> & { index: number }) {
    const reduced = useReducedMotionConfig();
    const width = useViewportWidth();
    const x = useMotionValue(-index * width);
    const y = useMotionValue(0);
    // Al arrastrar hacia abajo, el fondo se aclara y la foto se encoge un poco.
    const backdrop = useTransform(y, [0, 320], [1, 0.25]);
    const scale = useTransform(y, [0, 320], [1, 0.9]);
    // Transformación propia de la foto actual: el viaje desde la miniatura.
    const flightX = useMotionValue(0);
    const flightY = useMotionValue(0);
    const flightScale = useMotionValue(1);
    const flight: Flight = { x: flightX, y: flightY, scale: flightScale };
    const currentImage = useRef<HTMLImageElement>(null);
    const openedWith = useRef(photos[index].id);
    const [closing, setClosing] = useState(false);
    const photo = photos[index];
    const state = cartState(photo);

    // Ida: la foto parte de la caja de su miniatura y llega a su lugar. Se
    // dispara cuando la foto se monta (el portal de Radix monta su contenido
    // un render más tarde) y solo una vez: dentro del visor las fotos se deslizan.
    const flown = useRef(false);
    const flyIn = (image: HTMLImageElement) => {
        const origin = thumbnailRect(openedWith.current);

        if (flown.current || reduced || !origin) {
            return;
        }

        flown.current = true;
        const from = flip(origin, image.getBoundingClientRect());
        flightX.set(from.x);
        flightY.set(from.y);
        flightScale.set(from.scale);
        animate(flightX, 0, spring.smooth);
        animate(flightY, 0, spring.smooth);
        animate(flightScale, 1, spring.smooth);
    };

    // Mantiene la pista alineada con la foto actual (también al cambiar el tamaño).
    useEffect(() => {
        const controls = animate(
            x,
            -index * width,
            reduced ? { duration: 0 } : spring.smooth,
        );

        return () => controls.stop();
    }, [index, width, x, reduced]);

    const go = (next: number) => {
        onIndexChange(Math.min(Math.max(next, 0), photos.length - 1));
    };

    /** Vuelta: la foto regresa a su miniatura y luego se cierra el visor. */
    const close = async () => {
        if (closing) {
            return;
        }

        setClosing(true);

        const image = currentImage.current;
        const target = thumbnailRect(photo.id);

        if (!reduced && image && target && y.get() === 0) {
            const to = flip(target, image.getBoundingClientRect());
            await Promise.all([
                animate(flightX, to.x, spring.smooth),
                animate(flightY, to.y, spring.smooth),
                animate(flightScale, to.scale, spring.smooth),
            ]);
        }

        onClose();
    };

    const onDragEnd = (_: unknown, info: PanInfo) => {
        const vertical = Math.abs(info.offset.y) > Math.abs(info.offset.x);

        if (vertical) {
            if (
                info.offset.y > SWIPE.dismissDistance ||
                info.velocity.y > SWIPE.dismissVelocity
            ) {
                // Deslizada hacia abajo: se desvanece donde la soltaron.
                onClose();

                return;
            }

            animate(y, 0, spring.precise);

            return;
        }

        // Inercia: una distancia corta con velocidad también pasa de foto.
        const passed =
            Math.abs(info.offset.x) > width * SWIPE.distance ||
            Math.abs(info.velocity.x) > SWIPE.velocity;

        if (passed && info.offset.x < 0 && index < photos.length - 1) {
            go(index + 1);
        } else if (passed && info.offset.x > 0 && index > 0) {
            go(index - 1);
        } else {
            animate(x, -index * width, spring.smooth);
        }
    };

    const chrome = {
        initial: { opacity: 0 },
        animate: { opacity: closing ? 0 : 1 },
        exit: { opacity: 0, transition: { duration: duration.instant } },
        transition: transition.fade,
    };

    return (
        <Dialog.Root open onOpenChange={(open) => !open && void close()}>
            <Dialog.Portal forceMount>
                <div className="dark fixed inset-0 z-50">
                    <Dialog.Overlay asChild forceMount>
                        <m.div
                            className="absolute inset-0"
                            initial={{ opacity: 0 }}
                            animate={{ opacity: closing ? 0 : 1 }}
                            exit={{ opacity: 0 }}
                            transition={transition.fade}
                        >
                            <m.div
                                className="absolute inset-0 bg-graphite-950"
                                style={{ opacity: backdrop }}
                            />
                        </m.div>
                    </Dialog.Overlay>

                    <Dialog.Content
                        className="absolute inset-0 flex flex-col text-foreground outline-none"
                        onKeyDown={(event) => {
                            if (event.key === 'ArrowRight') {
                                go(index + 1);
                            }

                            if (event.key === 'ArrowLeft') {
                                go(index - 1);
                            }
                        }}
                        aria-describedby={undefined}
                    >
                        <m.header
                            className="relative z-10 flex h-14 items-center justify-between px-2"
                            {...chrome}
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                aria-label="Cerrar"
                                onClick={() => void close()}
                            >
                                <X className="size-5" />
                            </Button>
                            <Dialog.Title className="text-sm">
                                Foto <NumberRoll value={index + 1} /> de{' '}
                                <span className="text-figure">
                                    {photos.length}
                                </span>
                            </Dialog.Title>
                            <span className="size-11" aria-hidden />
                        </m.header>

                        {/* Escenario: pista horizontal con todas las fotos. */}
                        <div className="relative min-h-0 flex-1 overflow-hidden">
                            <m.div
                                className="flex h-full touch-none"
                                style={{ x, y, scale }}
                                drag={!closing}
                                dragDirectionLock
                                dragMomentum={false}
                                dragElastic={0.18}
                                onDragEnd={onDragEnd}
                                exit={{ opacity: 0 }}
                                transition={transition.exit}
                            >
                                {photos.map((item, itemIndex) => (
                                    <div
                                        key={item.id}
                                        className="flex h-full w-screen shrink-0 items-center justify-center px-2 sm:px-16"
                                        aria-hidden={itemIndex !== index}
                                    >
                                        {Math.abs(itemIndex - index) <= 1 && (
                                            <PhotoSlide
                                                item={item}
                                                current={itemIndex === index}
                                                imageRef={currentImage}
                                                flight={flight}
                                                onMount={flyIn}
                                            />
                                        )}
                                    </div>
                                ))}
                            </m.div>

                            {/* El obturador dispara cuando la foto ya llegó a su lugar. */}
                            <ShutterFlash trigger={1} delay={duration.fast} />

                            {index > 0 && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="absolute top-1/2 left-3 hidden size-12 -translate-y-1/2 bg-graphite-950/60 sm:inline-flex"
                                    aria-label="Foto anterior"
                                    onClick={() => go(index - 1)}
                                >
                                    <ChevronLeft className="size-6" />
                                </Button>
                            )}
                            {index < photos.length - 1 && (
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    className="absolute top-1/2 right-3 hidden size-12 -translate-y-1/2 bg-graphite-950/60 sm:inline-flex"
                                    aria-label="Foto siguiente"
                                    onClick={() => go(index + 1)}
                                >
                                    <ChevronRight className="size-6" />
                                </Button>
                            )}
                        </div>

                        <m.footer
                            className="relative z-10 mx-auto flex w-full max-w-xl flex-col gap-3 px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]"
                            {...chrome}
                        >
                            <div className="flex flex-col gap-1 text-exif text-muted-foreground sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                                <span>
                                    {/* Para citarla en un reclamo (términos de uso, 1.19b). */}
                                    {[
                                        `Foto N.º ${photo.id}`,
                                        exposureLine(photo.exif),
                                        photo.exif.takenAt &&
                                            formatCameraTime(
                                                photo.exif.takenAt,
                                            ),
                                    ]
                                        .filter(Boolean)
                                        .join(' · ')}
                                </span>
                                <PhotoCredit credit={photo.image.credit} />
                            </div>
                            {action ? (
                                action(photo)
                            ) : state === 'available' ? (
                                <Button
                                    size="lg"
                                    className="h-12 text-base"
                                    onClick={() => onAdd(photo)}
                                >
                                    Agregar esta foto ·{' '}
                                    <span className="text-figure">
                                        {formatFigure(price, 'cop')}
                                    </span>
                                </Button>
                            ) : (
                                <p className="flex h-12 items-center justify-center gap-2 rounded-md border border-border text-sm">
                                    {state !== 'sales-ended' &&
                                        state !== 'free' &&
                                        state !== 'presale-only' && (
                                            <Check
                                                aria-hidden
                                                className="size-4 text-success-foreground"
                                            />
                                        )}
                                    {state === 'in-cart'
                                        ? 'Esta foto está en tu carrito'
                                        : state === 'in-package'
                                          ? 'Incluida en tu paquete'
                                          : state === 'free'
                                            ? 'Gratis con todas tus fotos, cortesía del organizador'
                                            : state === 'presale-only'
                                              ? 'Por ahora va en el paquete en preventa; suelta, cuando abran las ventas'
                                              : 'Las ventas de este evento cerraron'}
                                </p>
                            )}
                            <p className="text-center text-xs text-muted-foreground sm:hidden">
                                Desliza a los lados para ver más · hacia abajo
                                para cerrar
                            </p>
                        </m.footer>
                    </Dialog.Content>
                </div>
            </Dialog.Portal>
        </Dialog.Root>
    );
}

function PhotoSlide({
    item,
    current,
    imageRef,
    flight,
    onMount,
}: {
    item: EventPhoto;
    current: boolean;
    imageRef: RefObject<HTMLImageElement | null>;
    flight: Flight;
    onMount: (image: HTMLImageElement) => void;
}) {
    // Antes del primer pintado, para que la foto no aparezca un cuadro en su
    // lugar final antes de saltar a la miniatura.
    useLayoutEffect(() => {
        if (current && imageRef.current) {
            onMount(imageRef.current);
        }
    }, [current, imageRef, onMount]);

    return (
        <ResponsiveImage
            picture={item.image}
            sizes="100vw"
            priority={current}
            ref={current ? imageRef : undefined}
            // aspect-ratio del original: la caja existe desde el primer
            // cuadro, aunque la foto no haya cargado (la necesita el viaje).
            style={{
                aspectRatio: `${item.image.width} / ${item.image.height}`,
                ...(current ? flight : {}),
            }}
            className="h-full w-auto max-w-full object-contain select-none"
        />
    );
}
