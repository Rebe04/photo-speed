import {
    m,
    useReducedMotionConfig,
    useScroll,
    useTransform,
} from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import type { ReactNode } from 'react';
import { NumberRoll } from '@/components/motion/number-roll';
import { SpeedReveal } from '@/components/motion/speed-reveal';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Viewfinder } from '@/components/photo/viewfinder';
import { PARALLAX_SHIFT } from '@/lib/motion';
import type { Focal, Picture } from '@/types/demo';

type HeroStats = {
    photos: number;
    events: number;
};

type ViewfinderHeroProps = {
    photo: Picture;
    /** Línea de datos de exposición (EXIF real de la foto). */
    exposure: string;
    focal?: Focal;
    /** Contexto de la foto, sobre el titular: «Media Maratón del Meta · 4 oct 2026». */
    caption?: string;
    actions?: ReactNode;
    /** Contador de fotos y eventos. Solo se muestra si `showStats` es true. */
    stats?: HeroStats;
    showStats?: boolean;
};

/**
 * Ancho que ocupa la foto: todo el ancho en móvil, la columna del visor en
 * escritorio. Si cambia, cámbialo también en el preload del controlador.
 */
const SIZES = '(min-width: 1024px) 600px, 100vw';

/**
 * Hero «visor» (opción B). En móvil, la foto va arriba dentro del visor y el
 * titular debajo, sobre grafito: el texto nunca tapa al atleta. En escritorio,
 * dos columnas: titular a la izquierda y la foto vertical completa a la
 * derecha, dentro del mismo visor (2:3, sin recortes).
 *
 * La foto es el LCP: fetchpriority="high", sin lazy loading, y un preload en
 * el HTML del servidor (StyleguideController → app.blade.php) con los mismos
 * srcset y SIZES.
 */
export function ViewfinderHero({
    photo,
    exposure,
    focal,
    caption,
    actions,
    stats,
    showStats = false,
}: ViewfinderHeroProps) {
    const frameRef = useRef<HTMLDivElement>(null);
    const prefersReduced = useReducedMotionConfig();
    // El primer render del cliente debe coincidir con el HTML del servidor
    // (que trae el parallax): el modo quieto se decide después de montar.
    const [mounted, setMounted] = useState(false);
    const still = mounted && prefersReduced === true;

    useEffect(() => setMounted(true), []);
    const { scrollYProgress } = useScroll({
        target: frameRef,
        offset: ['start start', 'end start'],
    });
    // Parallax leve: la foto ampliada recorre ±2 % mientras el visor sale de pantalla.
    const half = `${(PARALLAX_SHIFT / 2) * 100}%`;
    const y = useTransform(scrollYProgress, [0, 1], [`-${half}`, half]);

    return (
        <section className="relative">
            <div className="mx-auto grid max-w-7xl lg:grid-cols-[minmax(0,1fr)_auto] lg:items-stretch lg:gap-14 lg:px-10 lg:py-10">
                <div ref={frameRef} className="lg:order-2">
                    <Viewfinder
                        exposure={exposure}
                        rec
                        credit={photo.credit}
                        className="aspect-[4/5] w-full lg:aspect-[2/3] lg:h-[min(calc(100svh-9rem),880px)] lg:w-auto"
                    >
                        {/* La key remonta el contenedor si se pide movimiento reducido:
                            Motion no limpia los estilos que deja de recibir, y el HTML
                            del servidor llega con el parallax aplicado. */}
                        <m.div
                            key={still ? 'still' : 'parallax'}
                            className="absolute inset-0"
                            style={
                                still
                                    ? undefined
                                    : { scale: 1 + PARALLAX_SHIFT, y }
                            }
                        >
                            {/* «Enfoque» en CSS (no FocusReveal): la foto es el LCP y no
                                puede quedar oculta esperando a JavaScript. */}
                            <ResponsiveImage
                                picture={photo}
                                sizes={SIZES}
                                priority
                                focal={focal}
                                className="size-full animate-focus-in object-cover motion-reduce:animate-none"
                            />
                        </m.div>
                    </Viewfinder>
                </div>

                <div className="flex flex-col gap-5 px-4 pt-5 pb-12 sm:px-6 lg:order-1 lg:justify-end lg:gap-7 lg:px-0 lg:pt-0 lg:pb-6">
                    {caption && (
                        <p className="text-exif text-muted-foreground">
                            {caption}
                        </p>
                    )}
                    <SpeedReveal
                        as="h1"
                        delay={0.15}
                        className="font-display text-[2.6rem] leading-[0.92] font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-7xl sm:font-stretch-expanded xl:text-8xl"
                    >
                        Tu instante exacto.
                    </SpeedReveal>
                    <p className="max-w-md text-base text-pretty text-foreground/85 sm:text-lg">
                        Busca con tu número de dorsal las fotos que te tomaron
                        fotógrafos de tu región.
                    </p>
                    {actions && (
                        <div className="flex flex-col gap-3 sm:flex-row">
                            {actions}
                        </div>
                    )}
                    {showStats && stats && (
                        <dl className="flex gap-8 pt-2">
                            <div>
                                <dt className="text-exif text-muted-foreground">
                                    Fotos publicadas
                                </dt>
                                <dd className="pt-1 text-2xl">
                                    <NumberRoll
                                        value={stats.photos}
                                        format="thousands"
                                        rollOnMount
                                    />
                                </dd>
                            </div>
                            <div>
                                <dt className="text-exif text-muted-foreground">
                                    Eventos
                                </dt>
                                <dd className="pt-1 text-2xl">
                                    <NumberRoll
                                        value={stats.events}
                                        format="thousands"
                                        rollOnMount
                                    />
                                </dd>
                            </div>
                        </dl>
                    )}
                </div>
            </div>
        </section>
    );
}
