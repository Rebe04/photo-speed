import { Form } from '@inertiajs/react';
import { CircleCheck, Hourglass } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
import RefundController from '@/actions/App/Http/Controllers/Admin/RefundController';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
import { formatCharged, formatShortDate, todayInBogota } from '@/lib/format';
import { cn } from '@/lib/utils';
import type { SurplusPayment, SurplusReason } from '@/types';

const reasons: Record<SurplusReason, { label: string; hint: string }> = {
    duplicate: {
        label: 'Pago repetido',
        hint: 'La orden ya estaba pagada con otro pago.',
    },
    amount: {
        label: 'Otro monto',
        hint: 'Cobró un monto distinto al total: la orden no quedó pagada.',
    },
    withdrawal: {
        label: 'Retracto',
        hint: 'El comprador deshizo la orden pagada: se devuelve todo, también la comisión de la pasarela.',
    },
};

/** Los medios de Wompi, como los conoce el comprador. */
const methods: Record<string, string> = {
    NEQUI: 'Nequi',
    PSE: 'PSE',
    CARD: 'Tarjeta',
    BANCOLOMBIA_TRANSFER: 'Botón Bancolombia',
    BANCOLOMBIA_QR: 'QR Bancolombia',
    DAVIPLATA: 'Daviplata',
};

/**
 * Un pago aprobado que no pagó su orden (tarea 1.18b), o el de una orden
 * que el comprador deshizo (retracto, 1.19c): por qué, cuánto se
 * cobró y con qué, para encontrarlo en el panel de la pasarela y devolverlo
 * a mano. Ya devuelto, cuándo, quién y con qué referencia. `children` va
 * debajo del encabezado: el comprador y la orden, en la lista de
 * devoluciones.
 */
export function SurplusPaymentCard({
    payment,
    canRefund,
    children,
    className,
}: {
    payment: SurplusPayment;
    /** Nadie registra la devolución de su propia compra (PaymentPolicy). */
    canRefund: boolean;
    children?: ReactNode;
    className?: string;
}) {
    const reason = reasons[payment.reason];
    const method = payment.method
        ? (methods[payment.method] ?? payment.method)
        : null;

    return (
        <div
            className={cn(
                'grid gap-3 rounded-lg border bg-card p-4',
                className,
            )}
        >
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="grid gap-1">
                    <p className="font-medium">{reason.label}</p>
                    <p className="text-sm text-muted-foreground">
                        {reason.hint}
                    </p>
                </div>
                <p className="text-figure text-xl font-medium">
                    {formatCharged(payment.charged)}
                </p>
            </div>

            {children}

            <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 text-sm">
                {method && (
                    <>
                        <dt className="text-muted-foreground">Medio</dt>
                        <dd>{method}</dd>
                    </>
                )}
                <dt className="text-muted-foreground">Transacción</dt>
                <dd className="min-w-0 truncate text-exif">
                    {payment.transactionId ?? '—'}
                </dd>
                <dt className="text-muted-foreground">Referencia</dt>
                <dd className="min-w-0 truncate text-exif">
                    {payment.reference}
                </dd>
                {payment.dueAt && (
                    <>
                        <dt className="text-muted-foreground">Cobrado</dt>
                        <dd>{formatShortDate(payment.dueAt)}</dd>
                    </>
                )}
            </dl>

            {payment.refundedAt ? (
                <p className="flex items-start gap-2 text-sm text-success-foreground">
                    <CircleCheck
                        aria-hidden
                        className="mt-0.5 size-4 shrink-0"
                    />
                    <span>
                        Devuelto el {formatShortDate(payment.refundedAt)}
                        {payment.refundedBy && ` por ${payment.refundedBy}`} ·
                        Ref. {payment.refundReference}
                    </span>
                </p>
            ) : (
                <div className="flex flex-wrap items-center gap-3">
                    <Badge variant="outline" className="gap-1.5">
                        <Hourglass
                            aria-hidden
                            className="text-warning-foreground"
                        />
                        Por devolver
                    </Badge>
                    {canRefund ? (
                        <RefundPaymentDialog payment={payment} />
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Es tu compra: la registra otro admin.
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}

/**
 * Registrar la devolución ya hecha, con su referencia y su día. Al
 * comprador le llega un correo, por eso pide confirmarla en un diálogo.
 */
function RefundPaymentDialog({ payment }: { payment: SurplusPayment }) {
    const [open, setOpen] = useState(false);
    const minDay = payment.dueAt?.slice(0, 10);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button className="h-11 sm:h-9">Registrar devolución</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>Registrar la devolución</DialogTitle>
                <DialogDescription>
                    Primero devuelve los{' '}
                    <span className="text-figure">
                        {formatCharged(payment.charged)}
                    </span>{' '}
                    en el panel de la pasarela o por transferencia. Al
                    registrarla, le escribimos al comprador.
                </DialogDescription>
                <Form
                    {...RefundController.store.form(payment.id)}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-2">
                                <Label htmlFor={`reference-${payment.id}`}>
                                    Referencia de la devolución
                                </Label>
                                <Input
                                    id={`reference-${payment.id}`}
                                    name="reference"
                                    required
                                    maxLength={100}
                                    autoComplete="off"
                                    aria-invalid={
                                        errors.reference ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.reference} />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor={`refunded_on-${payment.id}`}>
                                    Día de la devolución
                                </Label>
                                <Input
                                    id={`refunded_on-${payment.id}`}
                                    name="refunded_on"
                                    type="date"
                                    required
                                    defaultValue={todayInBogota()}
                                    min={minDay}
                                    max={todayInBogota()}
                                    aria-invalid={
                                        errors.refunded_on ? true : undefined
                                    }
                                    className="h-11 sm:h-9"
                                />
                                <InputError message={errors.refunded_on} />
                            </div>
                            <InputError message={errors.payment} />
                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button type="button" variant="secondary">
                                        Volver
                                    </Button>
                                </DialogClose>
                                <Button disabled={processing}>
                                    Registrar devolución
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
