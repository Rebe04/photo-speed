import { Head } from '@inertiajs/react';
import { LazyMotion, MotionConfig, domMax, m } from 'motion/react';
import {
    Calendar,
    Camera,
    CircleAlert,
    CircleCheck,
    RotateCcw,
    ShoppingBag,
    TriangleAlert,
} from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import AccountTypePicker from '@/components/account-type-picker';
import { BrandLoader } from '@/components/brand/brand-loader';
import { FrameCorners } from '@/components/brand/frame-corners';
import { Logo, LogoSymbol } from '@/components/brand/logo';
import { FocusBrackets } from '@/components/motion/focus-brackets';
import { FocusReveal } from '@/components/motion/focus-reveal';
import { NumberRoll } from '@/components/motion/number-roll';
import {
    ShutterFlash,
    ShutterTransition,
} from '@/components/motion/shutter-transition';
import { SpeedReveal } from '@/components/motion/speed-reveal';
import { CoverPreview } from '@/components/cover-uploader';
import { defaultCropBox, ImageCropper } from '@/components/image-cropper';
import type { CropBox } from '@/components/image-cropper';
import { EmptyState } from '@/components/empty-state';
import { EnrollmentStatusBadge } from '@/components/enrollment-status-badge';
import { EventStatusBadge } from '@/components/event-status-badge';
import { PhotoBibCard } from '@/components/bib-review';
import { PersonFaces } from '@/components/person-faces';
import { EventTabs } from '@/components/event-tabs';
import { FeeSplit } from '@/components/fee-split';
import { BalanceFigures } from '@/components/finances/balance-figures';
import { SettlementPreviewList } from '@/components/finances/settle-dialog';
import { LedgerStateBadge } from '@/components/finances/ledger-state-badge';
import { PayoutDestination } from '@/components/finances/payout-destination';
import { SalesFigures } from '@/components/finances/sales-figures';
import { ModeratedPhotoCard } from '@/components/photo/moderated-photo-card';
import { SurplusPaymentCard } from '@/components/finances/surplus-payment-card';
import { IdentityFields } from '@/components/identity-fields';
import { OperatorDetails } from '@/components/legal/legal-contact';
import {
    LegalDocument,
    LegalLink,
    LegalSection,
} from '@/components/legal/legal-document';
import { TermsCheckbox, TermsLink } from '@/components/legal/terms-checkbox';
import { MoneyInput } from '@/components/money-input';
import { PayoutAccountSummary } from '@/components/payout-account-summary';
import { PayoutMethodPicker } from '@/components/payout-method-picker';
import { PercentInput } from '@/components/percent-input';
import { PhotoDropzone } from '@/components/photo-dropzone';
import { MyPhotoCard } from '@/components/photo/my-photo-card';
import { CartToast, useCartToast } from '@/components/public/cart-toast';
import { LinkRow } from '@/components/public/link-row';
import { PackagePrice } from '@/components/public/package-price';
import { SalesOpeningNotice } from '@/components/public/sales-opening-notice';
import { PhotoGrid } from '@/components/public/photo-grid';
import { PurchasedEventCard } from '@/components/public/purchased-event-card';
import { PurchasedPackages } from '@/components/public/purchased-packages';
import { PurchasedPhotoGrid } from '@/components/public/purchased-photo-grid';
import { PurchasedArchive } from '@/components/public/purchased-archive';
import {
    PhotoSaveHint,
    SavePhotoButton,
} from '@/components/public/save-photo-button';
import { InAppBrowserNotice } from '@/components/public/in-app-browser-notice';
import { OrderDelivery } from '@/components/sales/order-delivery';
import { LastDownloadDetail } from '@/components/sales/order-downloads';
import { PhotographerFiguresList } from '@/components/sales/photographer-figures-list';
import { SoldPhotoCard } from '@/components/sales/sold-photo-card';
import { SelfieNotice } from '@/components/public/selfie-notice';
import { CouponField } from '@/components/public/coupon-field';
import { OrderLines, RemovedLines } from '@/components/public/order-lines';
import { OrderWithdrawal } from '@/components/public/order-withdrawal';
import {
    PackageMinimumNote,
    PackageOffer,
} from '@/components/public/package-offer';
import { SponsoredOffer } from '@/components/public/sponsored-offer';
import { SponsoredBadge } from '@/components/sponsored-badge';
import { SelfiePicker } from '@/components/public/selfie-picker';
import { SelfieSearch } from '@/components/public/selfie-search';
import { BibSearchToggle } from '@/components/public/bib-search-toggle';
import { StatusNotice } from '@/components/status-notice';
import { ThemeToggle } from '@/components/theme-toggle';
import { Turnstile } from '@/components/turnstile';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { UploadFileRow } from '@/components/upload-file-row';
import { duration, ease, pulse, spring } from '@/lib/motion';
import type { UploadItem } from '@/lib/photo-upload-queue';
import { cn } from '@/lib/utils';
import legal from '@/routes/legal';
import organizerBibs from '@/routes/organizer/events/bibs';
import type { PayoutMethod } from '@/types';
import type { BibReviewPhoto, PersonFacesProps } from '@/types/bibs';
import type { EventPhoto, Picture } from '@/types/media';
import type { MyPhoto } from '@/types/photos';

type StyleguideProps = {
    demo: boolean;
    photos?: EventPhoto[];
    hero?: Picture;
    /** Ejemplos de PhotoBibCard (DemoData::bibReviewPhotos). */
    bibPhotos?: BibReviewPhoto[];
};

/** PhotoBibCard sin las fotos de la demo (php artisan demo:build). */
const fallbackBibPhotos: BibReviewPhoto[] = [
    {
        id: 1,
        name: 'DSC04812.JPG',
        photographer: 'Fotógrafo de prueba',
        takenAt: '2026-10-04T07:12:44-05:00',
        width: 3000,
        height: 2000,
        thumbUrl: null,
        zoomUrl: null,
        withoutBib: false,
        bibs: [
            {
                id: 1,
                number: '2381',
                status: 'suggested',
                source: 'ocr',
                confidence: 7420,
                bbox: null,
                reviewedBy: null,
                // Con la marca «Vendido»: alguien compró el paquete de este dorsal.
                sold: true,
            },
        ],
    },
];

/**
 * PersonFaces con seis caras recortadas de las fotos de la identificación:
 * con el dorsal de la persona leído encima, sin nada y con otro número.
 */
function personFacesExample(source: BibReviewPhoto[]): PersonFacesProps {
    const reads = [['172'], [], ['26'], ['172'], [], []];

    return {
        event: { id: 0, name: 'Demo', status: 'selling', bibDigits: 3 },
        person: {
            id: 0,
            bib: '172',
            assigned: false,
            faceCount: 6,
            readCount: 2,
            splitAt: null,
            splitBy: null,
            origin: null,
        },
        splits: [],
        faces: reads.map((readBibs, index) => {
            const photo = source[index % source.length];

            return {
                id: index + 1,
                photoName: photo.name,
                takenAt: photo.takenAt,
                bbox: { left: 0.42, top: 0.18, width: 0.1, height: 0.14 },
                width: photo.width,
                height: photo.height,
                imageUrl: photo.zoomUrl ?? '',
                readBibs,
            };
        }),
        pagination: {
            currentPage: 1,
            lastPage: 1,
            from: 1,
            to: 6,
            total: 6,
            prevUrl: null,
            nextUrl: null,
        },
    };
}

/**
 * Un ejemplo de MyPhotoCard por estado, con las fotos de la identificación
 * de dorsales: la primera identificada con sus dorsales, la segunda sin
 * identificar y la tercera lista en un evento sin dorsales (1.23); las otras
 * dos, en proceso y con error, no tienen miniatura.
 */
function myPhotoExamples(source: BibReviewPhoto[]): MyPhoto[] {
    const asMyPhoto = (
        photo: BibReviewPhoto,
        identified: boolean,
    ): MyPhoto => ({
        id: photo.id,
        name: photo.name,
        state: identified ? 'identified' : 'unidentified',
        takenAt: photo.takenAt,
        width: photo.width,
        height: photo.height,
        thumb: photo.thumbUrl
            ? { src: photo.thumbUrl, width: 400, height: 400 }
            : null,
        zoomUrl: photo.zoomUrl,
        bibs: identified
            ? photo.bibs
                  .filter((bib) => bib.status !== 'rejected')
                  .map(({ id, number, bbox }) => ({ id, number, bbox }))
            : [],
    });
    const [first, second = first] = source;
    const pending = {
        takenAt: '2026-10-04T07:31:02-05:00',
        width: null,
        height: null,
        thumb: null,
        zoomUrl: null,
        bibs: [],
    };

    return [
        asMyPhoto(first, true),
        { ...asMyPhoto(second, false), id: -1 },
        // En un evento sin dorsales (1.23): lista, sin «sin identificar».
        { ...asMyPhoto(second, false), id: -4, state: 'ready' },
        { ...pending, id: -2, name: 'DSC04907.JPG', state: 'processing' },
        { ...pending, id: -3, name: 'DSC04911.JPG', state: 'failed' },
    ];
}

const swatches = [
    ['background', 'bg-background'],
    ['foreground', 'bg-foreground'],
    ['card', 'bg-card'],
    ['muted', 'bg-muted'],
    ['muted-foreground', 'bg-muted-foreground'],
    ['border', 'bg-border'],
    ['input', 'bg-input'],
    ['primary (REC)', 'bg-primary'],
    ['success', 'bg-success'],
    ['warning', 'bg-warning'],
    ['destructive', 'bg-destructive'],
] as const;

/** Contrastes verificados (docs/BRAND.md §4.5). */
const contrasts = [
    ['foreground / background', '17,31', '17,31'],
    ['muted-foreground / background', '6,09', '6,92'],
    ['primary-foreground / primary', '5,36', '5,37'],
    ['input / background (borde)', '3,05', '3,73'],
    ['error / background', '6,29', '8,21'],
];

/** Una fila del subidor por cada estado. */
const uploadRows: UploadItem[] = (
    [
        ['queued', 0, false, null],
        ['uploading', 42, false, null],
        ['uploading', 0, true, null],
        ['confirming', 100, false, null],
        ['done', 100, false, null],
        ['failed', 0, false, 'Revisa tu conexión y reintenta.'],
    ] as const
).map(([status, progress, retrying, error], id) => ({
    id,
    name: `IMG_${4810 + id}.JPG`,
    size: 12_400_000 + id * 310_000,
    status,
    progress,
    retrying,
    error,
}));

/** Cuenta lo que se soltó o eligió, sin subir nada. */
function PhotoDropzoneDemo() {
    const [count, setCount] = useState<number | null>(null);

    return (
        <div className="mt-3 grid gap-2">
            <PhotoDropzone
                onFiles={(files) => setCount(files.length)}
                accept={['image/jpeg']}
                hint="Solo JPG, hasta 40 MB por foto."
            />
            {count !== null && (
                <p className="text-sm text-muted-foreground">
                    {count === 1 ? '1 archivo' : `${count} archivos`} (no se
                    suben)
                </p>
            )}
        </div>
    );
}

/** ImageCropper con su propio estado, como en el gestor del inicio (1.24). */
function CropperDemo({
    picture,
    aspect,
}: {
    picture: Picture;
    aspect?: number;
}) {
    const [box, setBox] = useState<CropBox | null>(
        aspect
            ? defaultCropBox(aspect, picture.width, picture.height)
            : [0.37, 0.6, 0.25, 0.2],
    );

    return (
        <div className="grid gap-2">
            <ImageCropper
                src={picture.src}
                alt={picture.alt}
                value={box}
                onChange={setBox}
                aspect={aspect}
            />
            <p className="text-exif font-mono text-muted-foreground tabular-nums">
                {box?.map((value) => value.toFixed(3)).join(' · ')}
            </p>
        </div>
    );
}

/** Portada de ejemplo para LinkRow: un degradado, sin depender de las fotos de demo. */
const SAMPLE_COVER = `data:image/svg+xml,${encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 48 48"><defs><linearGradient id="g" x2="1" y2="1"><stop offset="0" stop-color="#ff3b30"/><stop offset="1" stop-color="#1c1c1e"/></linearGradient></defs><rect width="48" height="48" fill="url(#g)"/></svg>',
)}`;

function Section({
    id,
    title,
    children,
}: {
    id: string;
    title: string;
    children: ReactNode;
}) {
    return (
        <section id={id} className="scroll-mt-20 border-t py-10">
            <h2 className="font-display text-2xl font-bold font-stretch-semi-expanded">
                {title}
            </h2>
            <div className="mt-6">{children}</div>
        </section>
    );
}

/** Tarjeta de un movimiento: muestra, cuándo usarlo y un botón para repetirlo. */
function Demo({
    title,
    usage,
    children,
    onReplay,
}: {
    title: string;
    usage: string;
    children: ReactNode;
    onReplay: () => void;
}) {
    return (
        <figure className="flex flex-col overflow-hidden rounded-lg border bg-card">
            <div className="dark relative flex min-h-56 items-center justify-center overflow-hidden bg-background p-6 text-foreground">
                {children}
            </div>
            <figcaption className="flex items-start justify-between gap-3 border-t p-4">
                <div>
                    <p className="font-medium">{title}</p>
                    <p className="mt-1 text-sm text-muted-foreground">
                        {usage}
                    </p>
                </div>
                <Button
                    variant="outline"
                    size="icon"
                    className="size-11 shrink-0"
                    aria-label={`Repetir: ${title}`}
                    onClick={onReplay}
                >
                    <RotateCcw />
                </Button>
            </figcaption>
        </figure>
    );
}

export default function Styleguide({
    photos = [],
    hero,
    bibPhotos,
}: StyleguideProps) {
    const [reduce, setReduce] = useState(false);
    const [run, setRun] = useState({
        focus: 0,
        shutter: 0,
        brackets: 0,
        speed: 0,
        pulse: 0,
    });
    const [bib, setBib] = useState('612');
    const [price, setPrice] = useState(12000);
    const [shutterOpen, setShutterOpen] = useState(true);
    const [inCart, setInCart] = useState<number[]>([]);
    const [confirmation, confirm] = useCartToast();
    const replay = (key: keyof typeof run) =>
        setRun((current) => ({ ...current, [key]: current[key] + 1 }));

    const sample = photos[0]?.image ?? hero;

    return (
        // «always» simula prefers-reduced-motion para Motion; data-reduce-motion
        // hace lo mismo con las animaciones CSS (variante motion-reduce).
        <MotionConfig reducedMotion={reduce ? 'always' : 'user'}>
            <Head title="Guía de estilo" />
            <div
                data-reduce-motion={reduce ? '' : undefined}
                className="min-h-svh bg-background text-foreground"
            >
                <header className="sticky top-0 z-40 border-b bg-background">
                    <div className="mx-auto flex h-16 max-w-6xl items-center justify-between gap-4 px-4 sm:px-6">
                        <div className="flex items-center gap-3">
                            <LogoSymbol className="size-6" />
                            <p className="font-medium">Guía de estilo</p>
                        </div>
                        <div className="flex items-center gap-2">
                            <Checkbox
                                id="reduce-motion"
                                checked={reduce}
                                onCheckedChange={(value) =>
                                    setReduce(value === true)
                                }
                            />
                            <Label htmlFor="reduce-motion" className="text-sm">
                                Simular movimiento reducido
                            </Label>
                        </div>
                    </div>
                </header>

                <main className="mx-auto max-w-6xl px-4 pb-20 sm:px-6">
                    <div className="py-10">
                        <p className="text-exif text-muted-foreground">
                            Dirección «Visor» · docs/BRAND.md
                        </p>
                        <h1 className="mt-2 font-display text-4xl font-extrabold tracking-tight uppercase font-stretch-semi-expanded sm:text-6xl">
                            El instante exacto
                        </h1>
                        <p className="mt-3 max-w-xl text-muted-foreground">
                            Tokens, componentes y movimientos de marca. El
                            interruptor de arriba simula{' '}
                            <code className="text-figure text-sm">
                                prefers-reduced-motion
                            </code>{' '}
                            en esta página: los movimientos pasan a ser solo
                            fundidos.
                        </p>
                    </div>

                    <Section id="color" title="Color">
                        <div className="grid gap-6 lg:grid-cols-2">
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Precio y porcentaje · MoneyInput,
                                    PercentInput
                                </p>
                                <div className="mt-3 grid grid-cols-2 gap-3">
                                    <MoneyInput
                                        name="demo_price"
                                        aria-label="Precio del paquete"
                                        defaultValue={45000}
                                    />
                                    <PercentInput
                                        name="demo_fee"
                                        aria-label="Comisión"
                                        defaultBps={1250}
                                    />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Reparto de una venta · FeeSplit
                                </p>
                                <FeeSplit
                                    price={45000}
                                    platformFeeBps={1500}
                                    organizerFeeBps={800}
                                    className="mt-3"
                                />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Secciones del evento · EventTabs
                                </p>
                                <div className="mt-3">
                                    <EventTabs
                                        eventId={1}
                                        current="details"
                                        status="published"
                                        rulesMissing
                                    />
                                </div>
                            </div>
                            {(['light', 'dark'] as const).map((mode) => (
                                <div
                                    key={mode}
                                    className={cn(
                                        'rounded-lg border bg-background p-4 text-foreground',
                                        mode === 'dark' && 'dark',
                                    )}
                                >
                                    <p className="text-exif text-muted-foreground">
                                        {mode === 'light'
                                            ? 'Claro (paneles)'
                                            : 'Oscuro (galerías)'}
                                    </p>
                                    <ul className="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">
                                        {swatches.map(([name, className]) => (
                                            <li key={name}>
                                                <div
                                                    className={cn(
                                                        'h-12 rounded-sm border',
                                                        className,
                                                    )}
                                                />
                                                <p className="mt-1 truncate text-xs">
                                                    {name}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                    <div className="mt-4 flex flex-col gap-2 text-sm">
                                        <p className="flex items-center gap-2 text-success-foreground">
                                            <CircleCheck className="size-4" />
                                            Pago recibido
                                        </p>
                                        <p className="flex items-center gap-2 text-warning-foreground">
                                            <TriangleAlert className="size-4" />
                                            Quedan 2 días para subir fotos
                                        </p>
                                        <p className="flex items-center gap-2 text-destructive-foreground">
                                            <CircleAlert className="size-4" />
                                            No pudimos leer el dorsal
                                        </p>
                                    </div>
                                </div>
                            ))}
                        </div>
                        <table className="mt-6 w-full text-sm">
                            <thead className="text-left text-muted-foreground">
                                <tr>
                                    <th className="py-2 font-normal">Par</th>
                                    <th className="py-2 font-normal">Claro</th>
                                    <th className="py-2 font-normal">Oscuro</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y border-t">
                                {contrasts.map(([pair, light, dark]) => (
                                    <tr key={pair}>
                                        <td className="py-2">{pair}</td>
                                        <td className="py-2 text-figure">
                                            {light}:1
                                        </td>
                                        <td className="py-2 text-figure">
                                            {dark}:1
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Section>

                    <Section id="tipografia" title="Tipografía">
                        <div className="flex flex-col gap-6">
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Display · Archivo, ancho variable
                                </p>
                                <div className="mt-2 flex flex-col gap-1 font-display text-3xl font-extrabold uppercase sm:text-4xl">
                                    <span className="font-stretch-condensed">
                                        Condensada 75 %
                                    </span>
                                    <span className="font-stretch-normal">
                                        Normal 100 %
                                    </span>
                                    <span className="font-stretch-expanded">
                                        Expandida 125 %
                                    </span>
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Cuerpo · Instrument Sans
                                </p>
                                <p className="mt-2 max-w-xl">
                                    Busca con tu número de dorsal o con un
                                    selfie las fotos que te tomaron fotógrafos
                                    de tu región.
                                </p>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Cifras · JetBrains Mono (text-figure)
                                </p>
                                <p className="mt-2 text-figure text-3xl">
                                    1534 · $45.000 · 0612
                                </p>
                                <p className="mt-2 text-exif text-muted-foreground">
                                    f/2.8 · 1/500 s · ISO 800 · 85 mm
                                    (text-exif)
                                </p>
                            </div>
                        </div>
                    </Section>

                    <Section id="logo" title="Logo">
                        <div className="grid gap-4 sm:grid-cols-3">
                            <div className="flex h-28 items-center justify-center rounded-lg border bg-background">
                                <Logo className="h-7 w-auto" />
                            </div>
                            <div className="dark flex h-28 items-center justify-center rounded-lg border bg-background text-foreground">
                                <Logo className="h-7 w-auto" />
                            </div>
                            <div className="dark flex h-28 items-center justify-center gap-6 rounded-lg border bg-background text-foreground">
                                <LogoSymbol className="size-4" />
                                <LogoSymbol className="size-8" />
                                <BrandLoader />
                            </div>
                        </div>
                    </Section>

                    <Section id="componentes" title="Componentes">
                        <div className="flex flex-wrap items-center gap-3">
                            <Button>Acción principal</Button>
                            <Button variant="secondary">Secundaria</Button>
                            <Button variant="outline">Contorno</Button>
                            <Button variant="ghost">Fantasma</Button>
                            <Button variant="destructive">Eliminar</Button>
                        </div>
                        <div className="mt-4 grid max-w-md gap-3">
                            <Input placeholder="Nombre del evento" />
                            <Input
                                aria-invalid
                                aria-label="Dorsal"
                                defaultValue="99999"
                            />
                            <p className="flex items-center gap-2 text-sm text-destructive-foreground">
                                <CircleAlert className="size-4" />
                                Ese dorsal no está en este evento.
                            </p>
                        </div>

                        <div className="mt-10 grid gap-8 lg:grid-cols-2">
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Esquinas de encuadre · FrameCorners (sin
                                    movimiento)
                                </p>
                                <div className="mt-3 flex items-center gap-6">
                                    <FrameCorners
                                        size={8}
                                        className="flex size-12 items-center justify-center [&_span]:border-muted-foreground/60"
                                    >
                                        <Camera className="size-5 text-muted-foreground" />
                                    </FrameCorners>
                                    <FrameCorners
                                        size={14}
                                        className="h-16 w-28"
                                    />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Modo claro u oscuro de los paneles ·
                                    ThemeToggle
                                </p>
                                <ThemeToggle className="mt-3" />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Tipo de cuenta (registro) ·
                                    AccountTypePicker
                                </p>
                                <div className="mt-3">
                                    <AccountTypePicker defaultValue="athlete" />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Método de pago · PayoutMethodPicker
                                </p>
                                <div className="mt-3">
                                    <PayoutMethodDemo />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Cuenta de pago enmascarada ·
                                    PayoutAccountSummary
                                </p>
                                <div className="mt-3 grid gap-3">
                                    <PayoutAccountSummary
                                        account={{
                                            method: 'bank_transfer',
                                            bank: 'Bancolombia',
                                            accountType: 'savings',
                                            last4: '4821',
                                            holderName: 'Ana Foto',
                                            holderDocument: 'CC ••••4050',
                                            updatedAt: null,
                                        }}
                                    />
                                    <PayoutAccountSummary
                                        account={{
                                            method: 'nequi',
                                            bank: null,
                                            accountType: null,
                                            last4: '4567',
                                            holderName: 'Ana Foto',
                                            holderDocument: 'CC ••••4050',
                                            updatedAt: null,
                                        }}
                                    />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Estado de una verificación · StatusNotice
                                </p>
                                <div className="mt-3 grid gap-3">
                                    <StatusNotice
                                        tone="success"
                                        title="Perfil verificado"
                                    >
                                        Tus ventas se liquidan en la cuenta que
                                        registraste.
                                    </StatusNotice>
                                    <StatusNotice
                                        tone="warning"
                                        title="Tu solicitud está en revisión"
                                    >
                                        Te escribimos al correo cuando la
                                        revisemos.
                                    </StatusNotice>
                                    <StatusNotice
                                        tone="error"
                                        title="No pudimos aprobar tu solicitud"
                                    >
                                        No encontramos el NIT en el RUES.
                                    </StatusNotice>
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Estado del evento · EventStatusBadge
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {(
                                        [
                                            'draft',
                                            'published',
                                            'selling',
                                            'closed',
                                            'cancelled',
                                        ] as const
                                    ).map((status) => (
                                        <EventStatusBadge
                                            key={status}
                                            status={status}
                                        />
                                    ))}
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Inscripción del fotógrafo ·
                                    EnrollmentStatusBadge · SponsoredBadge
                                    (evento patrocinado, 1.28)
                                </p>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {(
                                        [
                                            'pending',
                                            'approved',
                                            'rejected',
                                        ] as const
                                    ).map((status) => (
                                        <EnrollmentStatusBadge
                                            key={status}
                                            status={status}
                                        />
                                    ))}
                                    <SponsoredBadge />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Portada del evento · CoverPreview (sin
                                    portada, subiendo, procesando, lista, error)
                                </p>
                                <div className="mt-3 grid gap-6 sm:grid-cols-2">
                                    <CoverPreview cover={null} status={null} />
                                    <CoverPreview
                                        cover={null}
                                        status={null}
                                        progress={42}
                                    />
                                    <CoverPreview
                                        cover={hero ?? null}
                                        status="processing"
                                    />
                                    <CoverPreview
                                        cover={hero ?? null}
                                        status="ready"
                                    />
                                    <CoverPreview
                                        cover={null}
                                        status="failed"
                                    />
                                </div>
                            </div>
                            {hero && (
                                <div>
                                    <p className="text-exif text-muted-foreground">
                                        Recorte · ImageCropper (2:3 del hero y
                                        libre para marcar el dorsal, gestor del
                                        inicio)
                                    </p>
                                    <div className="mt-3 grid gap-6 sm:grid-cols-2">
                                        <CropperDemo
                                            picture={hero}
                                            aspect={2 / 3}
                                        />
                                        <CropperDemo picture={hero} />
                                    </div>
                                </div>
                            )}
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Celular y documento · IdentityFields
                                </p>
                                <div className="mt-3 grid gap-8">
                                    <IdentityFields
                                        identity={{
                                            phone: '3001234567',
                                            documentType: 'cc',
                                            documentNumber: '1020304050',
                                            locked: false,
                                        }}
                                        errors={{}}
                                    />
                                    <IdentityFields
                                        identity={{
                                            phone: '3001234567',
                                            documentType: 'cc',
                                            documentNumber: '1020304050',
                                            locked: true,
                                        }}
                                        errors={{}}
                                    />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Subidor de fotos · PhotoDropzone
                                </p>
                                <PhotoDropzoneDemo />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Foto en el subidor · UploadFileRow
                                </p>
                                <ul className="mt-3 divide-y rounded-lg border bg-card">
                                    {uploadRows.map((item) => (
                                        <UploadFileRow
                                            key={item.id}
                                            item={item}
                                            onRetry={() => {}}
                                        />
                                    ))}
                                </ul>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Selfie y su aviso · SelfiePicker,
                                    SelfieNotice
                                </p>
                                <div className="mt-3 flex max-w-xs flex-col gap-3">
                                    <SelfiePicker />
                                    <SelfieNotice purpose="buscar tu cara y borrarla" />
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Búsqueda por selfie · SelfieSearch (aquí no
                                    busca)
                                </p>
                                <SelfieSearch className="mt-3 max-w-xs" />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    SelfieSearch primary: la acción principal en
                                    un evento sin dorsales (1.23)
                                </p>
                                <SelfieSearch
                                    primary
                                    className="mt-3 max-w-xs"
                                />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    BibSearchToggle: el dorsal como búsqueda
                                    secundaria, debajo del selfie (toca el botón
                                    para abrirlo)
                                </p>
                                <BibSearchToggle
                                    action="/styleguide"
                                    range={[1, 999]}
                                    className="mt-3 max-w-xs"
                                />
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Protección contra bots · Turnstile
                                </p>
                                <div className="mt-3 flex max-w-xs flex-col gap-3">
                                    <Turnstile action="styleguide" />
                                    <p className="text-sm text-muted-foreground">
                                        Va justo antes del botón del registro,
                                        la búsqueda por selfie, «borrar mis
                                        datos» y «entrar con correo». Casi nadie
                                        la ve: Cloudflare solo la muestra si
                                        necesita que la persona confirme. Sin
                                        TURNSTILE_SITE_KEY y
                                        TURNSTILE_SECRET_KEY en el .env no
                                        aparece.
                                    </p>
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Aceptar los documentos legales ·
                                    TermsCheckbox, TermsLink
                                </p>
                                <div className="mt-3 flex max-w-sm flex-col gap-4">
                                    <TermsCheckbox id="styleguide-terms">
                                        Acepto los{' '}
                                        <TermsLink href={legal.terms.url()}>
                                            términos de uso
                                        </TermsLink>{' '}
                                        y la{' '}
                                        <TermsLink href={legal.privacy.url()}>
                                            política de tratamiento de datos
                                        </TermsLink>
                                        .
                                    </TermsCheckbox>
                                    <TermsCheckbox
                                        id="styleguide-terms-error"
                                        error="Acepta los términos para continuar."
                                    >
                                        Acepto los{' '}
                                        <TermsLink
                                            href={legal.organizers.url()}
                                        >
                                            términos para organizadores
                                        </TermsLink>
                                        .
                                    </TermsCheckbox>
                                </div>
                            </div>
                            <div>
                                <p className="text-exif text-muted-foreground">
                                    Texto largo · Textarea
                                </p>
                                <Textarea
                                    aria-label="Presentación"
                                    placeholder="Qué fotografías y dónde"
                                    className="mt-3"
                                />
                            </div>
                            {(['light', 'dark'] as const).map((mode) => (
                                <div
                                    key={mode}
                                    className={cn(
                                        'rounded-lg bg-background text-foreground',
                                        mode === 'dark' && 'dark p-4',
                                    )}
                                >
                                    <p className="text-exif text-muted-foreground">
                                        Estado vacío · EmptyState (
                                        {mode === 'light' ? 'panel' : 'galería'}
                                        )
                                    </p>
                                    <EmptyState
                                        icon={
                                            mode === 'light' ? Camera : Calendar
                                        }
                                        title={
                                            mode === 'light'
                                                ? 'Aún no tienes ventas'
                                                : 'Todavía no hay eventos publicados'
                                        }
                                        description="Qué falta, por qué y qué hacer ahora. El primer botón es la acción principal."
                                        actions={
                                            <Button className="h-11">
                                                Ver eventos
                                            </Button>
                                        }
                                        className="mt-3"
                                    />
                                </div>
                            ))}
                        </div>
                    </Section>

                    <Section id="galeria" title="Galería del competidor">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            PhotoGrid (resultados por dorsal y fotos sin
                            identificar, tarea 1.12): la grilla con la hora de
                            cada foto, su botón de compra y la vista ampliada.
                            PackagePrice tacha el precio normal durante la
                            preventa, PackageOffer pone la oferta del paquete
                            arriba de los resultados (por dorsal y por selfie),
                            PackageMinimumNote la reemplaza cuando las fotos no
                            llegan al mínimo del paquete y CartToast confirma lo
                            agregado. Aquí el carrito es solo de esta página.
                        </p>
                        <div className="dark mt-6 rounded-lg bg-background p-4 text-foreground">
                            <PackagePrice
                                event={{
                                    packagePrice: 35000,
                                    regularPackagePrice: 45000,
                                    presaleOpen: true,
                                    presaleEndsAt: '2026-10-05T23:59:59-05:00',
                                }}
                                align="start"
                            />
                            {/* Apertura manual sin abrir (1.33): la preventa no tiene hora. */}
                            <PackagePrice
                                className="mt-3"
                                event={{
                                    packagePrice: 35000,
                                    regularPackagePrice: 45000,
                                    presaleOpen: true,
                                    presaleEndsAt: null,
                                }}
                                align="start"
                            />
                            {/* Antes de abrir las ventas y sin preventa (1.33): programada y manual. */}
                            <SalesOpeningNotice
                                className="mt-6"
                                opensAt="2026-11-16T08:00:00-05:00"
                            />
                            <SalesOpeningNotice
                                className="mt-3"
                                opensAt={null}
                            />
                            <PackageOffer
                                className="mt-6"
                                event={{
                                    photoPrice: 12000,
                                    packagePrice: 35000,
                                    regularPackagePrice: 45000,
                                    presaleOpen: true,
                                    presaleEndsAt: '2026-10-05T23:59:59-05:00',
                                }}
                                photoCount={4}
                                includes="donde sale tu cara"
                            />
                            {/* Evento patrocinado (1.28): en lugar de la oferta del paquete. */}
                            <SponsoredOffer
                                className="mt-6"
                                photoCount={4}
                                includes="con tu dorsal"
                            />
                            {/* Menos fotos que el mínimo del paquete (1.40): en lugar de la oferta. */}
                            <PackageMinimumNote className="mt-6" minimum={4} />
                            <LazyMotion features={domMax}>
                                <PhotoGrid
                                    className="mt-6"
                                    photos={photos.slice(0, 4)}
                                    price={12000}
                                    cartState={(photo) =>
                                        inCart.includes(photo.id)
                                            ? 'in-cart'
                                            : 'available'
                                    }
                                    onAdd={(photo) => {
                                        setInCart((ids) => [...ids, photo.id]);
                                        confirm('Foto agregada al carrito');
                                    }}
                                />
                                <CartToast
                                    message={confirmation}
                                    className="fixed bottom-6 left-1/2 z-50 -translate-x-1/2"
                                />
                            </LazyMotion>
                        </div>
                    </Section>

                    <Section id="orden" title="Resumen de la orden">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            OrderLines (resumen de pago y página de la orden,
                            tarea 1.13): los ítems con los precios del servidor
                            y el total. RemovedLines dice qué se quitó del
                            carrito al revisarlo y por qué.
                        </p>
                        <div className="dark mt-6 flex max-w-lg flex-col gap-6 rounded-lg bg-background p-4 text-foreground">
                            <RemovedLines
                                removed={[
                                    {
                                        id: 'photo-1',
                                        type: 'photo',
                                        bib: null,
                                        person: null,
                                        reason: 'Ya viene en tu paquete.',
                                    },
                                    {
                                        id: 'package-person-3',
                                        type: 'package',
                                        bib: null,
                                        person: 3,
                                        reason: 'Tu búsqueda por selfie venció. Vuelve a buscarte con un selfie para comprar este paquete.',
                                    },
                                ]}
                            />
                            <OrderLines
                                lines={[
                                    ...photos.slice(0, 2).map((photo) => ({
                                        id: `photo-${photo.id}`,
                                        type: 'photo' as const,
                                        price: 12000,
                                        photo,
                                        bib: null,
                                        person: null,
                                    })),
                                    {
                                        id: 'package-612',
                                        type: 'package',
                                        price: 35000,
                                        photo: null,
                                        bib: '612',
                                        person: null,
                                    },
                                ]}
                                total={
                                    12000 * Math.min(photos.length, 2) + 35000
                                }
                            />
                        </div>
                        <p className="mt-8 max-w-prose text-sm text-muted-foreground">
                            Con un cupón (tarea 1.27): CouponField es «¿Tienes
                            un código?» del resumen de pago, cerrado hasta que
                            se usa; aplicado, muestra el código y su descuento.
                            OrderLines con `discount` muestra un solo descuento
                            sobre el total; si queda en $0, «Gratis».
                        </p>
                        <div className="dark mt-6 flex max-w-lg flex-col gap-6 rounded-lg bg-background p-4 text-foreground">
                            <CouponField eventSlug="demo" coupon={null} />
                            <CouponField
                                eventSlug="demo"
                                coupon={{
                                    code: 'VERANO5',
                                    discount: 2350,
                                    personal: false,
                                }}
                            />
                            <OrderLines
                                lines={[
                                    {
                                        id: 'package-612',
                                        type: 'package',
                                        price: 35000,
                                        photo: null,
                                        bib: '612',
                                        person: null,
                                    },
                                    {
                                        id: 'package-person-3',
                                        type: 'package',
                                        price: 12000,
                                        photo: null,
                                        bib: null,
                                        person: 3,
                                    },
                                ]}
                                total={47000 - 2350}
                                discount={{ code: 'VERANO5', amount: 2350 }}
                            />
                            <OrderLines
                                lines={[
                                    {
                                        id: 'package-77',
                                        type: 'package',
                                        price: 35000,
                                        photo: null,
                                        bib: '77',
                                        person: null,
                                    },
                                ]}
                                total={0}
                                discount={{ code: 'GRATIS26', amount: 35000 }}
                            />
                        </div>
                    </Section>

                    <Section id="compras" title="Mis compras">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            Mis compras y la orden pagada (tarea 1.16).
                            PurchasedEventCard es un evento con compras.
                            PurchasedPackages dice cómo va cada paquete.
                            PurchasedPhotoGrid muestra las miniaturas sin marca
                            de agua, con el botón que descarga el original.
                            PurchasedArchive pide y descarga el ZIP con todas
                            (2.11): sin pedir, armándose, listo y con error.
                        </p>
                        <div className="dark mt-6 flex max-w-3xl flex-col gap-6 rounded-lg bg-background p-4 text-foreground">
                            <PurchasedEventCard
                                event={{
                                    slug: 'media-maraton-de-medellin',
                                    name: 'Media Maratón de Medellín',
                                    sport: 'Running',
                                    date: '2026-10-04',
                                    city: 'Medellín',
                                    cover: hero ?? null,
                                    photoCount: photos.length,
                                    packageCount: 1,
                                    url: '#compras',
                                }}
                            />
                            <PurchasedPackages
                                packages={(
                                    ['collecting', 'complete'] as const
                                ).map((state, index) => ({
                                    id: index + 1,
                                    bib: index === 1 ? null : '612',
                                    state,
                                    photoCount: 12,
                                    uploadClosesAt: '2099-10-10T23:59:59-05:00',
                                }))}
                            />
                            <div className="grid gap-4 sm:grid-cols-2">
                                {(
                                    [
                                        null,
                                        'pending',
                                        'ready',
                                        'failed',
                                    ] as const
                                ).map((status) => (
                                    <PurchasedArchive
                                        key={status ?? 'none'}
                                        poll={false}
                                        archive={{
                                            photoCount: 24,
                                            status,
                                            sizeBytes:
                                                status === 'ready'
                                                    ? 412_000_000
                                                    : null,
                                            requestUrl: '#compras',
                                            downloadUrl:
                                                status === 'ready'
                                                    ? '#compras'
                                                    : null,
                                        }}
                                    />
                                ))}
                            </div>
                            <PurchasedPhotoGrid
                                photos={photos.map((photo) => ({
                                    id: photo.id,
                                    takenAt: photo.exif.takenAt,
                                    thumb: {
                                        src: photo.image.src,
                                        width: photo.image.width,
                                        height: photo.image.height,
                                    },
                                    downloadUrl: '#compras',
                                    view: photo,
                                }))}
                            />
                        </div>
                        <p className="mt-6 max-w-prose text-sm text-muted-foreground">
                            En iPhone (tarea 1.26), SavePhotoButton baja el
                            original y abre el menú de compartir para guardarlo
                            en Fotos; PhotoSaveHint lo explica bajo las fotos.
                            En los demás dispositivos es la descarga de arriba.
                        </p>
                        <div className="dark mt-4 flex max-w-xs flex-col gap-3 rounded-lg bg-background p-4 text-foreground">
                            <SavePhotoButton
                                url="#compras"
                                fileName="photospeed-1.jpg"
                                label="la foto 1 de 1"
                                mode="share"
                            />
                            <PhotoSaveHint mode="share" />
                            <PhotoSaveHint mode="ios-files" />
                        </div>
                        <p className="mt-6 max-w-prose text-sm text-muted-foreground">
                            Dentro del navegador de Facebook, Instagram,
                            Messenger o TikTok (tarea 1.29), InAppBrowserNotice
                            pide abrir la página en Chrome o Safari: una franja
                            en las páginas públicas, un aviso sin bloquear en el
                            pago y, en la orden pagada, el enlace firmado en vez
                            de las descargas. En Android abre Chrome; en iPhone
                            explica el menú de la app y copia el enlace.
                        </p>
                        <div className="dark mt-4 grid max-w-xl gap-4 rounded-lg bg-background p-4 text-foreground">
                            <InAppBrowserNotice
                                browser={{ app: 'facebook', os: 'android' }}
                                variant="banner"
                                url="#compras"
                            />
                            <InAppBrowserNotice
                                browser={{ app: 'instagram', os: 'ios' }}
                                variant="checkout"
                                url="#compras"
                            />
                            <InAppBrowserNotice
                                browser={{ app: 'facebook', os: 'android' }}
                                variant="order"
                                url="#compras"
                            />
                        </div>
                    </Section>

                    <Section id="ventas" title="Paneles de ventas">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            Paneles del fotógrafo y del organizador (tarea
                            1.17). SoldPhotoCard es una foto vendida, con
                            cuántas veces se vendió, suelta o en un paquete.
                            PhotographerFiguresList son los fotógrafos de un
                            evento: en el ranking, con puesto y lo ganado, y
                            solo el nombre de quien lo mira; para el
                            organizador, con nombres y sin lo ganado.
                            OrderDelivery (tarea 1.30) entrega las fotos de una
                            orden pagada desde el admin o el organizador: cada
                            una se abre en grande en PhotoLightbox, el visor del
                            evento sin carrito y con marca de agua. En la orden
                            del admin, bajo cada foto, PhotoDownloadMark dice si
                            el comprador ya la descargó y cuándo, y
                            LastDownloadDetail, junto a la fecha de pago, su
                            última descarga con el dispositivo.
                        </p>
                        <div className="mt-6 grid max-w-3xl gap-6">
                            <ul className="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-4">
                                {photos.map((photo, index) => (
                                    <li key={photo.id}>
                                        <SoldPhotoCard
                                            photo={{
                                                id: photo.id,
                                                thumb: {
                                                    src: photo.image.src,
                                                    width: photo.image.width,
                                                    height: photo.image.height,
                                                },
                                                event: 'Media Maratón de Medellín',
                                                times: [3, 1, 2, 1][index] ?? 1,
                                                lastSoldAt:
                                                    '2026-10-05T21:14:00-05:00',
                                                view: photo,
                                            }}
                                        />
                                    </li>
                                ))}
                            </ul>
                            {/* Entregar las fotos de una orden (1.30): en la orden del admin y en la que abre el organizador. */}
                            <OrderDelivery
                                delivery={{
                                    ready: true,
                                    photos: photos.slice(0, 2).map((photo) => ({
                                        id: photo.id,
                                        takenAt: photo.exif.takenAt,
                                        thumb: {
                                            src: photo.image.src,
                                            width: photo.image.width,
                                            height: photo.image.height,
                                        },
                                        downloadUrl: '#ventas',
                                        view: photo,
                                    })),
                                }}
                                downloads={{
                                    [photos[0]?.id ?? 0]: {
                                        status: 'buyer',
                                        at: '2026-12-15T19:03:00-05:00',
                                        count: 3,
                                    },
                                }}
                            />
                            {/* Junto a «Pagada» en la orden del admin: la última descarga del comprador. */}
                            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-3 rounded-lg border bg-card p-4 text-sm">
                                <dt className="text-muted-foreground">
                                    Última descarga
                                </dt>
                                <dd>
                                    <LastDownloadDetail
                                        photoCount={5}
                                        downloads={{
                                            last: {
                                                at: '2026-12-15T19:03:00-05:00',
                                                source: 'photo',
                                                device: 'phone',
                                                os: 'android',
                                                browser: 'chrome',
                                                app: 'instagram',
                                            },
                                            legacyFirstAt: null,
                                            downloadedPhotos: 3,
                                            photos: {},
                                        }}
                                    />
                                </dd>
                                <dt className="text-muted-foreground">
                                    Antes del registro
                                </dt>
                                <dd>
                                    <LastDownloadDetail
                                        photoCount={2}
                                        downloads={{
                                            last: null,
                                            legacyFirstAt:
                                                '2026-12-13T22:48:00-05:00',
                                            downloadedPhotos: 2,
                                            photos: {},
                                        }}
                                    />
                                </dd>
                            </dl>
                            <PhotographerFiguresList
                                rows={[
                                    {
                                        position: 1,
                                        name: null,
                                        uploaded: 1240,
                                        sold: 312,
                                        earned: 2_184_000,
                                    },
                                    {
                                        position: 2,
                                        name: 'Esteban Benítez',
                                        isViewer: true,
                                        uploaded: 980,
                                        sold: 204,
                                        earned: 1_428_000,
                                    },
                                    {
                                        position: 3,
                                        name: null,
                                        uploaded: 0,
                                        sold: 0,
                                        earned: 0,
                                    },
                                ]}
                            />
                            <PhotographerFiguresList
                                rows={[
                                    {
                                        name: 'Laura Gómez',
                                        uploaded: 1240,
                                        sold: 312,
                                    },
                                    {
                                        name: 'Esteban Benítez',
                                        uploaded: 980,
                                        sold: 204,
                                    },
                                ]}
                            />
                        </div>
                    </Section>

                    <Section id="finanzas" title="Finanzas del admin">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            Libro contable y liquidaciones (tarea 1.18).
                            BalanceFigures son los cuatro saldos de una persona
                            o de todos; LedgerStateBadge, cómo cuenta cada parte
                            del libro; PayoutDestination, la cuenta de pago
                            completa a la que el admin transfiere, con el número
                            y el documento para copiar. En Ventas (tarea 1.18b),
                            SalesFigures es lo cobrado en un evento y su
                            reparto, y SurplusPaymentCard un pago que no pagó su
                            orden, por devolver o ya devuelto.
                            SettlementPreviewList es la vista previa de
                            «Liquidar ahora» (tarea 1.43): quién se liquida y
                            quién espera y por qué.
                        </p>
                        <div className="mt-6 grid max-w-3xl gap-6">
                            <SettlementPreviewList
                                preview={{
                                    people: [
                                        {
                                            id: 1,
                                            name: 'Laura Gómez',
                                            roles: ['photographer'],
                                            events: [
                                                {
                                                    id: 1,
                                                    name: 'Media Maratón de Bogotá',
                                                    amount: 412_000,
                                                },
                                                {
                                                    id: 2,
                                                    name: 'Gran Fondo Medellín',
                                                    amount: 96_500,
                                                },
                                            ],
                                            amount: 508_500,
                                            transferFee: 8_000,
                                            transferAmount: 500_500,
                                            waits: [],
                                        },
                                        {
                                            id: 2,
                                            name: 'Club Atlético Andino',
                                            roles: ['organizer'],
                                            events: [
                                                {
                                                    id: 1,
                                                    name: 'Media Maratón de Bogotá',
                                                    amount: 128_000,
                                                },
                                            ],
                                            amount: 128_000,
                                            transferFee: 2_560,
                                            transferAmount: 125_440,
                                            waits: [],
                                        },
                                        {
                                            id: 3,
                                            name: 'Andrés Ruiz',
                                            roles: ['photographer'],
                                            events: [
                                                {
                                                    id: 2,
                                                    name: 'Gran Fondo Medellín',
                                                    amount: 54_000,
                                                },
                                            ],
                                            amount: 54_000,
                                            transferFee: 0,
                                            transferAmount: 54_000,
                                            waits: ['photographer', 'account'],
                                        },
                                    ],
                                    payouts: 2,
                                    amount: 636_500,
                                    transferAmount: 625_940,
                                    waiting: 1,
                                    packagesPending: 2,
                                }}
                            />
                            <BalanceFigures
                                balances={{
                                    available: 1_284_300,
                                    reserved: 412_000,
                                    pending: 86_450,
                                    paid: 3_920_000,
                                }}
                            />
                            <div className="flex flex-wrap gap-2">
                                <LedgerStateBadge state="pending" />
                                <LedgerStateBadge state="available" />
                                <LedgerStateBadge state="reserved" />
                                <LedgerStateBadge state="paid" />
                            </div>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <PayoutDestination
                                    destination={{
                                        method: 'bank_transfer',
                                        bank: 'Bancolombia',
                                        accountType: 'savings',
                                        number: '04512345678',
                                        holderName: 'Laura Gómez',
                                        holderDocument: 'CC 1020304050',
                                    }}
                                />
                                <PayoutDestination
                                    destination={{
                                        method: 'nequi',
                                        bank: null,
                                        accountType: null,
                                        number: '3001234567',
                                        holderName: 'Esteban Benítez',
                                        holderDocument: 'CC 1098765432',
                                    }}
                                />
                            </div>
                            <SalesFigures
                                sales={{
                                    orders: 148,
                                    collected: 6_412_000,
                                    gateway: 262_180,
                                    platform: 922_470,
                                    organizer: 491_980,
                                    photographers: 4_215_370,
                                    unassigned: 520_000,
                                    pendingRefunds: 1,
                                }}
                            />
                            <div className="grid gap-3 sm:grid-cols-2">
                                <SurplusPaymentCard
                                    canRefund
                                    payment={{
                                        id: 1,
                                        reason: 'duplicate',
                                        charged: {
                                            cents: 4_500_000,
                                            currency: 'COP',
                                        },
                                        method: 'NEQUI',
                                        gateway: 'wompi',
                                        transactionId: '12345-1668624561-38705',
                                        reference: '512-01jcx8w2c4',
                                        dueAt: '2026-10-12T09:14:00-05:00',
                                        refundedAt: null,
                                        refundReference: null,
                                        refundedBy: null,
                                    }}
                                />
                                <SurplusPaymentCard
                                    canRefund
                                    payment={{
                                        id: 2,
                                        reason: 'amount',
                                        charged: {
                                            cents: 2_000_000,
                                            currency: 'COP',
                                        },
                                        method: 'PSE',
                                        gateway: 'wompi',
                                        transactionId: '12345-1668624999-11042',
                                        reference: '498-01jcw1m9r7',
                                        dueAt: '2026-10-08T18:40:00-05:00',
                                        refundedAt: '2026-10-10T12:00:00-05:00',
                                        refundReference: 'TRF 88213',
                                        refundedBy: 'Esteban Benítez',
                                    }}
                                />
                            </div>
                        </div>
                    </Section>

                    <Section id="legal" title="Documentos legales">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            LegalDocument y LegalSection (tarea 1.19): el menú
                            entre los cuatro documentos, la fecha desde la que
                            rigen, el índice y las secciones con su ancla.
                            OperatorDetails muestra los datos del responsable
                            que estén configurados.
                        </p>
                        <div className="dark mt-6 rounded-lg bg-background text-foreground">
                            <LegalDocument
                                current="terms"
                                title="Términos de uso"
                                version="2026-10-12"
                                intro={
                                    <p>
                                        Estas son las reglas para usar
                                        PhotoSpeed.
                                    </p>
                                }
                                sections={[
                                    {
                                        id: 'styleguide-compras',
                                        title: 'Compras y precios',
                                    },
                                    {
                                        id: 'styleguide-responsable',
                                        title: 'Responsable',
                                    },
                                ]}
                            >
                                <LegalSection
                                    id="styleguide-compras"
                                    title="Compras y precios"
                                >
                                    <ul>
                                        <li>
                                            <strong>Foto suelta:</strong> la
                                            foto que elegiste.
                                        </li>
                                        <li>
                                            <strong>Paquete:</strong> todas tus
                                            fotos del evento, también las que{' '}
                                            <LegalLink href="#styleguide-responsable">
                                                lleguen después
                                            </LegalLink>
                                            .
                                        </li>
                                    </ul>
                                </LegalSection>
                                <LegalSection
                                    id="styleguide-responsable"
                                    title="Responsable"
                                >
                                    <OperatorDetails
                                        operator={{
                                            name: 'Nombre del responsable',
                                            document: 'NIT 900.000.000-0',
                                            address: null,
                                            email: 'datos@ejemplo.com',
                                            phone: null,
                                        }}
                                    />
                                </LegalSection>
                            </LegalDocument>
                        </div>
                    </Section>

                    <Section id="fotos-ocultas" title="Fotos ocultas">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            ModeratedPhotoCard (tarea 1.19b): una foto que el
                            admin busca por su número para ocultarla por un
                            reclamo, con un motivo, o una oculta, con quién la
                            ocultó y por qué, para volver a mostrarla.
                        </p>
                        <div className="mt-6 grid max-w-3xl gap-3">
                            <ModeratedPhotoCard
                                photo={{
                                    id: 18342,
                                    thumb: {
                                        src: sample.src,
                                        width: sample.width,
                                        height: sample.height,
                                    },
                                    name: 'DSC_4821.jpg',
                                    status: 'ready',
                                    event: {
                                        name: 'Media Maratón de Bogotá',
                                        slug: 'media-maraton-bogota',
                                        date: '2026-07-26',
                                    },
                                    photographer: 'Laura Gómez',
                                    hiddenAt: null,
                                    hiddenBy: null,
                                    reason: null,
                                }}
                            />
                            <ModeratedPhotoCard
                                photo={{
                                    id: 17005,
                                    thumb: null,
                                    name: 'IMG_0193.jpg',
                                    status: 'hidden',
                                    event: {
                                        name: 'Media Maratón de Bogotá',
                                        slug: 'media-maraton-bogota',
                                        date: '2026-07-26',
                                    },
                                    photographer: 'Foto Andes',
                                    hiddenAt: '2026-10-11T10:20:00-05:00',
                                    hiddenBy: 'Esteban Benítez',
                                    reason: 'La corredora pidió por correo que no se venda (10 de octubre).',
                                }}
                            />
                        </div>
                    </Section>

                    <Section id="retracto" title="Retracto">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            OrderWithdrawal (página de la orden pagada, tarea
                            1.19c): discreto, al final de la página, como un
                            enlace de texto. El diálogo explica las condiciones
                            antes de confirmar. Aquí el formulario no envía
                            nada.
                        </p>
                        <div
                            className="mt-6 max-w-lg"
                            onSubmitCapture={(event) => event.preventDefault()}
                        >
                            <OrderWithdrawal
                                orderId={1042}
                                total={45000}
                                endsAt="2026-10-21T23:59:59-05:00"
                            />
                        </div>
                    </Section>

                    <Section id="dorsales" title="Identificación de dorsales">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            PhotoBibCard (organizador y admin, tarea 1.11): la
                            foto entera con los recuadros de sus dorsales en
                            esquinas quietas, y las acciones de cada lectura. Al
                            tocar la foto se amplía con lupa (BibPhotoZoom),
                            solo en esta revisión. Aquí los formularios no
                            envían nada.
                        </p>
                        <ul
                            className="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3"
                            onSubmitCapture={(event) => {
                                event.preventDefault();
                                event.stopPropagation();
                            }}
                        >
                            {(bibPhotos ?? fallbackBibPhotos).map((photo) => (
                                <PhotoBibCard
                                    key={photo.id}
                                    eventId={0}
                                    photo={photo}
                                    routes={organizerBibs}
                                    bibRange={[1, 3000]}
                                />
                            ))}
                        </ul>
                    </Section>

                    <Section id="caras" title="Caras de la persona">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            PersonFaces (organizador y admin, tarea 1.37): todas
                            las caras de una persona, en el orden de las fotos y
                            con los números leídos encima. Se tocan las que no
                            son y «Separar» las vuelve otra persona. Aquí los
                            formularios no envían nada.
                        </p>
                        <div
                            className="mt-6"
                            onSubmitCapture={(event) => {
                                event.preventDefault();
                                event.stopPropagation();
                            }}
                        >
                            <PersonFaces
                                props={personFacesExample(
                                    bibPhotos ?? fallbackBibPhotos,
                                )}
                                routes={organizerBibs}
                            />
                        </div>
                    </Section>

                    <Section id="mis-fotos" title="Mis fotos del fotógrafo">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            MyPhotoCard (tarea 1.17b): una foto que el fotógrafo
                            subió, solo para verla. Va entera, con los recuadros
                            de sus dorsales confirmados, y se amplía con lupa.
                            Sin dorsal lleva su estado con ícono y texto: sin
                            identificar, lista (en un evento sin dorsales), en
                            proceso o con error. No dice cuántas veces se vendió
                            (§12, decisión 22).
                        </p>
                        <ul className="mt-6 grid max-w-4xl grid-cols-2 gap-3 sm:grid-cols-4">
                            {myPhotoExamples(
                                bibPhotos ?? fallbackBibPhotos,
                            ).map((photo) => (
                                <li key={photo.id} className="min-w-0">
                                    <MyPhotoCard
                                        photo={photo}
                                        className="h-full"
                                    />
                                </li>
                            ))}
                        </ul>
                    </Section>

                    <Section id="enlaces" title="Página de enlaces">
                        <p className="max-w-prose text-sm text-muted-foreground">
                            LinkRow (tarea 1.31): la fila de /enlaces, la página
                            del QR de los pendones. Todas iguales, como en
                            Linktree: un evento con su portada, uno sin portada
                            (el color de la marca) y los enlaces con su ícono,
                            también las redes.
                        </p>
                        <ul className="dark mt-6 flex max-w-[480px] flex-col gap-3 rounded-2xl bg-background p-4 text-foreground">
                            <li>
                                <LinkRow
                                    href="#enlaces"
                                    title="Festival de Cuadrillas de San Martín"
                                    subtitle="15 nov · 1.240 fotos"
                                    thumbnail={SAMPLE_COVER}
                                />
                            </li>
                            <li>
                                <LinkRow
                                    href="#enlaces"
                                    title="Media maratón del Meta"
                                    subtitle="1 dic · Fotos pronto"
                                    thumbnail={null}
                                />
                            </li>
                            {(
                                [
                                    ['instagram', 'Síguenos en Instagram'],
                                    ['whatsapp', 'Escríbenos por WhatsApp'],
                                    ['tiktok', 'TikTok'],
                                    ['camera', 'Inscríbete como fotógrafo'],
                                ] as const
                            ).map(([icon, title]) => (
                                <li key={icon}>
                                    <LinkRow
                                        href="#enlaces"
                                        title={title}
                                        icon={icon}
                                    />
                                </li>
                            ))}
                        </ul>
                    </Section>

                    <Section id="movimiento" title="Movimientos de marca">
                        <dl className="mb-6 grid gap-3 text-sm sm:grid-cols-2">
                            <div className="rounded-lg border p-4">
                                <dt className="text-exif text-muted-foreground">
                                    Duraciones
                                </dt>
                                <dd className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-figure">
                                    {Object.entries(duration).map(
                                        ([name, value]) => (
                                            <span key={name}>
                                                {name}{' '}
                                                {Math.round(value * 1000)} ms
                                            </span>
                                        ),
                                    )}
                                </dd>
                            </div>
                            <div className="rounded-lg border p-4">
                                <dt className="text-exif text-muted-foreground">
                                    Curvas y springs
                                </dt>
                                <dd className="mt-2 flex flex-col gap-1 text-figure text-xs">
                                    {Object.entries(ease).map(
                                        ([name, value]) => (
                                            <span key={name}>
                                                {name} cubic-bezier(
                                                {value.join(', ')})
                                            </span>
                                        ),
                                    )}
                                    {Object.entries(spring).map(
                                        ([name, value]) => (
                                            <span key={name}>
                                                {name}{' '}
                                                {Math.round(
                                                    value.visualDuration * 1000,
                                                )}{' '}
                                                ms · bounce {value.bounce}
                                            </span>
                                        ),
                                    )}
                                </dd>
                            </div>
                        </dl>

                        <div className="grid gap-4 md:grid-cols-2">
                            <Demo
                                title="Enfoque"
                                usage="Fotos que cargan: grilla (12 primeras), vista ampliada y hero."
                                onReplay={() => replay('focus')}
                            >
                                {sample && (
                                    <div className="aspect-[2/3] w-32 overflow-hidden rounded-sm bg-muted">
                                        {/* La URL cambia en cada repetición: la foto vuelve a cargar y a enfocarse. */}
                                        <FocusReveal
                                            key={run.focus}
                                            src={`${sample.src}?r=${run.focus}`}
                                            alt={sample.alt}
                                            className="size-full object-cover"
                                        />
                                    </div>
                                )}
                            </Demo>

                            <Demo
                                title="Obturador"
                                usage="Abrir una foto ampliada; confirmar una compra."
                                onReplay={() => {
                                    replay('shutter');
                                    setShutterOpen(false);
                                    window.setTimeout(
                                        () => setShutterOpen(true),
                                        250,
                                    );
                                }}
                            >
                                <div className="flex items-center gap-6">
                                    <ShutterTransition
                                        show={shutterOpen}
                                        className="aspect-[2/3] w-28 rounded-sm"
                                    >
                                        {sample && (
                                            <img
                                                src={sample.src}
                                                alt=""
                                                className="aspect-[2/3] w-28 object-cover"
                                            />
                                        )}
                                    </ShutterTransition>
                                    <div className="relative overflow-hidden rounded-md border p-4 text-sm">
                                        Pago confirmado
                                        <ShutterFlash trigger={run.shutter} />
                                    </div>
                                </div>
                            </Demo>

                            <Demo
                                title="Corchetes de enfoque"
                                usage="«Te encontramos»: las fotos que coinciden con tu dorsal."
                                onReplay={() => replay('brackets')}
                            >
                                <div className="flex gap-3" key={run.brackets}>
                                    {photos.slice(0, 3).map((photo, index) => (
                                        <FocusBrackets
                                            key={photo.id}
                                            size={12}
                                            delay={index * 0.04}
                                        >
                                            <img
                                                src={photo.image.src}
                                                alt=""
                                                className="aspect-[2/3] w-20 object-cover"
                                            />
                                        </FocusBrackets>
                                    ))}
                                </div>
                            </Demo>

                            <Demo
                                title="Tablero de tiempos"
                                usage="Dorsal, precios, contador de fotos y cifras de los paneles."
                                onReplay={() => {
                                    setBib((current) =>
                                        current === '612' ? '1534' : '612',
                                    );
                                    setPrice((current) =>
                                        current === 12000 ? 45000 : 12000,
                                    );
                                }}
                            >
                                <div className="flex flex-col items-center gap-3">
                                    <NumberRoll
                                        value={bib}
                                        className="font-display text-6xl font-extrabold"
                                    />
                                    <NumberRoll
                                        value={price}
                                        format="cop"
                                        className="text-2xl"
                                    />
                                </div>
                            </Demo>

                            <Demo
                                title="Barrido de velocidad"
                                usage="Solo el titular del hero y títulos de sección destacados."
                                onReplay={() => replay('speed')}
                            >
                                <SpeedReveal
                                    key={run.speed}
                                    as="h2"
                                    className="text-center font-display text-3xl font-extrabold uppercase font-stretch-expanded sm:text-4xl"
                                >
                                    Tu instante exacto.
                                </SpeedReveal>
                            </Demo>

                            <Demo
                                title="Pulso (interfaz)"
                                usage="Contador del carrito al agregar una foto."
                                onReplay={() => replay('pulse')}
                            >
                                <span className="relative inline-flex size-11 items-center justify-center">
                                    <ShoppingBag className="size-6" />
                                    <m.span
                                        key={run.pulse}
                                        animate={
                                            reduce || run.pulse === 0
                                                ? undefined
                                                : pulse
                                        }
                                        className="absolute top-0 right-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-primary px-1 text-[11px] text-primary-foreground"
                                    >
                                        <NumberRoll value={run.pulse + 1} />
                                    </m.span>
                                </span>
                            </Demo>
                        </div>
                    </Section>
                </main>
            </div>
        </MotionConfig>
    );
}

/** El selector de método es controlado: en la página muestra los campos del método. */
function PayoutMethodDemo() {
    const [method, setMethod] = useState<PayoutMethod | null>('nequi');

    return <PayoutMethodPicker value={method} onChange={setMethod} />;
}
