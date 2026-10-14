import { Form, Head, Link } from '@inertiajs/react';
import { EyeOff, Search, X } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { ModeratedPhotoCard } from '@/components/photo/moderated-photo-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/photos/hidden';
import type { FinancePagination } from '@/types';
import type { ModeratedPhoto } from '@/types/media';

type HiddenPhotosProps = {
    /** El número buscado, o null. */
    search: number | null;
    /** La foto con ese número, si existe. */
    photo: ModeratedPhoto | null;
    hidden: ModeratedPhoto[];
    pagination: FinancePagination;
};

/**
 * Fotos ocultas por un reclamo (GetHiddenPhotos, tarea 1.19b): quien sale
 * en una foto, o su autor, escribe con el número que ve al ampliarla. El
 * admin la busca, la oculta con un motivo o la vuelve a mostrar.
 */
export default function HiddenPhotos({
    search,
    photo,
    hidden,
    pagination,
}: HiddenPhotosProps) {
    return (
        <>
            <Head title="Fotos ocultas" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Fotos ocultas
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Si alguien reclama por una foto (sale en ella y no
                        quiere que se venda, o es su autor y otro la subió),
                        búscala por el número que ve al ampliarla. Una foto
                        oculta no se ve en el evento ni se vende; quien ya la
                        compró la conserva.
                    </p>
                </header>

                <section className="grid gap-4">
                    <Form
                        {...index.form()}
                        className="flex max-w-md flex-col gap-2"
                    >
                        <Label htmlFor="photo-number">Número de la foto</Label>
                        <div className="flex gap-2">
                            <Input
                                // Se vacía al quitar la búsqueda.
                                key={search ?? ''}
                                id="photo-number"
                                name="foto"
                                inputMode="numeric"
                                pattern="[0-9]*"
                                autoComplete="off"
                                enterKeyHint="search"
                                maxLength={18}
                                defaultValue={search ?? ''}
                                className="h-11 sm:h-9"
                            />
                            <Button variant="secondary" className="h-11 sm:h-9">
                                <Search aria-hidden />
                                Buscar
                            </Button>
                        </div>
                        {search !== null && (
                            <Link
                                href={index()}
                                className="inline-flex min-h-11 items-center gap-1 self-start text-sm underline underline-offset-4 sm:min-h-9"
                            >
                                <X aria-hidden className="size-4" />
                                Quitar búsqueda
                            </Link>
                        )}
                    </Form>

                    {search !== null &&
                        (photo ? (
                            <ModeratedPhotoCard photo={photo} />
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                No hay ninguna foto con el número {search}.
                            </p>
                        ))}
                </section>

                <section className="grid gap-4">
                    <h2 className="text-lg font-semibold">Ocultas</h2>

                    {hidden.length === 0 ? (
                        <EmptyState
                            icon={EyeOff}
                            title="No hay fotos ocultas"
                            description="Cuando ocultes una foto por un reclamo, aparece aquí para volver a mostrarla si hace falta."
                        />
                    ) : (
                        <ul className="grid gap-3">
                            {hidden.map((item) => (
                                <li key={item.id}>
                                    <ModeratedPhotoCard photo={item} />
                                </li>
                            ))}
                        </ul>
                    )}

                    {pagination.lastPage > 1 && (
                        <nav aria-label="Páginas" className="flex gap-2">
                            {pagination.prevUrl && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <Link href={pagination.prevUrl}>
                                        Anterior
                                    </Link>
                                </Button>
                            )}
                            {pagination.nextUrl && (
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 sm:h-9"
                                >
                                    <Link href={pagination.nextUrl}>
                                        Siguiente
                                    </Link>
                                </Button>
                            )}
                        </nav>
                    )}
                </section>
            </div>
        </>
    );
}

HiddenPhotos.layout = {
    breadcrumbs: [{ title: 'Fotos ocultas', href: index() }],
};
