/**
 * Cómo va un paquete que quedó sin fotos (App\Enums\PackageResolution, §3.3):
 * `open` mientras el comprador puede resolverlo; `expired` también si pasó
 * el plazo y todavía no se cerró.
 */
export type EmptyPackageState =
    | 'open'
    | 'identified'
    | 'selfie'
    | 'photos'
    | 'refund'
    | 'expired';

/** Un paquete sin fotos (GetEmptyPackage). */
export type EmptyPackage = {
    id: number;
    /** Dorsal comprado; null en un paquete por cara. */
    bib: string | null;
    /** Lo que pagó, en pesos colombianos enteros. */
    price: number;
    /** Hasta cuándo puede resolverlo (ISO, hora de Colombia). */
    deadline: string | null;
    state: EmptyPackageState;
    /** Lo pagado menos la comisión de la plataforma. */
    refundAmount: number;
};
