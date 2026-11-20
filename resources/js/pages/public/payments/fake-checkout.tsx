import { Form, Head } from '@inertiajs/react';
import FakeCheckoutController from '@/actions/App/Http/Controllers/Payments/FakeCheckoutController';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { formatCop } from '@/lib/format';
import type { PaymentStatus } from '@/types/orders';

type FakeCheckoutProps = {
    reference: string;
    amount: number;
    /** Null en el pago de un paquete de un evento patrocinado (1.28b). */
    orderId: number | null;
    /** A dónde vuelve: la orden o la pestaña «Patrocinio» del evento. */
    returnUrl: string;
    status: PaymentStatus;
};

/**
 * La página de la pasarela de prueba (FakeGateway), solo en local: aprueba
 * o rechaza el pago por el mismo camino que el aviso de la pasarela real.
 */
export default function FakeCheckout({
    reference,
    amount,
    orderId,
    status,
}: FakeCheckoutProps) {
    return (
        <>
            <Head title="Pasarela de prueba" />

            <div className="mx-auto flex max-w-lg flex-col gap-6 px-4 pt-6 pb-16 lg:pt-10">
                <header className="flex flex-col gap-2">
                    <p className="text-exif text-muted-foreground">
                        {orderId !== null
                            ? `Orden ${orderId}`
                            : 'Paquete de fotos'}{' '}
                        · {reference}
                    </p>
                    <h1 className="font-display text-5xl leading-none font-extrabold uppercase font-stretch-semi-expanded">
                        Pasarela de prueba
                    </h1>
                </header>

                <StatusNotice tone="warning" title="Solo en local">
                    Esta página reemplaza a la pasarela de pagos. Nadie paga
                    nada: elige cómo termina el pago de{' '}
                    <span className="text-figure text-foreground">
                        {formatCop(amount)}
                    </span>
                    . Hoy el intento está en «{status}».
                </StatusNotice>

                <div className="grid grid-cols-2 gap-3">
                    {(['approved', 'declined'] as const).map((choice) => (
                        <Form
                            key={choice}
                            {...FakeCheckoutController.store.form(reference)}
                        >
                            {({ processing }) => (
                                <>
                                    <input
                                        type="hidden"
                                        name="status"
                                        value={choice}
                                    />
                                    <Button
                                        type="submit"
                                        size="lg"
                                        variant={
                                            choice === 'approved'
                                                ? 'default'
                                                : 'outline'
                                        }
                                        className="h-12 w-full text-base"
                                        disabled={processing}
                                    >
                                        {choice === 'approved'
                                            ? 'Aprobar'
                                            : 'Rechazar'}
                                    </Button>
                                </>
                            )}
                        </Form>
                    ))}
                </div>
            </div>
        </>
    );
}
