import { Head, Link } from '@inertiajs/react';
import { ChevronRight, Undo2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { SurplusPaymentCard } from '@/components/finances/surplus-payment-card';
import { Button } from '@/components/ui/button';
import { show as adminOrder } from '@/routes/admin/orders';
import { index as finances } from '@/routes/admin/finances';
import { index } from '@/routes/admin/refunds';
import type { FinancePagination, SurplusPayment } from '@/types';
import type { OrderStatus } from '@/types/orders';

type RefundsProps = {
    payments: (SurplusPayment & {
        /** Null en el pago de un paquete de un evento patrocinado (1.28b). */
        order: { id: number; status: OrderStatus; event: string } | null;
        package: { id: number; photos: number; event: string } | null;
        buyer: {
            name: string;
            email: string;
            /** El correo con que se compró, si la cuenta lo cambió después. */
            orderEmail: string;
            phone: string | null;
        };
        canRefund: boolean;
    })[];
    /** Los que falta devolver, en todas las páginas. */
    pending: number;
    pagination: FinancePagination;
};

/**
 * Devoluciones de pagos sobrantes (GetSurplusPayments, tarea 1.18b): los
 * pagos aprobados que no pagaron su orden, y los de las órdenes deshechas
 * (retracto, 1.19c), primero los que falta devolver.
 * Se devuelven a mano y se registra la referencia; al comprador le llega un
 * correo.
 */
export default function Refunds({
    payments,
    pending,
    pagination,
}: RefundsProps) {
    return (
        <>
            <Head title="Devoluciones" />

            <div className="flex w-full max-w-3xl flex-col gap-8 p-4 lg:p-6">
                <header className="grid gap-2">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Devoluciones
                    </h1>
                    <p className="max-w-prose text-muted-foreground">
                        Pagos que la pasarela aprobó sin pagar su orden (un
                        segundo pago de una orden ya pagada, o un monto distinto
                        al total) y los de las órdenes que el comprador deshizo
                        (retracto). Ninguno está en el libro: se devuelven
                        completos.
                    </p>
                    {pending > 0 && (
                        <p className="text-sm text-warning-foreground">
                            {pending === 1
                                ? 'Falta devolver 1 pago.'
                                : `Faltan devolver ${pending} pagos.`}
                        </p>
                    )}
                </header>

                {payments.length === 0 ? (
                    <EmptyState
                        icon={Undo2}
                        title="No hay pagos por devolver"
                        description="Si la pasarela aprueba un pago que no paga su orden, o un comprador deshace su compra, aparece aquí para devolverlo."
                    />
                ) : (
                    <ul className="grid gap-3">
                        {payments.map((payment) => (
                            <li key={payment.id}>
                                <SurplusPaymentCard
                                    payment={payment}
                                    canRefund={payment.canRefund}
                                >
                                    <div className="grid gap-1 border-y py-3 text-sm">
                                        <p className="font-medium">
                                            {payment.buyer.name}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {payment.buyer.email}
                                            {payment.buyer.orderEmail !==
                                                payment.buyer.email &&
                                                ` · compró con ${payment.buyer.orderEmail}`}
                                            {payment.buyer.phone &&
                                                ` · ${payment.buyer.phone}`}
                                        </p>
                                        {payment.order !== null ? (
                                            <Link
                                                href={adminOrder(
                                                    payment.order.id,
                                                )}
                                                className="inline-flex h-11 items-center gap-1 self-start text-foreground underline-offset-4 hover:underline sm:h-auto"
                                            >
                                                <span className="text-exif">
                                                    Orden {payment.order.id}
                                                </span>{' '}
                                                · {payment.order.event}
                                                <ChevronRight
                                                    aria-hidden
                                                    className="size-4"
                                                />
                                            </Link>
                                        ) : (
                                            payment.package && (
                                                <p>
                                                    Paquete de{' '}
                                                    {payment.package.photos.toLocaleString(
                                                        'es-CO',
                                                    )}{' '}
                                                    fotos ·{' '}
                                                    {payment.package.event}
                                                </p>
                                            )
                                        )}
                                    </div>
                                </SurplusPaymentCard>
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
                                <Link href={pagination.prevUrl}>Anterior</Link>
                            </Button>
                        )}
                        {pagination.nextUrl && (
                            <Button
                                asChild
                                variant="outline"
                                className="h-11 sm:h-9"
                            >
                                <Link href={pagination.nextUrl}>Siguiente</Link>
                            </Button>
                        )}
                    </nav>
                )}
            </div>
        </>
    );
}

Refunds.layout = {
    breadcrumbs: [
        { title: 'Finanzas', href: finances() },
        { title: 'Devoluciones', href: index() },
    ],
};
