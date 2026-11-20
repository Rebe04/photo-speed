import { Form, Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, LoaderCircle } from 'lucide-react';
import { useEffect } from 'react';
import CheckoutController from '@/actions/App/Http/Controllers/PublicEvents/CheckoutController';
import InputError from '@/components/input-error';
import { TermsCheckbox, TermsLink } from '@/components/legal/terms-checkbox';
import { useCart } from '@/components/public/cart';
import { CouponField } from '@/components/public/coupon-field';
import { InAppBrowserNotice } from '@/components/public/in-app-browser-notice';
import type { AppliedCoupon } from '@/components/public/coupon-field';
import { OrderLines, RemovedLines } from '@/components/public/order-lines';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { formatCop, formatDateTime, formatDeadline } from '@/lib/format';
import { useInAppBrowser } from '@/lib/in-app-browser';
import events from '@/routes/events';
import legal from '@/routes/legal';
import type { PublicEvent } from '@/types/media';
import type { OrderLine, RemovedLine } from '@/types/orders';

type CheckoutProps = {
    event: PublicEvent;
    /** Lo que se va a comprar, con los precios del servidor. */
    lines: OrderLine[];
    removed: RemovedLine[];
    /** La suma de los precios; con un cupón se paga menos su descuento. */
    total: number;
    /** El código aplicado (§3.5, 1.27). */
    coupon: AppliedCoupon | null;
    /** Por qué se quitó el código que se había aplicado. */
    couponNotice: string | null;
    /** El resumen que se confirma: el carrito y el código. */
    quote: string;
    /** El del carrito solo, para la orden manual, que no lleva cupón. */
    cartQuote: string;
    /** El correo de la cuenta con sesión; null sin sesión. */
    buyerEmail: string | null;
};

/**
 * Resumen antes de crear la orden (CheckoutController@show, tarea 1.13):
 * los precios los pone el servidor, y lo que ya no se vende sale del
 * carrito con su motivo. Sin sesión se compra con el correo, y la cuenta se
 * crea o se vincula al confirmar (§2.1).
 */
export default function Checkout({
    event,
    lines,
    removed,
    total,
    coupon,
    couponNotice,
    quote,
    cartQuote,
    buyerEmail,
}: CheckoutProps) {
    const cart = useCart();
    const { reconcile } = cart;

    // El carrito del navegador sigue al resumen: sin lo quitado y con los
    // precios de hoy. Se repite cuando el carrito guardado termina de cargar.
    useEffect(() => {
        reconcile(
            removed.map((line) => line.id),
            Object.fromEntries(lines.map((line) => [line.id, line.price])),
        );
    }, [cart.items, reconcile, removed, lines]);

    const hasPackage = lines.some((line) => line.type === 'package');
    const isSuperAdmin = usePage().props.auth.isSuperAdmin;
    const payable = total - (coupon?.discount ?? 0);
    const browser = useInAppBrowser();

    return (
        <>
            <Head title={`Tu orden · ${event.name}`} />

            <div className="mx-auto flex max-w-lg flex-col gap-6 px-4 pt-6 pb-16 lg:pt-10">
                <Link
                    href={events.show(event.slug)}
                    className="inline-flex h-11 items-center gap-2 self-start text-sm text-muted-foreground hover:text-foreground"
                >
                    <ArrowLeft aria-hidden className="size-4" />
                    {event.name}
                </Link>

                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">Resumen</p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Tu orden
                    </h1>
                </header>

                {/* Dentro de Facebook o Instagram (1.29): mejor pagar en Chrome
                    o Safari. El carrito vive en este navegador, así que allá
                    se arma otra vez desde el evento. */}
                {browser && (
                    <InAppBrowserNotice
                        browser={browser}
                        variant="checkout"
                        url={events.show.url(event.slug)}
                    />
                )}

                <RemovedLines removed={removed} />

                {event.salesEnded ? (
                    <StatusNotice tone="warning" title="Las ventas cerraron">
                        Las ventas de este evento cerraron
                        {event.salesEndAt &&
                            ` el ${formatDeadline(event.salesEndAt)}`}
                        . Todavía puedes ver las fotos.
                    </StatusNotice>
                ) : lines.length === 0 ? (
                    <StatusNotice tone="warning" title="Tu carrito quedó vacío">
                        Vuelve al evento para buscar tus fotos.
                    </StatusNotice>
                ) : (
                    <>
                        <OrderLines
                            lines={lines}
                            total={payable}
                            discount={
                                coupon
                                    ? {
                                          code: coupon.code,
                                          amount: coupon.discount,
                                      }
                                    : null
                            }
                        />

                        {/* Patrocinado (1.28): nadie paga, no hay cupón. */}
                        {event.sponsored ? (
                            <p className="text-sm text-muted-foreground">
                                Fotos gratis, cortesía del organizador. Déjanos
                                tu correo para enviártelas.
                            </p>
                        ) : (
                            <CouponField
                                eventSlug={event.slug}
                                coupon={coupon}
                                notice={couponNotice}
                                isGuest={!buyerEmail}
                            />
                        )}

                        {hasPackage && event.presaleEndsAt && (
                            <p className="text-sm text-muted-foreground">
                                El paquete va con el precio de preventa, que
                                dura hasta el{' '}
                                {formatDateTime(event.presaleEndsAt)}.
                            </p>
                        )}

                        <Form
                            {...CheckoutController.confirm.form(event.slug)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => cart.clear()}
                            className="flex flex-col gap-6 rounded-lg border border-border bg-card p-5"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="quote"
                                        value={quote}
                                    />

                                    {(errors.quote || errors.cart) && (
                                        <StatusNotice
                                            tone="warning"
                                            title="Revisa tu orden"
                                        >
                                            {errors.quote ?? errors.cart}
                                        </StatusNotice>
                                    )}

                                    {buyerEmail ? (
                                        <p className="text-sm text-muted-foreground">
                                            {event.sponsored
                                                ? 'Las recibes en tu cuenta'
                                                : 'Compras con tu cuenta'}{' '}
                                            <span className="text-foreground">
                                                {buyerEmail}
                                            </span>
                                            .
                                        </p>
                                    ) : (
                                        <>
                                            <div className="grid gap-2">
                                                <Label htmlFor="email">
                                                    Correo
                                                </Label>
                                                <Input
                                                    id="email"
                                                    type="email"
                                                    name="email"
                                                    autoComplete="email"
                                                    inputMode="email"
                                                    required
                                                    aria-describedby={
                                                        errors.email
                                                            ? 'email-hint email-error'
                                                            : 'email-hint'
                                                    }
                                                    aria-invalid={
                                                        errors.email
                                                            ? true
                                                            : undefined
                                                    }
                                                    className="h-11"
                                                />
                                                <p
                                                    id="email-hint"
                                                    className="text-sm text-muted-foreground"
                                                >
                                                    Ahí te llegan tus fotos. Con
                                                    él entras a Mis compras, sin
                                                    contraseña.
                                                </p>
                                                <InputError
                                                    id="email-error"
                                                    message={errors.email}
                                                />
                                            </div>

                                            <TermsCheckbox error={errors.terms}>
                                                Acepto los{' '}
                                                <TermsLink
                                                    href={legal.terms.url()}
                                                >
                                                    términos de uso
                                                </TermsLink>{' '}
                                                y la{' '}
                                                <TermsLink
                                                    href={legal.privacy.url()}
                                                >
                                                    política de tratamiento de
                                                    datos
                                                </TermsLink>
                                                . Declaro que soy mayor de edad,
                                                o el padre, la madre o el
                                                acudiente del menor para quien
                                                compro. Si no tienes cuenta,
                                                creamos una con tu correo.
                                            </TermsCheckbox>
                                        </>
                                    )}

                                    <Button
                                        type="submit"
                                        size="lg"
                                        className="h-12 text-base"
                                        disabled={processing}
                                    >
                                        {processing && (
                                            <LoaderCircle className="animate-spin" />
                                        )}
                                        {event.sponsored
                                            ? 'Descargar gratis'
                                            : payable === 0
                                              ? 'Confirmar y recibir mis fotos'
                                              : 'Confirmar orden'}
                                    </Button>
                                    {payable === 0 && !event.sponsored && (
                                        <p className="text-sm text-muted-foreground">
                                            Con tu código la orden es gratis: no
                                            pasas por la pasarela de pagos.
                                        </p>
                                    )}
                                </>
                            )}
                        </Form>

                        {isSuperAdmin && !event.sponsored && (
                            <ManualOrderForm
                                eventSlug={event.slug}
                                quote={cartQuote}
                                total={total}
                                onSuccess={() => cart.clear()}
                            />
                        )}
                    </>
                )}
            </div>
        </>
    );
}

const manualMethods: [string, string][] = [
    ['transfer', 'Transferencia'],
    ['nequi', 'Nequi'],
    ['cash', 'Efectivo'],
];

/**
 * Orden manual (PlaceManualOrder), solo el superadmin: el comprador le pagó
 * fuera de la pasarela y él registra la compra a nombre del correo del
 * comprador. Le llegan sus fotos como en cualquier compra.
 */
function ManualOrderForm({
    eventSlug,
    quote,
    total,
    onSuccess,
}: {
    eventSlug: string;
    quote: string;
    total: number;
    onSuccess: () => void;
}) {
    return (
        <Form
            {...CheckoutController.manual.form(eventSlug)}
            options={{ preserveScroll: true }}
            onSuccess={onSuccess}
            className="flex flex-col gap-5 rounded-lg border border-dashed border-border p-5"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1">
                        <h2 className="font-semibold">Registrar pago manual</h2>
                        <p className="text-sm text-muted-foreground">
                            Solo para el superadmin: el comprador te pagó fuera
                            de la pasarela. La orden queda pagada a su nombre,
                            sin comisión de pasarela, y le llegan sus fotos al
                            correo.
                        </p>
                    </div>

                    <input type="hidden" name="quote" value={quote} />

                    <div className="grid gap-2">
                        <Label htmlFor="manual-email">
                            Correo del comprador
                        </Label>
                        <Input
                            id="manual-email"
                            type="email"
                            name="email"
                            required
                            maxLength={255}
                            autoComplete="off"
                            inputMode="email"
                            aria-invalid={errors.email ? true : undefined}
                            className="h-11"
                        />
                        <InputError message={errors.email} />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="manual-method">Cómo te pagó</Label>
                            <Select name="method" defaultValue="transfer">
                                <SelectTrigger
                                    id="manual-method"
                                    className="h-11 w-full"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {manualMethods.map(([value, label]) => (
                                        <SelectItem key={value} value={value}>
                                            {label}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.method} />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="manual-reference">
                                Referencia (opcional)
                            </Label>
                            <Input
                                id="manual-reference"
                                name="reference"
                                maxLength={100}
                                autoComplete="off"
                                aria-invalid={
                                    errors.reference ? true : undefined
                                }
                                className="h-11"
                            />
                            <InputError message={errors.reference} />
                        </div>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="manual-amount">Monto recibido</Label>
                        <Input
                            id="manual-amount"
                            name="amount"
                            type="number"
                            inputMode="numeric"
                            required
                            min={1}
                            step={1}
                            aria-describedby="manual-amount-hint"
                            aria-invalid={errors.amount ? true : undefined}
                            className="h-11 font-mono tabular-nums"
                        />
                        <p
                            id="manual-amount-hint"
                            className="text-sm text-muted-foreground"
                        >
                            Tiene que ser el total de la orden:{' '}
                            {formatCop(total)}.
                        </p>
                        <InputError message={errors.amount} />
                    </div>

                    <TermsCheckbox error={errors.terms}>
                        El comprador aceptó los{' '}
                        <TermsLink href={legal.terms.url()}>
                            términos de uso
                        </TermsLink>{' '}
                        y la{' '}
                        <TermsLink href={legal.privacy.url()}>
                            política de tratamiento de datos
                        </TermsLink>
                        . Si no tiene cuenta, se crea una con su correo.
                    </TermsCheckbox>

                    <Button
                        type="submit"
                        variant="secondary"
                        className="h-11"
                        disabled={processing}
                    >
                        {processing && (
                            <LoaderCircle className="animate-spin" />
                        )}
                        Registrar orden pagada
                    </Button>
                </>
            )}
        </Form>
    );
}
