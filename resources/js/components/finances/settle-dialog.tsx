import { Form, Link, router } from '@inertiajs/react';
import { HandCoins } from 'lucide-react';
import { useState } from 'react';
import type { ReactNode } from 'react';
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
import { Skeleton } from '@/components/ui/skeleton';
import { formatCop } from '@/lib/format';
import { show as beneficiary } from '@/routes/admin/finances/beneficiaries';
import type { SettlementPreview, SettlementWait } from '@/types';
import type { RouteFormDefinition } from '@/wayfinder';

const roleLabels = {
    photographer: 'Fotógrafo',
    organizer: 'Organizador',
} as const;

const waitLabels: Record<SettlementWait, string> = {
    photographer: 'sin verificar como fotógrafo',
    organizer: 'sin aprobar como organizador',
    account: 'sin cuenta de pago',
};

/** «Espera: sin verificar como fotógrafo y sin cuenta de pago.» */
export function waitReason(waits: SettlementWait[]): string {
    const labels = waits.map((wait) => waitLabels[wait]);
    const last = labels.pop();

    return `Espera: ${labels.length > 0 ? `${labels.join(', ')} y ${last}` : last}.`;
}

/**
 * «Liquidar ahora» con su vista previa (tareas 1.42 y 1.43): al abrir el
 * diálogo pide la vista previa (el prop opcional `settlementPreview`) y
 * muestra quién se liquida, con qué eventos y cuánto, y quién espera y por
 * qué. Sin nadie que liquidar, no deja confirmar.
 */
export function SettleDialog({
    title,
    description,
    form,
    preview,
}: {
    title: string;
    description: ReactNode;
    form: RouteFormDefinition<'post'>;
    /** undefined hasta abrir el diálogo. */
    preview: SettlementPreview | undefined;
}) {
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);

    function onOpenChange(next: boolean) {
        setOpen(next);

        if (!next) {
            return;
        }

        // Siempre al abrir: lo que se ve es lo que se liquidaría ahora.
        router.reload({
            only: ['settlementPreview'],
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    }

    const ready = preview !== undefined && !loading;

    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogTrigger asChild>
                <Button className="h-11 justify-self-start sm:h-9">
                    <HandCoins aria-hidden />
                    Liquidar ahora
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogTitle>{title}</DialogTitle>
                <DialogDescription>{description}</DialogDescription>

                {ready ? (
                    <SettlementPreviewList preview={preview} />
                ) : (
                    <div className="grid gap-2" aria-label="Calculando">
                        <Skeleton className="h-5 w-2/3" />
                        <Skeleton className="h-14 w-full" />
                        <Skeleton className="h-14 w-full" />
                    </div>
                )}

                {/* Tras liquidar la respuesta ya no trae la vista previa: se cierra. */}
                <Form
                    {...form}
                    options={{ preserveScroll: true }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing }) => (
                        <DialogFooter className="gap-2">
                            <DialogClose asChild>
                                <Button type="button" variant="secondary">
                                    Cancelar
                                </Button>
                            </DialogClose>
                            <Button
                                disabled={
                                    processing ||
                                    !ready ||
                                    preview.payouts === 0
                                }
                            >
                                Liquidar ahora
                            </Button>
                        </DialogFooter>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

/**
 * La vista previa de un corte (PreviewSettlement): el total arriba y una
 * fila por persona, primero a quienes se les liquida.
 */
export function SettlementPreviewList({
    preview,
}: {
    preview: SettlementPreview;
}) {
    if (preview.people.length === 0) {
        return (
            <p className="rounded-lg border bg-muted/40 p-4 text-sm text-muted-foreground">
                No hay nada que liquidar: nadie tiene saldo de eventos que
                cerraron la subida.
            </p>
        );
    }

    return (
        <div className="grid gap-3">
            <p className="text-sm">
                {preview.payouts === 0
                    ? 'Nadie se puede liquidar todavía.'
                    : `${preview.payouts === 1 ? 'Se liquida 1 persona' : `Se liquidan ${preview.payouts} personas`} por ${formatCop(preview.amount)}: se transfieren ${formatCop(preview.transferAmount)}.`}
                {preview.waiting > 0 &&
                    ` ${preview.waiting === 1 ? '1 persona espera' : `${preview.waiting} personas esperan`} al siguiente corte.`}
            </p>

            {preview.packagesPending > 0 && (
                <p className="text-sm text-muted-foreground">
                    {preview.packagesPending === 1
                        ? 'Queda 1 paquete por repartir'
                        : `Quedan ${preview.packagesPending} paquetes por repartir`}
                    : se reparte antes de liquidar y el monto puede subir un
                    poco.
                </p>
            )}

            <ul className="grid max-h-80 divide-y overflow-y-auto rounded-lg border">
                {preview.people.map((person) => (
                    <li
                        key={person.id}
                        className="flex items-start justify-between gap-3 p-3"
                    >
                        <div className="grid min-w-0 gap-1">
                            <Link
                                href={beneficiary(person.id)}
                                className="truncate font-medium underline-offset-4 hover:underline"
                            >
                                {person.name}
                            </Link>
                            <p className="text-exif text-muted-foreground">
                                {person.roles
                                    .map((role) => roleLabels[role])
                                    .join(' y ')}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                {person.events
                                    .map(
                                        (event) =>
                                            `${event.name}: ${formatCop(event.amount)}`,
                                    )
                                    .join(' · ')}
                            </p>
                            {person.waits.length > 0 && (
                                <p className="text-sm text-warning-foreground">
                                    {waitReason(person.waits)}
                                </p>
                            )}
                        </div>
                        <div className="shrink-0 text-right">
                            <p className="text-figure font-medium">
                                {formatCop(person.amount)}
                            </p>
                            {person.waits.length === 0 &&
                                person.transferFee > 0 && (
                                    <p className="text-exif text-muted-foreground">
                                        Recibe{' '}
                                        {formatCop(person.transferAmount)}
                                    </p>
                                )}
                        </div>
                    </li>
                ))}
            </ul>
        </div>
    );
}
