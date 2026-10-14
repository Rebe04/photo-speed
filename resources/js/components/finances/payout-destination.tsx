import { Check, Copy, Landmark, Smartphone } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useClipboard } from '@/hooks/use-clipboard';
import { cn } from '@/lib/utils';
import type { PayoutDestination as Destination } from '@/types';

const accountTypes = { savings: 'Ahorros', checking: 'Corriente' } as const;

/**
 * A dónde se transfiere una liquidación, completo: solo lo ve el admin, que
 * hace la transferencia (tarea 1.18). El número y el documento se copian
 * con un toque, para pegarlos en la app del banco.
 */
export function PayoutDestination({
    destination,
    className,
}: {
    destination: Destination;
    className?: string;
}) {
    const isBank = destination.method === 'bank_transfer';
    const Icon = isBank ? Landmark : Smartphone;
    const documentNumber = destination.holderDocument.split(' ').pop() ?? '';

    return (
        <div
            className={cn(
                'flex items-start gap-3 rounded-lg border bg-card p-4',
                className,
            )}
        >
            <Icon className="mt-0.5 size-5 shrink-0 text-muted-foreground" />
            <dl className="grid min-w-0 flex-1 gap-2">
                <div>
                    <dt className="sr-only">Medio</dt>
                    <dd className="font-medium">
                        {isBank
                            ? `${destination.bank} · ${destination.accountType ? accountTypes[destination.accountType] : ''}`
                            : 'Nequi'}
                    </dd>
                </div>
                <CopyRow
                    label={isBank ? 'Número de cuenta' : 'Celular'}
                    value={destination.number}
                />
                <div>
                    <dt className="text-exif text-muted-foreground">Titular</dt>
                    <dd>{destination.holderName}</dd>
                </div>
                <CopyRow
                    label="Documento"
                    display={destination.holderDocument}
                    value={documentNumber}
                />
            </dl>
        </div>
    );
}

function CopyRow({
    label,
    value,
    display,
}: {
    label: string;
    value: string;
    display?: string;
}) {
    const [copied, copy] = useClipboard();
    const CopyIcon = copied === value ? Check : Copy;

    return (
        <div>
            <dt className="text-exif text-muted-foreground">{label}</dt>
            <dd className="flex items-center gap-1">
                <span className="text-figure text-lg break-all">
                    {display ?? value}
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11 shrink-0 sm:size-8"
                    onClick={() => copy(value)}
                    aria-label={`Copiar ${label.toLowerCase()}`}
                >
                    <CopyIcon aria-hidden />
                </Button>
            </dd>
        </div>
    );
}
