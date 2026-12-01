import { router } from '@inertiajs/react';
import { m, useReducedMotionConfig } from 'motion/react';
import { LoaderCircle, ShoppingBag, Trash2 } from 'lucide-react';
import { createContext, useContext, useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import CheckoutController from '@/actions/App/Http/Controllers/PublicEvents/CheckoutController';
import { NumberRoll, formatFigure } from '@/components/motion/number-roll';
import { ResponsiveImage } from '@/components/photo/responsive-image';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { pulse } from '@/lib/motion';
import type { Picture } from '@/types/media';

export type CartItem = {
    id: string;
    kind: 'photo' | 'package';
    label: string;
    /** Pesos colombianos enteros. */
    price: number;
    /** Slug del evento: cada orden es de un solo evento (§7). */
    event: string;
    /** Id de la foto suelta. */
    photo?: number;
    /** Dorsal del paquete, o de la foto suelta que ese paquete incluye. */
    bib?: string;
    /** Persona del paquete por cara (§3.3), o de la foto suelta que incluye. */
    person?: number;
    /**
     * Fotos que cubre el paquete al agregarlo: salen del carrito aunque se
     * hayan agregado desde otra página (sin identificar, otro dorsal).
     */
    photoIds?: number[];
    thumb?: Picture;
};

/**
 * De quién es un paquete (§3.3): de un dorsal, en un evento sin caras, o de
 * una persona (1.36), la que eligió su cara o la del selfie, con su dorsal
 * si tiene uno.
 */
export type PackageOwner =
    | { bib: string; person: null }
    | { bib: string | null; person: number };

/** Si el ítem es del paquete de ese dorsal o de esa persona, o lo incluye. */
function ownedBy(item: CartItem, owner: PackageOwner): boolean {
    return owner.person !== null
        ? item.person === owner.person
        : item.person === undefined && item.bib === owner.bib;
}

type CartValue = {
    items: CartItem[];
    count: number;
    total: number;
    /** Aumenta con cada ítem agregado; dispara el pulso del contador. */
    added: number;
    open: boolean;
    setOpen: (open: boolean) => void;
    /**
     * Agrega un ítem. Cada orden es de un solo evento (§7): si el carrito
     * tenía ítems de otro evento, empieza de nuevo y devuelve true.
     */
    add: (item: CartItem) => boolean;
    remove: (id: string) => void;
    has: (id: string) => boolean;
    /** true si hay ese paquete en el evento: sus fotos ya están incluidas. */
    hasPackage: (event: string, owner: PackageOwner) => boolean;
    /** Vacía el carrito: la orden ya se creó. */
    clear: () => void;
    /**
     * Ajusta el carrito al resumen del servidor (1.13): quita lo que ya no
     * se vende o sobra y pone los precios de hoy.
     */
    reconcile: (removed: string[], prices: Record<string, number>) => void;
};

function packageOwner(item: CartItem): PackageOwner | null {
    if (item.kind !== 'package') {
        return null;
    }

    if (item.person !== undefined) {
        return { bib: item.bib ?? null, person: item.person };
    }

    return item.bib !== undefined ? { bib: item.bib, person: null } : null;
}

const CartContext = createContext<CartValue | null>(null);

const STORAGE_KEY = 'photospeed:cart';

function readStoredItems(): CartItem[] {
    try {
        const stored = window.sessionStorage.getItem(STORAGE_KEY);

        return stored ? (JSON.parse(stored) as CartItem[]) : [];
    } catch {
        return [];
    }
}

/**
 * Carrito del cliente: se guarda en sessionStorage para sobrevivir a la
 * navegación. «Ir a pagar» lo envía al servidor, que lo valida y le pone
 * los precios (CheckoutController, 1.13). El pago se conecta en la 1.14.
 */
export function CartProvider({ children }: { children: ReactNode }) {
    const [items, setItems] = useState<CartItem[]>([]);
    const [added, setAdded] = useState(0);
    const [open, setOpen] = useState(false);

    // Se lee después de montar para que el HTML del servidor coincida.
    useEffect(() => {
        setItems(readStoredItems());
    }, []);

    const persist = (next: CartItem[]) => {
        setItems(next);

        try {
            window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(next));
        } catch {
            // Sin almacenamiento (modo privado): el carrito vive solo en memoria.
        }
    };

    const value: CartValue = {
        items,
        count: items.length,
        total: items.reduce((sum, item) => sum + item.price, 0),
        added,
        open,
        setOpen,
        add: (item) => {
            if (items.some((existing) => existing.id === item.id)) {
                return false;
            }

            const sameEvent = items.filter(
                (existing) => existing.event === item.event,
            );
            // El paquete incluye sus fotos: se quitan las sueltas.
            const owner = packageOwner(item);
            const covered = new Set(
                (item.photoIds ?? []).map((id) => `photo-${id}`),
            );
            const rest = owner
                ? sameEvent.filter(
                      (existing) =>
                          !ownedBy(existing, owner) &&
                          !covered.has(existing.id),
                  )
                : sameEvent;

            persist([...rest, item]);
            setAdded((count) => count + 1);

            return sameEvent.length < items.length;
        },
        remove: (id) => persist(items.filter((item) => item.id !== id)),
        has: (id) => items.some((item) => item.id === id),
        hasPackage: (event, owner) =>
            items.some(
                (item) =>
                    item.kind === 'package' &&
                    item.event === event &&
                    ownedBy(item, owner),
            ),
        clear: () => persist([]),
        reconcile: (removed, prices) => {
            const next = items
                .filter((item) => !removed.includes(item.id))
                .map((item) =>
                    prices[item.id] !== undefined
                        ? { ...item, price: prices[item.id] }
                        : item,
                );

            if (
                next.length !== items.length ||
                next.some((item, index) => item.price !== items[index].price)
            ) {
                persist(next);
            }
        },
    };

    return (
        <CartContext.Provider value={value}>
            {children}
            <CartSheet />
        </CartContext.Provider>
    );
}

export function useCart(): CartValue {
    const cart = useContext(CartContext);

    if (!cart) {
        throw new Error('useCart debe usarse dentro de CartProvider');
    }

    return cart;
}

/** Botón del carrito con contador. El contador da un pulso leve al agregar. */
export function CartButton() {
    const { count, added, setOpen } = useCart();
    const reduced = useReducedMotionConfig();

    return (
        <button
            type="button"
            onClick={() => setOpen(true)}
            className="relative inline-flex size-11 items-center justify-center rounded-md text-foreground transition-colors duration-(--motion-instant) hover:bg-accent focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
            aria-label={
                count === 1 ? 'Carrito, 1 ítem' : `Carrito, ${count} ítems`
            }
        >
            <ShoppingBag className="size-5" />
            {count > 0 && (
                <m.span
                    // Cada ítem nuevo vuelve a montar el contador y dispara el
                    // pulso; al cargar el carrito guardado (added = 0) no pulsa.
                    key={added}
                    animate={reduced || added === 0 ? undefined : pulse}
                    className="absolute top-1 right-0.5 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-primary px-1 text-[11px] font-medium text-primary-foreground"
                >
                    <NumberRoll value={count} />
                </m.span>
            )}
        </button>
    );
}

/**
 * Lo que el servidor necesita de cada ítem (CartRequest): qué es, no su
 * precio, que se calcula allá.
 */
function checkoutItems(items: CartItem[]) {
    return items.map((item) =>
        item.kind === 'photo'
            ? { id: item.id, type: 'photo', photo: item.photo ?? null }
            : {
                  id: item.id,
                  type: 'package',
                  bib: item.bib ?? null,
                  person: item.person ?? null,
              },
    );
}

function CartSheet() {
    const { items, total, open, setOpen, remove } = useCart();
    const [processing, setProcessing] = useState(false);

    // El carrito es de un solo evento (§7).
    const checkout = () => {
        const event = items[0]?.event;

        if (!event) {
            return;
        }

        router.post(
            CheckoutController.store.url(event),
            { items: checkoutItems(items) },
            {
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: () => setOpen(false),
            },
        );
    };

    return (
        <Sheet open={open} onOpenChange={setOpen}>
            <SheetContent
                side="right"
                className="dark w-full max-w-sm bg-background text-foreground"
            >
                <SheetHeader>
                    <SheetTitle>Tu carrito</SheetTitle>
                    <SheetDescription>
                        {items.length === 0
                            ? 'Todavía no agregas fotos.'
                            : 'Revisa tus fotos antes de pagar.'}
                    </SheetDescription>
                </SheetHeader>

                <ul className="flex flex-col gap-3 overflow-y-auto px-4">
                    {items.map((item) => (
                        <li key={item.id} className="flex items-center gap-3">
                            {item.thumb && (
                                <ResponsiveImage
                                    picture={item.thumb}
                                    sizes="56px"
                                    className="aspect-[2/3] w-14 shrink-0 rounded-sm object-cover"
                                />
                            )}
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm">{item.label}</p>
                                <p className="text-sm text-muted-foreground">
                                    <span className="text-figure">
                                        {formatFigure(item.price, 'cop')}
                                    </span>
                                </p>
                            </div>
                            <Button
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                aria-label={`Quitar ${item.label}`}
                                onClick={() => remove(item.id)}
                            >
                                <Trash2 />
                            </Button>
                        </li>
                    ))}
                </ul>

                <SheetFooter className="border-t border-border">
                    <p className="flex items-baseline justify-between text-sm">
                        <span className="text-muted-foreground">Total</span>
                        <NumberRoll
                            value={total}
                            format="cop"
                            className="text-xl"
                        />
                    </p>
                    <Button
                        className="h-12 text-base"
                        disabled={items.length === 0 || processing}
                        onClick={checkout}
                    >
                        {processing && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        Ir a pagar
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
