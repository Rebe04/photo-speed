import type { EventPhoto } from '@/types/media';

/**
 * Un ítem del carrito validado o de la orden (App\Support\OrderLine): una
 * foto suelta, o el paquete de un dorsal o de una persona (§3.3).
 */
export type OrderLine = {
    /** En el resumen, el id del ítem en el carrito del navegador. */
    id: string;
    type: 'photo' | 'package';
    /** Pesos colombianos enteros, calculados en el servidor. */
    price: number;
    /** La foto suelta, con su vista previa con marca de agua. */
    photo: EventPhoto | null;
    /** Dorsal del paquete. */
    bib: string | null;
    /** Persona del paquete por cara, si no tiene dorsal. */
    person: number | null;
};

/**
 * El descuento de un cupón sobre el total de la orden (§3.5, 1.27): el
 * comprador ve uno solo, con su código. Pesos colombianos enteros.
 */
export type OrderDiscount = {
    code: string;
    amount: number;
};

/** Lo que el servidor quitó del carrito, y por qué (PriceCart). */
export type RemovedLine = Pick<OrderLine, 'id' | 'type' | 'bib' | 'person'> & {
    reason: string;
};

/** Estado de la orden (App\Enums\OrderStatus). */
export type OrderStatus =
    | 'pending'
    | 'paid'
    | 'failed'
    | 'refunded'
    | 'expired';

/** Estado de un intento de pago (App\Enums\PaymentStatus). */
export type PaymentStatus =
    | 'pending'
    | 'approved'
    | 'declined'
    | 'voided'
    | 'error'
    | 'expired';

export type Order = {
    id: number;
    status: OrderStatus;
    /** Lo que se cobra: los precios menos el descuento del cupón. */
    subtotal: number;
    /** El cupón que se usó, si dio descuento. */
    discount: OrderDiscount | null;
    buyerEmail: string;
    /** ISO 8601. */
    createdAt: string;
    /** ISO 8601: sin pagar, vence entonces. */
    expiresAt: string;
    /** Pendiente, sin vencer y sin un pago en proceso. */
    canPay: boolean;
    /** El evento se canceló (1.41): sin página pública ni pago pendiente. */
    eventCancelled: boolean;
    /** Se cobró un pago que no pagó la orden: no se paga otra vez. */
    chargedUnpaid: boolean;
    /**
     * Los pagos aprobados que no pagaron la orden (un segundo pago, otro
     * monto), que se devuelven a mano (1.18b). `amount` es null si no se
     * cobró en pesos.
     */
    surplusPayments: { amount: number | null; refundedAt: string | null }[];
    /** El banco está aprobando un pago: la página se actualiza sola. */
    paymentInProgress: boolean;
    /** El último intento de pago y su medio (NEQUI, PSE, CARD...). */
    lastPayment: { status: PaymentStatus; method: string | null } | null;
    /**
     * Pagada, todavía se puede deshacer (retracto, 1.19c): hasta `endsAt`
     * (ISO 8601), si no descarga ninguna foto. Si no, null.
     */
    withdrawal: { endsAt: string } | null;
    /**
     * La deshizo el comprador: cuándo, lo que se le devuelve y cuándo se le
     * devolvió (ISO 8601, null mientras tanto).
     */
    withdrawn: {
        at: string;
        amount: number;
        refundedAt: string | null;
    } | null;
    lines: OrderLine[];
};
