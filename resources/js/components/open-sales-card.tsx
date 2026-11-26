import { Form, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';
import { StatusNotice } from '@/components/status-notice';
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
import { formatDateTime } from '@/lib/format';
import type { RouteFormDefinition } from '@/wayfinder';

export type SalesOpeningMode = 'immediate' | 'scheduled' | 'manual';

/**
 * Estado de la apertura de ventas con el botón «Abrir ventas» (§3.1, 1.33),
 * para el organizador (Reglas) y el admin (Ventas → el evento). Pide
 * confirmación: abrir no se deshace. No se muestra en la apertura inmediata.
 */
export function OpenSalesCard({
    form,
    mode,
    opensAt,
    opened,
    canOpen,
}: {
    form: RouteFormDefinition<'post'>;
    mode: SalesOpeningMode;
    /** ISO 8601: la hora programada o en que abrieron; null en la manual sin abrir. */
    opensAt: string | null;
    opened: boolean;
    /** Se puede abrir ahora: evento publicado y ventas cerradas. */
    canOpen: boolean;
}) {
    const { errors } = usePage().props;

    if (mode === 'immediate') {
        return null;
    }

    const status = opened
        ? `Las ventas abrieron${opensAt ? ` el ${formatDateTime(opensAt)}` : ''}.`
        : mode === 'scheduled' && opensAt
          ? `Las ventas abren solas el ${formatDateTime(opensAt)}. Puedes abrirlas antes.`
          : 'Las ventas no han abierto. Ábrelas cuando los fotógrafos terminen de subir: hasta entonces solo se vende el paquete en preventa, si la hay.';

    return (
        <section className="grid gap-3 rounded-lg border bg-card p-4">
            <div className="grid gap-1">
                <h2 className="font-semibold">Apertura de ventas</h2>
                <p className="text-sm text-muted-foreground">{status}</p>
            </div>

            {errors.sales && <StatusNotice tone="error" title={errors.sales} />}

            {canOpen && (
                <Dialog>
                    <DialogTrigger asChild>
                        <Button className="h-11 justify-self-start sm:h-9">
                            <Store aria-hidden />
                            Abrir ventas
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <DialogTitle>Abrir las ventas ahora</DialogTitle>
                        <DialogDescription>
                            Desde ya se venden las fotos sueltas y el paquete a
                            su precio normal, y termina la preventa. Los
                            fotógrafos pueden seguir subiendo hasta el cierre de
                            la subida. No se puede deshacer.
                        </DialogDescription>
                        <Form {...form} options={{ preserveScroll: true }}>
                            {({ processing }) => (
                                <DialogFooter className="gap-2">
                                    <DialogClose asChild>
                                        <Button
                                            type="button"
                                            variant="secondary"
                                        >
                                            Cancelar
                                        </Button>
                                    </DialogClose>
                                    <Button disabled={processing}>
                                        Abrir ventas
                                    </Button>
                                </DialogFooter>
                            )}
                        </Form>
                    </DialogContent>
                </Dialog>
            )}
        </section>
    );
}
