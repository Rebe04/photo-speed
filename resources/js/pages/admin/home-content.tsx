import { Form, Head, router, usePoll } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    Crop,
    ImageIcon,
    ScanLine,
    Trash2,
    Upload,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { ChangeEvent, ReactNode } from 'react';
import HomeContentController from '@/actions/App/Http/Controllers/Admin/HomeContentController';
import { FrameCorners } from '@/components/brand/frame-corners';
import { defaultCropBox, ImageCropper } from '@/components/image-cropper';
import type { CropBox } from '@/components/image-cropper';
import InputError from '@/components/input-error';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { postJson, putFile, validationMessage } from '@/lib/direct-upload';
import type { UploadTarget } from '@/lib/direct-upload';
import { cn } from '@/lib/utils';
import type { Picture } from '@/types/media';

type Section = 'hero' | 'how' | 'moment';

type HomeImage = {
    id: number;
    section: Section;
    status: 'processing' | 'ready' | 'failed';
    /** Las versiones públicas, ya recortadas; null mientras no hay. */
    picture: Picture | null;
    /** El original privado (URL temporal) para recortarlo. */
    original: { url: string; width: number; height: number } | null;
    /** Ancho / alto del bloque; null en «Instantes» (no se recorta). */
    aspect: number | null;
    crop: CropBox | null;
    alt: string | null;
    creditAuthor: string | null;
    sport: string | null;
    caption: string | null;
    exposure: string | null;
    bib: string | null;
    bibBox: CropBox | null;
    /** Tiene lo que exige el inicio para mostrarla. */
    publishable: boolean;
};

type Single = {
    image: HomeImage | null;
    /** El inicio sigue con una foto anterior mientras esta no está lista. */
    showsPrevious: boolean;
};

type Limits = {
    mimeTypes: string[];
    maxBytes: number;
    minWidth: number;
    minCroppedWidth: number;
    maxMoments: number;
};

type HomeContentProps = {
    hero: Single;
    how: Single;
    moments: HomeImage[];
    limits: Limits;
};

const fieldClass = 'h-11 sm:h-9';

/**
 * Gestor de contenidos del inicio (HomeContentController, 1.24): las fotos
 * del hero, «Así de rápido» e «Instantes», con su recorte y su crédito.
 */
export default function HomeContent({
    hero,
    how,
    moments,
    limits,
}: HomeContentProps) {
    const processing = [hero.image, how.image, ...moments].some(
        (image) => image?.status === 'processing',
    );

    // Mientras la cola procesa una foto, se consulta solo el contenido.
    const { start, stop } = usePoll(
        2500,
        { only: ['hero', 'how', 'moments'] },
        { autoStart: false },
    );

    useEffect(() => {
        if (processing) {
            start();
        } else {
            stop();
        }

        return stop;
    }, [processing, start, stop]);

    return (
        <>
            <Head title="Inicio" />

            <div className="flex w-full max-w-3xl flex-col gap-10 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Inicio
                    </h1>
                    <p className="text-muted-foreground">
                        Las fotos de la página principal. Cada una lleva su
                        descripción y el nombre de quien la tomó. Un bloque sin
                        foto usa la de respaldo.
                    </p>
                </div>

                <SingleSection
                    section="hero"
                    title="Foto principal"
                    description="La foto grande de arriba. Se muestra vertical: completa en 2:3 en el computador y en 4:5 en el celular, desde el centro. Si la subes horizontal, la recortas aquí."
                    single={hero}
                    limits={limits}
                    previewClass="aspect-[2/3] max-w-xs"
                />

                <SingleSection
                    section="how"
                    title="Así de rápido"
                    description="La foto del ejemplo de búsqueda. Se muestra cuadrada (1:1), con el dorsal que se lee o, si no tiene, encontrada con un selfie."
                    single={how}
                    limits={limits}
                    previewClass="aspect-square max-w-sm"
                />

                <MomentsSection moments={moments} limits={limits} />
            </div>
        </>
    );
}

function SectionHeader({
    title,
    description,
    action,
}: {
    title: string;
    description: string;
    action?: ReactNode;
}) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-3">
            <div className="grid gap-1">
                <h2 className="font-display text-xl font-semibold">{title}</h2>
                <p className="max-w-xl text-sm text-muted-foreground">
                    {description}
                </p>
            </div>
            {action}
        </div>
    );
}

async function imageWidth(file: File): Promise<number | null> {
    try {
        const bitmap = await createImageBitmap(file);
        const { width } = bitmap;
        bitmap.close();

        return width;
    } catch {
        return null;
    }
}

/**
 * Sube una foto como la portada del evento: URL prefirmada, subida directa
 * a Spaces y confirmación; la cola la procesa (ProcessHomeImage). Antes
 * revisa tipo, peso y ancho para no hacer esperar por un archivo que no sirve.
 */
function UploadButton({
    section,
    limits,
    label,
    disabled = false,
}: {
    section: Section;
    limits: Limits;
    label: string;
    disabled?: boolean;
}) {
    const input = useRef<HTMLInputElement>(null);
    const [progress, setProgress] = useState<number | null>(null);
    const [error, setError] = useState<string | null>(null);
    const megabytes = limits.maxBytes / 1024 / 1024;

    async function upload(file: File) {
        setError(null);

        if (!limits.mimeTypes.includes(file.type)) {
            setError('La foto tiene que ser JPG, PNG o WebP.');

            return;
        }

        if (file.size > limits.maxBytes) {
            setError(`La foto puede pesar hasta ${megabytes} MB.`);

            return;
        }

        const width = await imageWidth(file);

        if (width !== null && width < limits.minWidth) {
            setError(
                `La foto es muy pequeña (${width} px de ancho). Usa una de al menos ${limits.minWidth.toLocaleString('es-CO')} px.`,
            );

            return;
        }

        setProgress(0);

        try {
            const target = await postJson<UploadTarget>(
                HomeContentController.uploadUrl.url(),
                { content_type: file.type, size: file.size },
            );

            await putFile(target, file, setProgress);

            router.post(
                HomeContentController.store.url(),
                { section, path: target.path },
                {
                    preserveScroll: true,
                    onError: (errors) =>
                        setError(
                            errors.photo ??
                                errors.path ??
                                errors.section ??
                                null,
                        ),
                    onFinish: () => setProgress(null),
                },
            );
        } catch (exception) {
            setProgress(null);
            setError(
                validationMessage(exception) ??
                    'No pudimos subir la foto. Revisa tu conexión e inténtalo de nuevo.',
            );
        }
    }

    function onChange(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (file) {
            void upload(file);
        }
    }

    return (
        <div className="grid gap-2">
            <input
                ref={input}
                type="file"
                accept={limits.mimeTypes.join(',')}
                className="sr-only"
                tabIndex={-1}
                aria-hidden
                onChange={onChange}
            />
            <Button
                type="button"
                variant="outline"
                disabled={disabled || progress !== null}
                onClick={() => input.current?.click()}
                className={fieldClass}
            >
                {progress !== null ? <Spinner /> : <Upload aria-hidden />}
                {progress !== null ? (
                    <>
                        Subiendo…{' '}
                        <span className="font-mono tabular-nums">
                            {progress} %
                        </span>
                    </>
                ) : (
                    label
                )}
            </Button>
            <InputError message={error ?? undefined} />
        </div>
    );
}

/** La foto con sus estados: sin foto, procesando, con error o lista. */
function Preview({
    image,
    className,
    sizes,
}: {
    image: HomeImage | null;
    className?: string;
    sizes: string;
}) {
    return (
        <div
            className={cn(
                'relative w-full overflow-hidden rounded-lg border bg-muted',
                className,
            )}
        >
            {image?.picture ? (
                <ResponsiveImage
                    picture={image.picture}
                    sizes={sizes}
                    className="size-full object-cover"
                />
            ) : (
                <div className="flex size-full min-h-40 flex-col items-center justify-center gap-3 text-muted-foreground">
                    <FrameCorners
                        size={8}
                        className="flex size-12 items-center justify-center [&_span]:border-muted-foreground/60"
                    >
                        <ImageIcon aria-hidden className="size-5" />
                    </FrameCorners>
                    <p className="text-sm">Todavía no hay foto</p>
                </div>
            )}

            {image?.status === 'processing' && (
                <div
                    role="status"
                    className="dark absolute inset-0 flex flex-col items-center justify-center gap-3 bg-background/80 text-foreground"
                >
                    <Spinner />
                    <p className="text-sm">Procesando la foto…</p>
                </div>
            )}

            {image?.bibBox && image.picture && (
                <div
                    aria-hidden
                    className="absolute rounded-sm border-2 border-primary"
                    style={{
                        left: `${image.bibBox[0] * 100}%`,
                        top: `${image.bibBox[1] * 100}%`,
                        width: `${image.bibBox[2] * 100}%`,
                        height: `${image.bibBox[3] * 100}%`,
                    }}
                />
            )}
        </div>
    );
}

function Notices({
    image,
    showsPrevious,
    limits,
}: {
    image: HomeImage;
    showsPrevious: boolean;
    limits: Limits;
}) {
    return (
        <>
            {image.status === 'failed' && (
                <StatusNotice tone="error" title="No pudimos procesar la foto">
                    Usa una foto JPG, PNG o WebP de al menos{' '}
                    {limits.minWidth.toLocaleString('es-CO')} px de ancho. Si la
                    recortaste, el recorte tiene que medir al menos{' '}
                    {limits.minCroppedWidth.toLocaleString('es-CO')} px.
                </StatusNotice>
            )}
            {image.status === 'ready' && !image.publishable && (
                <StatusNotice
                    tone="warning"
                    title="Todavía no sale en el inicio"
                >
                    Le falta la descripción o el autor.
                </StatusNotice>
            )}
            {showsPrevious && (
                <StatusNotice
                    tone="warning"
                    title="El inicio muestra la anterior"
                >
                    Hasta que esta quede lista y tenga sus datos, el inicio
                    sigue con la foto anterior.
                </StatusNotice>
            )}
        </>
    );
}

/** Recortar el original con la proporción del bloque. */
function CropDialog({
    image,
    limits,
    open,
    onOpenChange,
}: {
    image: HomeImage;
    limits: Limits;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const { original, aspect } = image;
    const [box, setBox] = useState<CropBox | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [saving, setSaving] = useState(false);

    if (!original || aspect === null) {
        return null;
    }

    const current =
        box ??
        image.crop ??
        defaultCropBox(aspect, original.width, original.height);
    const croppedWidth = Math.round(current[2] * original.width);
    const tooSmall = croppedWidth < limits.minCroppedWidth;

    function save() {
        setSaving(true);
        setError(null);
        router.put(
            HomeContentController.crop.url(image.id),
            { crop: current },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setBox(null);
                    onOpenChange(false);
                },
                onError: (errors) => setError(errors.crop ?? null),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setBox(null);
                setError(null);
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>Recortar la foto</DialogTitle>
                <DialogDescription>
                    Mueve el recuadro y cambia su tamaño desde las esquinas. La
                    proporción queda fija.
                </DialogDescription>

                <ImageCropper
                    src={original.url}
                    alt={image.alt ?? 'Foto original'}
                    value={current}
                    onChange={setBox}
                    aspect={aspect}
                />

                <p className="text-sm text-muted-foreground">
                    El recorte mide{' '}
                    <span className="font-mono tabular-nums">
                        {croppedWidth.toLocaleString('es-CO')} px
                    </span>{' '}
                    de ancho.
                    {tooSmall &&
                        ` Tiene que medir al menos ${limits.minCroppedWidth.toLocaleString('es-CO')} px.`}
                </p>
                {image.section === 'how' && image.bibBox && (
                    <p className="text-sm text-muted-foreground">
                        Al recortar se borra el recuadro: lo marcas de nuevo
                        sobre la foto recortada.
                    </p>
                )}
                <InputError message={error ?? undefined} />

                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="outline" className={fieldClass}>
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        onClick={save}
                        disabled={saving || tooSmall}
                        className={fieldClass}
                    >
                        {saving && <Spinner />}
                        Guardar recorte
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Marcar el recuadro del dorsal sobre la foto ya recortada. */
function BibBoxDialog({
    image,
    value,
    onChange,
    open,
    onOpenChange,
}: {
    image: HomeImage;
    value: CropBox | null;
    onChange: (box: CropBox | null) => void;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [box, setBox] = useState<CropBox | null>(value);

    if (!image.picture) {
        return null;
    }

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setBox(value);
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>Marcar el dorsal o la cara</DialogTitle>
                <DialogDescription>
                    Arrastra sobre la foto para dibujar un recuadro alrededor
                    del número o, si la foto no tiene dorsal, de la cara. En el
                    inicio, los corchetes se cierran sobre él.
                </DialogDescription>

                <ImageCropper
                    src={image.picture.src}
                    alt={image.picture.alt}
                    value={box}
                    onChange={setBox}
                />

                <DialogFooter>
                    {value && (
                        <Button
                            variant="outline"
                            className={cn(fieldClass, 'sm:mr-auto')}
                            onClick={() => {
                                onChange(null);
                                onOpenChange(false);
                            }}
                        >
                            Quitar recuadro
                        </Button>
                    )}
                    <DialogClose asChild>
                        <Button variant="outline" className={fieldClass}>
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        disabled={!box}
                        className={fieldClass}
                        onClick={() => {
                            onChange(box);
                            onOpenChange(false);
                        }}
                    >
                        Usar este recuadro
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

/** Confirmación antes de quitar una foto del inicio. */
function RemoveButton({ image }: { image: HomeImage }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                type="button"
                variant="ghost"
                className={cn(fieldClass, 'text-destructive-foreground')}
                onClick={() => setOpen(true)}
            >
                <Trash2 aria-hidden />
                Quitar
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogTitle>¿Quitar esta foto del inicio?</DialogTitle>
                    <DialogDescription>
                        Se borra con su original. Para volver a usarla tendrás
                        que subirla otra vez.
                    </DialogDescription>
                    <DialogFooter>
                        <DialogClose asChild>
                            <Button variant="outline" className={fieldClass}>
                                Cancelar
                            </Button>
                        </DialogClose>
                        <Button
                            variant="destructive"
                            className={fieldClass}
                            onClick={() =>
                                router.delete(
                                    HomeContentController.destroy.url(image.id),
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setOpen(false),
                                    },
                                )
                            }
                        >
                            Quitar la foto
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function TextField({
    id,
    name,
    label,
    defaultValue,
    error,
    hint,
    required = false,
    maxLength,
    placeholder,
    inputMode,
}: {
    id: string;
    name: string;
    label: string;
    defaultValue: string | null;
    error?: string;
    hint?: string;
    required?: boolean;
    maxLength: number;
    placeholder?: string;
    inputMode?: 'numeric';
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={name}
                defaultValue={defaultValue ?? ''}
                required={required}
                maxLength={maxLength}
                placeholder={placeholder}
                inputMode={inputMode}
                autoComplete="off"
                aria-describedby={hint ? `${id}-hint` : undefined}
                aria-invalid={error ? true : undefined}
                className={fieldClass}
            />
            {hint && (
                <p id={`${id}-hint`} className="text-sm text-muted-foreground">
                    {hint}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}

/** Descripción, autor y lo propio de cada bloque. */
function DetailsForm({ image }: { image: HomeImage }) {
    const [bibBox, setBibBox] = useState<CropBox | null>(image.bibBox);
    const [bibDialog, setBibDialog] = useState(false);
    const id = `home-image-${image.id}`;

    return (
        <Form
            {...HomeContentController.update.form(image.id)}
            options={{ preserveScroll: true }}
            className="grid gap-4"
        >
            {({ processing, errors }) => (
                <>
                    <TextField
                        id={`${id}-alt`}
                        name="alt"
                        label="Descripción"
                        defaultValue={image.alt}
                        error={errors.alt}
                        hint="Qué se ve en la foto, para quien no la puede ver."
                        required
                        maxLength={200}
                        placeholder="Corredora cruzando la meta con los brazos arriba"
                    />
                    <div
                        className={cn(
                            'grid gap-4',
                            image.section !== 'how' && 'sm:grid-cols-2',
                        )}
                    >
                        <TextField
                            id={`${id}-credit`}
                            name="credit_author"
                            label="Foto de"
                            defaultValue={image.creditAuthor}
                            error={errors.credit_author}
                            required
                            maxLength={80}
                            placeholder="Nombre del fotógrafo"
                        />
                        {image.section === 'moment' && (
                            <TextField
                                id={`${id}-sport`}
                                name="sport"
                                label="Deporte (opcional)"
                                defaultValue={image.sport}
                                error={errors.sport}
                                maxLength={40}
                                placeholder="Ciclismo"
                            />
                        )}
                    </div>

                    {image.section === 'hero' && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <TextField
                                id={`${id}-caption`}
                                name="caption"
                                label="Pie de foto (opcional)"
                                defaultValue={image.caption}
                                error={errors.caption}
                                maxLength={120}
                                placeholder="Media Maratón del Meta · 4 de octubre"
                            />
                            <TextField
                                id={`${id}-exposure`}
                                name="exposure"
                                label="Exposición (opcional)"
                                defaultValue={image.exposure}
                                error={errors.exposure}
                                hint="Sale del EXIF de la foto. Déjala vacía si no la conoces."
                                maxLength={80}
                                placeholder="f/3.5 · 1/320 s · ISO 500 · 85 mm"
                            />
                        </div>
                    )}

                    {image.section === 'how' && (
                        <div className="grid gap-3">
                            <TextField
                                id={`${id}-bib`}
                                name="bib"
                                label="Dorsal que se ve en la foto (opcional)"
                                defaultValue={image.bib}
                                error={errors.bib}
                                hint="Sin dorsal, en el inicio dice «Encontrada con un selfie»."
                                maxLength={10}
                                inputMode="numeric"
                                placeholder="2381"
                            />
                            {bibBox ? (
                                bibBox.map((value, index) => (
                                    <input
                                        key={index}
                                        type="hidden"
                                        name="bib_box[]"
                                        value={value}
                                    />
                                ))
                            ) : (
                                <input type="hidden" name="bib_box" value="" />
                            )}
                            <div className="flex flex-wrap items-center gap-3">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!image.picture}
                                    onClick={() => setBibDialog(true)}
                                    className={fieldClass}
                                >
                                    <ScanLine aria-hidden />
                                    {bibBox
                                        ? 'Cambiar el recuadro'
                                        : 'Marcar el dorsal o la cara'}
                                </Button>
                                <p className="text-sm text-muted-foreground">
                                    {JSON.stringify(bibBox) !==
                                    JSON.stringify(image.bibBox)
                                        ? 'Guarda los datos para aplicar el recuadro.'
                                        : 'Opcional: los corchetes se cierran sobre él.'}
                                </p>
                            </div>
                            <InputError message={errors.bib_box} />
                            <BibBoxDialog
                                image={image}
                                value={bibBox}
                                onChange={setBibBox}
                                open={bibDialog}
                                onOpenChange={setBibDialog}
                            />
                        </div>
                    )}

                    <div>
                        <Button
                            type="submit"
                            disabled={processing}
                            className={fieldClass}
                        >
                            {processing && <Spinner />}
                            Guardar datos
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}

/** El hero o «Así de rápido»: una foto, con su recorte. */
function SingleSection({
    section,
    title,
    description,
    single,
    limits,
    previewClass,
}: {
    section: Section;
    title: string;
    description: string;
    single: Single;
    limits: Limits;
    previewClass: string;
}) {
    const { image, showsPrevious } = single;
    const [cropping, setCropping] = useState(false);
    const busy = image?.status === 'processing';

    return (
        <section className="grid gap-5 border-t pt-8">
            <SectionHeader title={title} description={description} />

            <div className="grid gap-6 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
                <div className="grid content-start gap-3">
                    <Preview
                        image={image}
                        className={previewClass}
                        sizes="(min-width: 768px) 280px, 100vw"
                    />
                    <div className="flex flex-wrap gap-2">
                        <UploadButton
                            section={section}
                            limits={limits}
                            label={image ? 'Cambiar foto' : 'Subir foto'}
                            disabled={busy}
                        />
                        {image?.original && image.aspect !== null && (
                            <Button
                                type="button"
                                variant="outline"
                                disabled={busy}
                                onClick={() => setCropping(true)}
                                className={fieldClass}
                            >
                                <Crop aria-hidden />
                                Recortar
                            </Button>
                        )}
                        {image && !busy && <RemoveButton image={image} />}
                    </div>
                </div>

                {image ? (
                    <div className="grid content-start gap-4">
                        <Notices
                            image={image}
                            showsPrevious={showsPrevious}
                            limits={limits}
                        />
                        {/* Un recorte nuevo borra el recuadro del dorsal: el formulario se rehace. */}
                        <DetailsForm
                            key={`${image.id}-${image.crop?.join(',') ?? ''}`}
                            image={image}
                        />
                    </div>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        Sin foto aquí, el inicio usa la de respaldo.
                    </p>
                )}
            </div>

            {image && (
                <CropDialog
                    key={`${image.id}-${image.crop?.join(',') ?? ''}`}
                    image={image}
                    limits={limits}
                    open={cropping}
                    onOpenChange={setCropping}
                />
            )}
        </section>
    );
}

/** «Instantes»: hasta `maxMoments` fotos, en el orden de la lista. */
function MomentsSection({
    moments,
    limits,
}: {
    moments: HomeImage[];
    limits: Limits;
}) {
    const full = moments.length >= limits.maxMoments;

    function move(image: HomeImage, direction: 'up' | 'down') {
        router.post(
            HomeContentController.move.url(image.id),
            { direction },
            { preserveScroll: true },
        );
    }

    return (
        <section className="grid gap-5 border-t pt-8">
            <SectionHeader
                title="Instantes"
                description={`El mosaico de fotos del final. Cada foto conserva su forma. Hasta ${limits.maxMoments}, en este orden.`}
                action={
                    <div className="flex items-center gap-3">
                        <p className="font-mono text-sm text-muted-foreground tabular-nums">
                            {moments.length} de {limits.maxMoments}
                        </p>
                        <UploadButton
                            section="moment"
                            limits={limits}
                            label="Agregar foto"
                            disabled={full}
                        />
                    </div>
                }
            />

            {moments.length === 0 ? (
                <p className="text-sm text-muted-foreground">
                    Sin fotos aquí, el inicio usa las de respaldo.
                </p>
            ) : (
                <ol className="grid gap-8">
                    {moments.map((image, index) => (
                        <li
                            key={image.id}
                            className="grid gap-4 sm:grid-cols-[12rem_minmax(0,1fr)]"
                        >
                            <div className="grid content-start gap-2">
                                <Preview
                                    image={image}
                                    sizes="192px"
                                    className={
                                        image.picture
                                            ? undefined
                                            : 'aspect-[4/3]'
                                    }
                                />
                                <div className="flex flex-wrap items-center gap-1">
                                    <span className="mr-auto font-mono text-sm text-muted-foreground tabular-nums">
                                        {index + 1}
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Subir en el orden"
                                        disabled={index === 0}
                                        onClick={() => move(image, 'up')}
                                    >
                                        <ArrowUp aria-hidden />
                                    </Button>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Bajar en el orden"
                                        disabled={index === moments.length - 1}
                                        onClick={() => move(image, 'down')}
                                    >
                                        <ArrowDown aria-hidden />
                                    </Button>
                                </div>
                            </div>
                            <div className="grid content-start gap-4">
                                <Notices
                                    image={image}
                                    showsPrevious={false}
                                    limits={limits}
                                />
                                <DetailsForm key={image.id} image={image} />
                                {image.status !== 'processing' && (
                                    <div>
                                        <RemoveButton image={image} />
                                    </div>
                                )}
                            </div>
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
