import { Head, Link, usePage } from '@inertiajs/react';
import {
    EventsSection,
    HowItWorks,
    MomentsSection,
    PhotographerCta,
} from '@/components/marketing/home-sections';
import { ViewfinderHero } from '@/components/marketing/viewfinder-hero';
import { Button } from '@/components/ui/button';
import { dashboard, register } from '@/routes';
import type { BibBox, EventSummary, Focal, Picture } from '@/types/media';

type WelcomeProps = {
    /** null: el visor queda sobre grafito, sin foto (config/photospeed.php). */
    hero: {
        image: Picture;
        exposure: string | null;
        focal: Focal;
        caption: string | null;
    } | null;
    events: EventSummary[];
    /** bib null: una foto sin dorsal, encontrada con un selfie. */
    how: { image: Picture; bib: string | null; bibBox: BibBox | null } | null;
    moments: Picture[];
    stats: { photos: number; events: number } | null;
    /** Precio más bajo de una foto suelta; null mientras no haya eventos. */
    photoPrice: number | null;
};

/** Inicio (HomeController, GetHomePageData). */
export default function Welcome({
    hero,
    events,
    how,
    moments,
    stats,
    photoPrice,
}: WelcomeProps) {
    const { auth } = usePage().props;

    return (
        <>
            <Head title="Tus fotos del evento" />

            <ViewfinderHero
                photo={hero?.image}
                exposure={hero?.exposure}
                focal={hero?.focal}
                caption={hero?.caption ?? undefined}
                stats={stats}
                actions={
                    auth.user ? (
                        <Button
                            asChild
                            size="lg"
                            className="h-12 px-6 text-base"
                        >
                            {/* El panel del competidor son sus compras (1.16). */}
                            <Link href={dashboard()}>
                                {auth.roles.some((role) => role !== 'athlete')
                                    ? 'Ir a mi panel'
                                    : 'Ver mis compras'}
                            </Link>
                        </Button>
                    ) : (
                        <>
                            <Button
                                asChild
                                size="lg"
                                className="h-12 px-6 text-base"
                            >
                                <a href="#eventos">Busco mis fotos</a>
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

            <EventsSection events={events} />

            <HowItWorks
                image={how?.image}
                bib={how?.bib}
                bibBox={how?.bibBox}
                photoPrice={photoPrice}
            />

            {moments.length > 0 && <MomentsSection moments={moments} />}

            <PhotographerCta />
        </>
    );
}
