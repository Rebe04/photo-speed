import { Form, usePage } from '@inertiajs/react';
import { LoaderCircle, TicketPercent, X } from 'lucide-react';
import { useState } from 'react';
import CheckoutController from '@/actions/App/Http/Controllers/PublicEvents/CheckoutController';
import InputError from '@/components/input-error';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCop } from '@/lib/format';
import { cn } from '@/lib/utils';

/** El cupón aplicado en el resumen de pago (CheckoutController@show). */
export type AppliedCoupon = {
    code: string;
    discount: number;
    /** Código personal: se revisa al confirmar, con el correo de la compra. */
    personal: boolean;
};

/**
 * «¿Tienes un código?» en el resumen de pago (§3.5, tarea 1.27). Cerrado
 * mientras no se usa, para no distraer a quien no tiene código. El servidor
 * lo valida con límite de intentos y lo descuenta del total; un código por
 * orden. Si dejó de servir desde que se aplicó, `notice` dice por qué.
 */
export function CouponField({
    eventSlug,
    coupon,
    notice = null,
    isGuest = false,
    className,
}: {
    eventSlug: string;
    coupon: AppliedCoupon | null;
    notice?: string | null;
    /** Sin sesión, el código personal se revisa al confirmar con el correo. */
    isGuest?: boolean;
    className?: string;
}) {
    const error = usePage().props.errors?.coupon;
    const [open, setOpen] = useState(Boolean(notice || error));

    if (coupon) {
        return (
            <div className={cn('flex flex-col gap-2', className)}>
                <div className="flex items-center gap-3 rounded-lg border border-border bg-card px-4 py-3">
                    <TicketPercent
                        aria-hidden
                        className="size-5 shrink-0 text-success-foreground"
                    />
                    <p className="min-w-0 flex-1 text-sm">
                        Código{' '}
                        <span className="font-mono font-medium">
                            {coupon.code}
                        </span>
                        :{' '}
                        <span className="text-figure">
                            −{formatCop(coupon.discount)}
                        </span>
                    </p>
                    <Form
                        {...CheckoutController.removeCoupon.form(eventSlug)}
                        options={{ preserveScroll: true }}
                    >
                        {({ processing }) => (
                            <Button
                                type="submit"
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                disabled={processing}
                                aria-label={`Quitar el código ${coupon.code}`}
                            >
                                <X aria-hidden />
                            </Button>
                        )}
                    </Form>
                </div>
                {coupon.personal && isGuest && (
                    <p className="text-sm text-muted-foreground">
                        Es un código personal: sirve si compras con el correo
                        para el que se creó.
                    </p>
                )}
                <InputError message={error} />
            </div>
        );
    }

    if (!open) {
        return (
            <Button
                type="button"
                variant="link"
                className={cn(
                    'h-11 self-start px-0 text-muted-foreground',
                    className,
                )}
                onClick={() => setOpen(true)}
            >
                <TicketPercent aria-hidden />
                ¿Tienes un código?
            </Button>
        );
    }

    return (
        <Form
            {...CheckoutController.applyCoupon.form(eventSlug)}
            options={{ preserveScroll: true }}
            className={cn('flex flex-col gap-2', className)}
        >
            {({ processing }) => (
                <>
                    {notice && (
                        <StatusNotice tone="warning" title="Quitamos tu código">
                            {notice}
                        </StatusNotice>
                    )}
                    <Label htmlFor="coupon">Código de descuento</Label>
                    <div className="flex gap-2">
                        <Input
                            id="coupon"
                            name="coupon"
                            required
                            maxLength={40}
                            autoComplete="off"
                            autoCapitalize="characters"
                            spellCheck={false}
                            aria-invalid={error ? true : undefined}
                            aria-describedby={
                                error ? 'coupon-error' : undefined
                            }
                            className="h-11 font-mono uppercase"
                        />
                        <Button
                            type="submit"
                            variant="secondary"
                            className="h-11"
                            disabled={processing}
                        >
                            {processing && (
                                <LoaderCircle className="animate-spin" />
                            )}
                            Aplicar
                        </Button>
                    </div>
                    <InputError id="coupon-error" message={error} />
                </>
            )}
        </Form>
    );
}
