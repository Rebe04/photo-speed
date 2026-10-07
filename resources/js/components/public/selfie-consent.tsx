import { Camera } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

/**
 * Búsqueda por selfie (Fase 2): opción secundaria. Antes de la cámara se
 * muestra la autorización específica y separada que exige la especificación
 * (§6, Ley 1581 de 2012). En la demo no se abre la cámara ni se envía nada.
 */
export function SelfieConsent() {
    const [accepted, setAccepted] = useState(false);

    return (
        <Sheet>
            <SheetTrigger asChild>
                <Button
                    variant="outline"
                    size="lg"
                    className="h-12 w-full bg-transparent text-base"
                >
                    <Camera />
                    Buscar con una selfie
                </Button>
            </SheetTrigger>
            <SheetContent
                side="bottom"
                className="dark max-h-[90svh] overflow-y-auto rounded-t-lg bg-background text-foreground"
            >
                <SheetHeader className="mx-auto w-full max-w-lg">
                    <SheetTitle>Antes de usar tu selfie</SheetTitle>
                    <SheetDescription>
                        Es opcional: siempre puedes buscar con tu dorsal.
                    </SheetDescription>
                </SheetHeader>

                <div className="mx-auto flex w-full max-w-lg flex-col gap-4 px-4 text-sm">
                    <dl className="flex flex-col gap-3">
                        <div>
                            <dt className="font-medium">Qué usamos</dt>
                            <dd className="text-muted-foreground">
                                Una selfie, para calcular los rasgos de tu cara.
                                Es un dato biométrico y la ley lo trata como
                                dato sensible.
                            </dd>
                        </div>
                        <div>
                            <dt className="font-medium">Para qué</dt>
                            <dd className="text-muted-foreground">
                                Solo para encontrar tus fotos en este evento.
                            </dd>
                        </div>
                        <div>
                            <dt className="font-medium">Dónde se procesa</dt>
                            <dd className="text-muted-foreground">
                                En Amazon Web Services, fuera de Colombia. Eso
                                implica una transferencia internacional de tus
                                datos.
                            </dd>
                        </div>
                        <div>
                            <dt className="font-medium">Por cuánto tiempo</dt>
                            <dd className="text-muted-foreground">
                                Tu selfie no se guarda: se procesa y se
                                descarta. Los datos faciales de las fotos del
                                evento se borran 90 días después del cierre de
                                ventas, y puedes pedir que los borremos antes.
                            </dd>
                        </div>
                    </dl>

                    <div className="flex items-start gap-3 rounded-md border border-border p-3">
                        <Checkbox
                            id="selfie-consent"
                            checked={accepted}
                            onCheckedChange={(value) =>
                                setAccepted(value === true)
                            }
                            className="mt-0.5"
                        />
                        <Label
                            htmlFor="selfie-consent"
                            className="leading-snug font-normal"
                        >
                            Autorizo el tratamiento de mi dato biométrico para
                            buscar mis fotos en este evento.
                        </Label>
                    </div>
                </div>

                <SheetFooter className="mx-auto w-full max-w-lg">
                    <Button size="lg" className="h-12 text-base" disabled>
                        <Camera />
                        Tomar mi selfie
                    </Button>
                    <p className="text-center text-xs text-muted-foreground">
                        {accepted
                            ? 'Demo: la búsqueda por selfie llega en la Fase 2.'
                            : 'Marca la autorización para continuar.'}
                    </p>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
