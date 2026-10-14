import { Form } from '@inertiajs/react';
import { useState } from 'react';
import OrderWithdrawalController from '@/actions/App/Http/Controllers/Orders/OrderWithdrawalController';
import InputError from '@/components/input-error';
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
import { formatCop, formatDeadline } from '@/lib/format';
import { cn } from '@/lib/utils';

/**
 * El retracto de una orden pagada (OrderWithdrawalController, tarea 1.19c):
 * va al final de la página, discreto, como un enlace de texto. El diálogo
 * explica las condiciones antes de confirmar. Los términos de uso lo
 * explican también.
 */
export function OrderWithdrawal({
    orderId,
    total,
    endsAt,
    className,
}: {
    orderId: number;
    total: number;
    /** ISO 8601: el final del último día hábil del plazo. */
    endsAt: string;
    className?: string;
}) {
    const [open, setOpen] = useState(false);

    return (
        <section
            className={cn(
                'grid gap-1 border-t pt-6 text-sm text-muted-foreground',
                className,
            )}
        >
            <h2 className="font-medium">¿Problemas con tu compra?</h2>
            <p>
                Hasta el {formatDeadline(endsAt)} puedes deshacerla, si no
                descargas ninguna foto.{' '}
                <Dialog open={open} onOpenChange={setOpen}>
                    <DialogTrigger asChild>
                        <Button
                            variant="link"
                            className="h-auto p-0 text-sm text-muted-foreground underline"
                        >
                            Deshacer la compra
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Deshacer la compra</DialogTitle>
                        <DialogDescription>
                            Te devolvemos{' '}
                            <span className="text-figure">
                                {formatCop(total)}
                            </span>
                            , todo lo que pagaste, por el mismo medio de pago y
                            en máximo 30 días. Las fotos de esta orden dejan de
                            estar disponibles. No se puede revertir.
                        </DialogDescription>
                        <Form
                            {...OrderWithdrawalController.form(orderId)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => setOpen(false)}
                            className="grid gap-4"
                        >
                            {({ processing, errors }) => (
                                <>
                                    <InputError message={errors.withdrawal} />
                                    <DialogFooter className="gap-2">
                                        <DialogClose asChild>
                                            <Button
                                                type="button"
                                                variant="secondary"
                                            >
                                                Volver
                                            </Button>
                                        </DialogClose>
                                        <Button
                                            variant="destructive"
                                            disabled={processing}
                                        >
                                            Deshacer la compra
                                        </Button>
                                    </DialogFooter>
                                </>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            </p>
        </section>
    );
}
