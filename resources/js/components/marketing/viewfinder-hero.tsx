import type { ReactNode } from 'react';
import { Logo } from '@/components/brand/logo';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { FocusReveal } from '@/components/motion/focus-reveal';
import { NumberRoll } from '@/components/motion/number-roll';
import { SpeedReveal } from '@/components/motion/speed-reveal';

type HeroPhoto = {
    src: string;
    alt: string;
    /** Nombre del fotógrafo. Se muestra como «Foto: Nombre». */
    credit: string;
};

type HeroStats = {
    photos: number;
    events: number;
};

type ViewfinderHeroProps = {
    photo: HeroPhoto;
    /** Enlaces de sesión (arriba a la derecha). */
    nav?: ReactNode;
    /** Acciones principales bajo el titular. */
    actions?: ReactNode;
    /** Contador de fotos y eventos. Solo se muestra si `showStats` es true. */
    stats?: HeroStats;
    showStats?: boolean;
};

/**
 * Hero de la página de inicio: una foto a sangre con la superposición de un
 * visor de cámara. Siempre en modo oscuro, como las galerías.
 */
export function ViewfinderHero({
    photo,
    nav,
    actions,
    stats,
    showStats = false,
}: ViewfinderHeroProps) {
    return (
        <section className="dark relative isolate flex min-h-svh flex-col overflow-hidden bg-background text-foreground">
            <FocusReveal
                src={photo.src}
                alt={photo.alt}
                emphasis="reveal"
                fetchPriority="high"
                className="absolute inset-0 -z-20 size-full object-cover"
            />
            {/* Velo para que el texto se lea sobre cualquier foto. */}
            <div
                aria-hidden
                className="absolute inset-0 -z-10 bg-linear-to-t from-background via-background/70 to-background/30"
            />

            <FocusBrackets
                tone="neutral"
                size={20}
                delay={0.3}
                className="pointer-events-none absolute inset-3 sm:inset-6"
            />

            <header className="flex items-center justify-between gap-4 px-6 pt-6 sm:px-10 sm:pt-10">
                <Logo className="h-6 w-auto sm:h-7" />
                {nav}
            </header>

            <p className="flex items-center gap-2 px-6 pt-4 text-exif text-muted-foreground sm:px-10">
                <span aria-hidden className="size-2 rounded-full bg-primary" />
                <span>REC</span>
                <span aria-hidden>·</span>
                <span>f/2.8 · 1/2000 s · ISO 400</span>
            </p>

            <div className="mt-auto flex flex-col gap-6 px-6 pb-14 sm:px-10 sm:pb-20">
                <SpeedReveal
                    as="h1"
                    delay={0.15}
                    className="font-display text-5xl leading-[0.95] font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-7xl sm:font-stretch-expanded lg:text-8xl"
                >
                    Tu instante exacto.
                </SpeedReveal>
                <p className="max-w-md text-base text-pretty text-foreground/85 sm:text-lg">
                    Busca con tu número de dorsal las fotos que te tomaron en la
                    carrera, la ruta o la piscina. Las hacen fotógrafos de tu
                    región.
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

            <p className="absolute right-10 bottom-6 text-exif text-muted-foreground sm:right-16 sm:bottom-10">
                Foto: {photo.credit}
            </p>
        </section>
    );
}
