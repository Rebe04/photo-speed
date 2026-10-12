import { Head, Link } from '@inertiajs/react';
import { ShoppingBag } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PurchasedEventCard } from '@/components/public/purchased-event-card';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import type { PurchasedEvent } from '@/types/purchases';

type PurchasesPageProps = {
    events: PurchasedEvent[];
};

/**
 * Mis compras (PurchaseController@index, §4.3 y §8, tarea 1.16): los
 * eventos donde la cuenta compró, del más reciente al más antiguo.
 */
export default function PurchasesPage({ events }: PurchasesPageProps) {
    return (
        <>
            <Head title="Mis compras" />

            <div className="mx-auto flex max-w-3xl flex-col gap-6 px-4 pt-6 pb-16 sm:px-6 lg:pt-10">
                <header className="flex flex-col gap-2">
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Mis compras
                    </h1>
                    {events.length > 0 && (
                        <p className="text-muted-foreground">
                            Tus fotos sin marca de agua, para descargar cuando
                            quieras.
                        </p>
                    )}
                </header>

                {events.length === 0 ? (
                    <EmptyState
                        icon={ShoppingBag}
                        title="Todavía no tienes compras"
                        description="Cuando compres fotos de un evento, aquí vas a poder descargarlas sin marca de agua."
                        actions={
                            <Button asChild className="h-11">
                                <Link href={`${home.url()}#eventos`}>
                                    Buscar mis fotos
                                </Link>
                            </Button>
                        }
                    />
                ) : (
                    <ul className="flex flex-col gap-3">
                        {events.map((event) => (
                            <li key={event.slug}>
                                <PurchasedEventCard event={event} />
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </>
    );
}
