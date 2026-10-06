import { Head, Link, usePage } from '@inertiajs/react';
import {
    EventsSection,
    HowItWorks,
    MomentsSection,
    PhotographerCta,
} from '@/components/marketing/home-sections';
import { ViewfinderHero } from '@/components/marketing/viewfinder-hero';
import { Button } from '@/components/ui/button';
import { heroConfig } from '@/config/hero';
import { exposureLine, formatShortDate } from '@/lib/format';
import { dashboard, register } from '@/routes';
import type { EventSummary, Exif, Focal, Picture } from '@/types/demo';

type WelcomeProps = {
    /** false fuera de la demo: la página usa el placeholder del hero. */
    demo?: boolean;
    hero?: { image: Picture; exif: Exif; focal: Focal };
    events?: EventSummary[];
    how?: { image: Picture; bib: string };
    moments?: Picture[];
};

/** Precio de ejemplo de una foto suelta, para el texto de «Así de rápido». */
const SAMPLE_PHOTO_PRICE = 12000;

export default function Welcome({
    demo = false,
    hero,
    events = [],
    how,
    moments = [],
}: WelcomeProps) {
    const { auth } = usePage().props;
    const mainEvent = events.find((event) => event.available);

    return (
        <>
            <Head title="Tus fotos del evento" />

            <ViewfinderHero
                photo={hero?.image ?? heroConfig.photo}
                exposure={hero ? exposureLine(hero.exif) : heroConfig.exposure}
                focal={hero?.focal}
                caption={
                    demo && mainEvent
                        ? `${mainEvent.name} · ${formatShortDate(mainEvent.date)}`
                        : undefined
                }
                showStats={heroConfig.showStats}
                actions={
                    auth.user ? (
                        <Button
                            asChild
                            size="lg"
                            className="h-12 px-6 text-base"
                        >
                            <Link href={dashboard()}>Ir a mi panel</Link>
                        </Button>
                    ) : (
                        <>
                            <Button
                                asChild
                                size="lg"
                                className="h-12 px-6 text-base"
                            >
                                {demo ? (
                                    <a href="#eventos">Busco mis fotos</a>
                                ) : (
                                    <Link href={register()}>
                                        Busco mis fotos
                                    </Link>
                                )}
                            </Button>
                            <Button
                                asChild
                                size="lg"
                                variant="outline"
                                className="h-12 bg-transparent px-6 text-base"
                            >
                                <Link
                                    href={register({
                                        query: { como: 'fotografo' },
                                    })}
                                >
                                    Vende tus fotos
                                </Link>
                            </Button>
                        </>
                    )
                }
            />

            {events.length > 0 && <EventsSection events={events} />}

            <HowItWorks
                image={how?.image}
                bib={how?.bib}
                photoPrice={SAMPLE_PHOTO_PRICE}
            />

            {moments.length > 0 && <MomentsSection moments={moments} />}

            <PhotographerCta />
        </>
    );
}
