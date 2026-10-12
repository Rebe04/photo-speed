import { Head } from '@inertiajs/react';
import { Trophy } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PhotographerFiguresList } from '@/components/sales/photographer-figures-list';
import { StatusNotice } from '@/components/status-notice';
import { formatDeadline, formatShortDate } from '@/lib/format';
import { index, ranking, show } from '@/routes/photographer/events';
import type { PhotographerFigures } from '@/types/sales';

type RankingPageProps = {
    event: { slug: string; name: string; date: string };
    /** ISO 8601; null sin reglas. */
    uploadClosesAt: string | null;
    ranking: PhotographerFigures[];
};

/**
 * Ranking del evento por fotos vendidas (GetEventRanking, tarea 1.17). Solo
 * el nombre de quien lo mira: los demás fotógrafos salen como «Fotógrafo N»,
 * y ellos ven las cifras de este igual, sin su nombre.
 */
export default function EventRanking({
    event,
    uploadClosesAt,
    ranking: rows,
}: RankingPageProps) {
    const uploadOpen =
        uploadClosesAt !== null && new Date(uploadClosesAt) > new Date();

    return (
        <>
            <Head title={`Ranking · ${event.name}`} />

            <div className="flex w-full max-w-3xl flex-col gap-6 p-4 lg:p-6">
                <header>
                    <p className="text-exif text-muted-foreground">
                        {formatShortDate(event.date)}
                    </p>
                    <h1 className="mt-1 font-display text-3xl font-bold font-stretch-semi-expanded">
                        Ranking del evento
                    </h1>
                    <p className="mt-1 text-muted-foreground">{event.name}</p>
                </header>

                <p className="text-sm text-muted-foreground">
                    Los puestos van por fotos vendidas: cada foto suelta cuenta
                    una vez y cada paquete, todas las fotos que aportó cada
                    fotógrafo. Solo ves tu nombre; los demás ven tus cifras
                    igual, sin tu nombre.
                </p>

                {uploadOpen && uploadClosesAt && (
                    <StatusNotice
                        tone="warning"
                        title="Los paquetes aún no cuentan"
                    >
                        Los paquetes vendidos se reparten al cerrar la subida,
                        el {formatDeadline(uploadClosesAt)}. Hasta entonces el
                        ranking cuenta solo las fotos sueltas.
                    </StatusNotice>
                )}

                {rows.length === 0 ? (
                    <EmptyState
                        icon={Trophy}
                        title="Todavía no hay fotógrafos"
                        description="Cuando se aprueben fotógrafos en el evento, aquí vas a ver sus puestos."
                    />
                ) : (
                    <PhotographerFiguresList rows={rows} />
                )}
            </div>
        </>
    );
}

EventRanking.layout = (props: RankingPageProps) => ({
    breadcrumbs: [
        { title: 'Eventos', href: index() },
        { title: props.event.name, href: show(props.event.slug) },
        { title: 'Ranking', href: ranking(props.event.slug) },
    ],
});
