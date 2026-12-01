import { Form, Link } from '@inertiajs/react';
import {
    Check,
    ChevronLeft,
    Maximize2,
    Merge,
    RotateCcw,
    Search,
    Split,
    UserRound,
    Users,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { useState } from 'react';
import { BibPhotoZoom } from '@/components/bib-photo-zoom';
import type { BibRoutes } from '@/components/bib-review';
import { FrameCorners } from '@/components/brand/frame-corners';
import { EmptyState } from '@/components/empty-state';
import InputError from '@/components/input-error';
import { FaceCrop } from '@/components/photo/face-crop';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatBib } from '@/lib/bib';
import { formatCameraTime, formatDateTime } from '@/lib/format';
import { cn } from '@/lib/utils';
import type {
    BibPeopleProps,
    FaceCropView,
    PersonFace,
    PersonFacesProps,
    PersonSummary,
} from '@/types/bibs';

/**
 * «Buscar persona por dorsal» (1.37): lleva a «Personas del dorsal». Va en la
 * revisión de dorsales y en la misma página de personas.
 */
export function BibPeopleSearch({
    eventId,
    routes,
    bib = null,
    bibDigits,
}: {
    eventId: number;
    routes: BibRoutes;
    bib?: string | null;
    bibDigits: number | null;
}) {
    return (
        <Form
            {...routes.people.index.form(eventId)}
            className="flex max-w-md flex-col gap-2"
        >
            <Label htmlFor="people-bib">Buscar persona por dorsal</Label>
            <div className="flex gap-2">
                <Input
                    key={bib ?? ''}
                    id="people-bib"
                    name="bib"
                    inputMode="numeric"
                    autoComplete="off"
                    enterKeyHint="search"
                    maxLength={20}
                    defaultValue={bib ? formatBib(bib, bibDigits) : ''}
                    placeholder="Dorsal"
                    className="h-11 font-mono tabular-nums sm:h-9"
                />
                <Button variant="secondary" className="h-11 sm:h-9">
                    <Search aria-hidden />
                    Buscar
                </Button>
            </div>
        </Form>
    );
}

/**
 * «Personas del dorsal» (1.37): las personas que tienen el dorsal, para abrir
 * sus caras, y elegir varias que son la misma para unirlas.
 */
export function BibPeople({
    props,
    routes,
}: {
    props: BibPeopleProps;
    routes: BibRoutes;
}) {
    const { event, bib, people } = props;
    const [selected, setSelected] = useState<Set<number>>(() => new Set());
    const [confirming, setConfirming] = useState(false);

    const toggle = (id: number) =>
        setSelected((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    return (
        <div className="grid gap-6 pb-24">
            <BackToReview eventId={event.id} routes={routes} />
            <BibPeopleSearch
                eventId={event.id}
                routes={routes}
                bib={bib}
                bibDigits={event.bibDigits}
            />

            {bib === null ? (
                <p className="max-w-prose text-sm text-muted-foreground">
                    Escribe un dorsal para ver las personas que lo tienen: leído
                    sobre su cara, asignado a mano o dado por la cara. Abre una
                    para ver todas sus caras y separar las que no son.
                </p>
            ) : people.length === 0 ? (
                <EmptyState
                    icon={Users}
                    title={`Ninguna persona con el dorsal ${formatBib(bib, event.bibDigits)}`}
                    description="Puede que sus fotos no tengan caras, o que el dorsal no se haya leído sobre ninguna."
                />
            ) : (
                <>
                    {people.length > 1 && (
                        <p className="max-w-prose text-sm text-muted-foreground">
                            Si varias son la misma persona (por ejemplo, las que
                            separaste en varias veces), márcalas y únelas.
                        </p>
                    )}
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {people.map((person) => (
                            <li
                                key={person.id}
                                className="flex items-stretch gap-2"
                            >
                                {people.length > 1 && (
                                    <label className="flex min-w-11 cursor-pointer items-center justify-center rounded-lg border bg-card px-2">
                                        <Checkbox
                                            checked={selected.has(person.id)}
                                            onCheckedChange={() =>
                                                toggle(person.id)
                                            }
                                            aria-label="Elegir para unir"
                                        />
                                    </label>
                                )}
                                <div className="min-w-0 flex-1">
                                    <PersonCard
                                        person={person}
                                        eventId={event.id}
                                        routes={routes}
                                        bibDigits={event.bibDigits}
                                    />
                                </div>
                            </li>
                        ))}
                    </ul>
                </>
            )}

            {selected.size > 0 && (
                <div className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] backdrop-blur">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
                        <p className="text-sm">
                            <span className="text-figure">{selected.size}</span>{' '}
                            {selected.size === 1
                                ? 'persona elegida: elige otra'
                                : 'personas elegidas'}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setSelected(new Set())}
                                className="h-11 sm:h-9"
                            >
                                Quitar selección
                            </Button>
                            <Button
                                type="button"
                                disabled={selected.size < 2}
                                onClick={() => setConfirming(true)}
                                className="h-11 sm:h-9"
                            >
                                <Merge aria-hidden />
                                Unir
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>
                        {`¿Unir estas ${selected.size} personas?`}
                    </DialogTitle>
                    <DialogDescription>
                        Quedan como una sola, con todas sus caras: la que
                        alguien ya compró o, si ninguna, la que tiene más caras.
                        Si alguna tiene un dorsal asignado a mano, se lo queda.
                        Después puedes separar las caras que no sean.
                    </DialogDescription>
                    <Form
                        {...routes.people.merge.form(event.id)}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {[...selected].map((id) => (
                                    <input
                                        key={id}
                                        type="hidden"
                                        name="people[]"
                                        value={id}
                                    />
                                ))}
                                <InputError message={errors.people} />
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-11 sm:h-9"
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        Unir
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/**
 * «Caras de la persona» (1.37): todas sus caras en el orden de las fotos,
 * para elegir las que no son y separarlas como otra persona.
 */
export function PersonFaces({
    props,
    routes,
}: {
    props: PersonFacesProps;
    routes: BibRoutes;
}) {
    const { event, person, splits, faces, pagination } = props;
    const [selected, setSelected] = useState<Set<number>>(() => new Set());
    const [confirming, setConfirming] = useState(false);
    const bib = person.bib ? formatBib(person.bib, event.bibDigits) : null;

    const toggle = (id: number) =>
        setSelected((current) => {
            const next = new Set(current);

            if (next.has(id)) {
                next.delete(id);
            } else {
                next.add(id);
            }

            return next;
        });

    return (
        <div className="grid gap-6 pb-24">
            <BackToReview eventId={event.id} routes={routes} />

            <section className="grid gap-2">
                <p className="text-figure text-2xl font-medium">
                    {bib ?? 'Sin dorsal'}
                </p>
                <p className="text-sm text-muted-foreground">
                    {person.bib
                        ? person.assigned
                            ? 'Dorsal asignado a mano'
                            : 'Dorsal dado por la cara'
                        : 'La cara no le dio ningún dorsal'}
                    {' · '}
                    <span className="text-figure">{person.faceCount}</span>{' '}
                    {person.faceCount === 1 ? 'cara' : 'caras'}
                    {bib && (
                        <>
                            {` · el ${bib} se leyó sobre `}
                            <span className="text-figure">
                                {person.readCount}
                            </span>
                        </>
                    )}
                </p>
                <p className="max-w-prose text-sm text-muted-foreground">
                    Toca las caras que no son de esta persona y sepáralas: pasan
                    a ser otra persona. Las que tienen{' '}
                    {bib ? `el ${bib}` : 'su dorsal'} leído encima casi siempre
                    son de quien lo lleva.
                </p>
            </section>

            <PersonBibAssign props={props} routes={routes} />

            {person.origin && (
                <OriginNotice
                    props={props}
                    origin={person.origin}
                    routes={routes}
                />
            )}

            {splits.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="font-medium">Separadas de esta persona</h2>
                    <ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                        {splits.map((split) => (
                            <li key={split.id}>
                                <PersonCard
                                    person={split}
                                    eventId={event.id}
                                    routes={routes}
                                    bibDigits={event.bibDigits}
                                />
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {faces.length === 0 ? (
                <EmptyState
                    icon={UserRound}
                    title="Esta persona no tiene caras en fotos listas"
                    description="Puede que sus fotos estén ocultas o que todavía se estén procesando."
                />
            ) : (
                <ul
                    aria-label="Caras de la persona"
                    className="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-6"
                >
                    {faces.map((face) => {
                        const active = selected.has(face.id);

                        return (
                            <li key={face.id} className="relative">
                                <button
                                    type="button"
                                    aria-pressed={active}
                                    aria-label={`Cara en la foto ${face.photoName}`}
                                    onClick={() => toggle(face.id)}
                                    className={cn(
                                        'relative grid w-full gap-1 rounded-lg border bg-card p-1 text-left transition-colors duration-(--motion-instant) focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                                        active
                                            ? 'border-destructive ring-2 ring-destructive'
                                            : 'hover:border-foreground/40',
                                    )}
                                >
                                    <FaceCrop
                                        src={face.imageUrl}
                                        bbox={face.bbox}
                                        width={face.width}
                                        height={face.height}
                                        square
                                        className={cn(
                                            'w-full',
                                            active && 'opacity-70',
                                        )}
                                    />
                                    {active && (
                                        <span
                                            aria-hidden
                                            className="absolute top-2 right-2 flex size-6 items-center justify-center rounded-full bg-destructive text-white"
                                        >
                                            <Check className="size-4" />
                                        </span>
                                    )}
                                    <span className="flex min-h-5 flex-wrap items-center gap-1 px-0.5">
                                        {face.readBibs.map((number) => (
                                            <Badge
                                                key={number}
                                                variant={
                                                    number === person.bib
                                                        ? 'default'
                                                        : 'outline'
                                                }
                                                className="px-1.5 py-0 text-figure text-xs"
                                            >
                                                {formatBib(
                                                    number,
                                                    event.bibDigits,
                                                )}
                                            </Badge>
                                        ))}
                                        <span className="truncate text-figure text-xs text-muted-foreground">
                                            {formatCameraTime(
                                                face.takenAt,
                                                false,
                                            ) ?? face.photoName}
                                        </span>
                                    </span>
                                </button>
                                <FaceZoom face={face} />
                            </li>
                        );
                    })}
                </ul>
            )}

            {pagination.lastPage > 1 && (
                <nav
                    aria-label="Páginas"
                    className="flex flex-wrap items-center justify-between gap-3"
                >
                    <p className="text-sm text-muted-foreground">
                        Caras{' '}
                        <span className="text-figure">
                            {pagination.from}–{pagination.to}
                        </span>{' '}
                        de{' '}
                        <span className="text-figure">{pagination.total}</span>.
                        Lo elegido se mantiene al cambiar de página.
                    </p>
                    <div className="flex gap-2">
                        <PageLink href={pagination.prevUrl}>Anterior</PageLink>
                        <PageLink href={pagination.nextUrl}>Siguiente</PageLink>
                    </div>
                </nav>
            )}

            {selected.size > 0 && (
                <div className="fixed inset-x-0 bottom-0 z-40 border-t bg-background/95 px-4 pt-3 pb-[calc(0.75rem+env(safe-area-inset-bottom,0px))] backdrop-blur">
                    <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-2">
                        <p className="text-sm">
                            <span className="text-figure">{selected.size}</span>{' '}
                            {selected.size === 1
                                ? 'cara elegida'
                                : 'caras elegidas'}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                variant="ghost"
                                onClick={() => setSelected(new Set())}
                                className="h-11 sm:h-9"
                            >
                                Quitar selección
                            </Button>
                            <Button
                                type="button"
                                variant="destructive"
                                onClick={() => setConfirming(true)}
                                className="h-11 sm:h-9"
                            >
                                <Split aria-hidden />
                                Separar
                            </Button>
                        </div>
                    </div>
                </div>
            )}

            <Dialog open={confirming} onOpenChange={setConfirming}>
                <DialogContent>
                    <DialogTitle>
                        {selected.size === 1
                            ? '¿Separar esta cara?'
                            : `¿Separar estas ${selected.size} caras?`}
                    </DialogTitle>
                    <DialogDescription>
                        Pasan a ser otra persona, sin dorsal. Si sobre ellas se
                        leyó otro número, la cara se lo da. Lo que alguien ya
                        compró no cambia. Puedes volver a unirlas desde la
                        persona nueva.
                    </DialogDescription>
                    <Form
                        {...routes.people.split.store.form([
                            event.id,
                            person.id,
                        ])}
                        options={{ preserveScroll: true }}
                        onSuccess={() => {
                            setConfirming(false);
                            setSelected(new Set());
                        }}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                {[...selected].map((id) => (
                                    <input
                                        key={id}
                                        type="hidden"
                                        name="faces[]"
                                        value={id}
                                    />
                                ))}
                                <InputError message={errors.faces} />
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-11 sm:h-9"
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        variant="destructive"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        Separar
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </div>
    );
}

/**
 * La foto entera de una cara, ampliada con lupa (BibPhotoZoom) sobre la
 * versión para OCR, con la cara marcada: para leer su dorsal sin ir a la
 * página del evento. Va aparte del botón que elige la cara.
 */
function FaceZoom({ face }: { face: PersonFace }) {
    const ratio = face.width && face.height ? face.width / face.height : 3 / 2;

    return (
        <Dialog>
            <DialogTrigger asChild>
                <button
                    type="button"
                    aria-label={`Ampliar la foto ${face.photoName}`}
                    className="absolute top-2 left-2 flex size-9 items-center justify-center rounded-md bg-graphite-950/70 text-paper outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <Maximize2 aria-hidden className="size-4" />
                </button>
            </DialogTrigger>
            <DialogContent
                className="max-w-none gap-3 p-3 sm:max-w-none"
                // La foto entra entera: hasta el 70 % del alto de la pantalla.
                style={{ width: `min(96vw, calc(70vh * ${ratio} + 1.5rem))` }}
            >
                <DialogTitle className="text-figure text-sm">
                    {face.photoName}
                </DialogTitle>
                <DialogDescription className="sr-only">
                    Foto ampliada sin marca de agua, con la cara marcada, para
                    leer su dorsal.
                </DialogDescription>
                <BibPhotoZoom
                    src={face.imageUrl}
                    alt={`Foto ${face.photoName} ampliada`}
                    ratio={ratio}
                >
                    {(scale) => (
                        <FrameCorners
                            size={8 / scale}
                            stroke={2 / scale}
                            className="pointer-events-none absolute [&_span]:border-paper"
                            style={{
                                left: `${face.bbox.left * 100}%`,
                                top: `${face.bbox.top * 100}%`,
                                width: `${face.bbox.width * 100}%`,
                                height: `${face.bbox.height * 100}%`,
                            }}
                        />
                    )}
                </BibPhotoZoom>
            </DialogContent>
        </Dialog>
    );
}

/**
 * Asignarle su dorsal a mano a la persona (1.35) desde sus caras (1.37), sin
 * buscar una de sus fotos en la revisión. Sirve cuando todas las caras son de
 * la misma persona pero un número ajeno quedó sobre su cara en fotos de grupo.
 */
function PersonBibAssign({
    props,
    routes,
}: {
    props: PersonFacesProps;
    routes: BibRoutes;
}) {
    const { event, person } = props;
    const args = [event.id, person.id] as [number, number];

    return (
        <section
            aria-label="Dorsal de esta persona"
            className="grid max-w-md gap-3 rounded-lg border bg-card p-3"
        >
            <Form
                {...routes.people.store.form(args)}
                errorBag="person-bib"
                options={{ preserveScroll: true }}
                className="grid gap-2"
            >
                {({ processing, errors }) => (
                    <>
                        <Label htmlFor="person-bib">
                            {person.assigned
                                ? 'Dorsal asignado a mano'
                                : 'Asignarle su dorsal'}
                        </Label>
                        <p
                            id="person-bib-hint"
                            className="text-sm text-muted-foreground"
                        >
                            Si todas las caras son de esta persona, no hay que
                            separar: escribe su dorsal. Manda en todas sus fotos
                            y las lecturas de ese número sobre la cara de otra
                            persona se descartan.
                        </p>
                        <div className="flex gap-2">
                            <Input
                                key={person.bib ?? ''}
                                id="person-bib"
                                name="bib_number"
                                inputMode="numeric"
                                autoComplete="off"
                                enterKeyHint="done"
                                maxLength={20}
                                defaultValue={
                                    person.bib
                                        ? formatBib(person.bib, event.bibDigits)
                                        : ''
                                }
                                placeholder="Dorsal"
                                aria-invalid={
                                    errors.bib_number ? true : undefined
                                }
                                aria-describedby={
                                    errors.bib_number
                                        ? 'person-bib-error'
                                        : 'person-bib-hint'
                                }
                                className="h-11 font-mono tabular-nums sm:h-9"
                            />
                            <Button
                                type="submit"
                                disabled={processing}
                                className="h-11 sm:h-9"
                            >
                                Asignar
                            </Button>
                        </div>
                        <InputError
                            id="person-bib-error"
                            message={errors.bib_number}
                        />
                    </>
                )}
            </Form>
            {person.assigned && (
                <Form
                    {...routes.people.destroy.form(args)}
                    options={{ preserveScroll: true }}
                >
                    {({ processing }) => (
                        <Button
                            variant="ghost"
                            disabled={processing}
                            className="h-11 sm:h-9"
                        >
                            <RotateCcw aria-hidden />
                            Quitar dorsal asignado
                        </Button>
                    )}
                </Form>
            )}
        </section>
    );
}

/**
 * La persona se separó de otra: cuándo, quién, de cuál y «Volver a unir».
 */
function OriginNotice({
    props,
    origin,
    routes,
}: {
    props: PersonFacesProps;
    origin: PersonSummary;
    routes: BibRoutes;
}) {
    const { event, person } = props;
    const [open, setOpen] = useState(false);

    return (
        <section className="grid gap-3 rounded-lg border bg-muted/40 p-3">
            <p className="text-sm">
                Se separó de otra persona
                {person.splitBy && ` · por ${person.splitBy}`}
                {person.splitAt && ` · ${formatDateTime(person.splitAt)}`}
            </p>
            <PersonCard
                person={origin}
                eventId={event.id}
                routes={routes}
                bibDigits={event.bibDigits}
            />
            <Button
                type="button"
                variant="outline"
                onClick={() => setOpen(true)}
                className="h-11 justify-self-start sm:h-9"
            >
                Volver a unir
            </Button>

            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogTitle>¿Volver a unir estas caras?</DialogTitle>
                    <DialogDescription>
                        Todas las caras de esta persona vuelven a la persona de
                        la que se separó, y esta deja de existir. Si le
                        asignaste un dorsal, se pierde: manda el de la otra.
                    </DialogDescription>
                    <Form
                        {...routes.people.split.destroy.form([
                            event.id,
                            person.id,
                        ])}
                        className="grid gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <InputError message={errors.join} />
                                <DialogFooter>
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="h-11 sm:h-9"
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="h-11 sm:h-9"
                                    >
                                        Volver a unir
                                    </Button>
                                </DialogFooter>
                            </>
                        )}
                    </Form>
                </DialogContent>
            </Dialog>
        </section>
    );
}

/**
 * Una persona con su cara, su dorsal y cuántas caras tiene; lleva a sus caras.
 */
function PersonCard({
    person,
    eventId,
    routes,
    bibDigits,
}: {
    person: PersonSummary;
    eventId: number;
    routes: BibRoutes;
    bibDigits: number | null;
}) {
    const readBib = person.readBib
        ? formatBib(person.readBib, bibDigits)
        : null;

    return (
        <Link
            href={routes.people.show([eventId, person.id])}
            className="flex items-center gap-3 rounded-lg border bg-card p-3 transition-colors duration-(--motion-instant) hover:border-foreground/40"
        >
            <PersonThumb face={person.face} />
            <span className="grid min-w-0 gap-0.5">
                <span className="text-figure text-base font-medium">
                    {person.bib
                        ? formatBib(person.bib, bibDigits)
                        : 'Sin dorsal'}
                    {person.assigned && (
                        <span className="ml-2 text-xs font-normal text-muted-foreground">
                            asignado a mano
                        </span>
                    )}
                </span>
                <span className="text-sm text-muted-foreground">
                    <span className="text-figure">{person.faceCount}</span>{' '}
                    {person.faceCount === 1 ? 'cara' : 'caras'}
                    {readBib && (
                        <>
                            {` · el ${readBib} se leyó sobre `}
                            <span className="text-figure">
                                {person.readCount}
                            </span>
                        </>
                    )}
                </span>
            </span>
        </Link>
    );
}

function PersonThumb({ face }: { face: FaceCropView | null }) {
    if (face === null) {
        return (
            <span
                aria-hidden
                className="flex size-16 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground"
            >
                <UserRound className="size-6" />
            </span>
        );
    }

    return (
        <FaceCrop
            src={face.imageUrl}
            bbox={face.bbox}
            width={face.width}
            height={face.height}
            square
            className="size-16"
        />
    );
}

function BackToReview({
    eventId,
    routes,
}: {
    eventId: number;
    routes: BibRoutes;
}) {
    return (
        <Link
            href={routes.index(eventId)}
            className="inline-flex min-h-11 items-center gap-1 self-start text-sm text-muted-foreground underline-offset-4 hover:text-foreground hover:underline sm:min-h-9"
        >
            <ChevronLeft aria-hidden className="size-4" />
            Volver a la revisión de dorsales
        </Link>
    );
}

function PageLink({
    href,
    children,
}: {
    href: string | null;
    children: ReactNode;
}) {
    if (href === null) {
        return (
            <Button variant="outline" disabled className="h-11 sm:h-9">
                {children}
            </Button>
        );
    }

    return (
        <Button asChild variant="outline" className="h-11 sm:h-9">
            {/* Con el estado: lo elegido sigue elegido en la otra página. */}
            <Link href={href} preserveState>
                {children}
            </Link>
        </Button>
    );
}
