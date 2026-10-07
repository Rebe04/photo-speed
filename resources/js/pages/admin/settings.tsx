import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import PlatformSettingsController from '@/actions/App/Http/Controllers/Admin/PlatformSettingsController';
import { FeeSplit } from '@/components/fee-split';
import InputError from '@/components/input-error';
import { PercentInput } from '@/components/percent-input';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { edit } from '@/routes/admin/settings';

type SettingsProps = {
    settings: {
        platformFeeBps: number;
        maxOrganizerFeeBps: number;
    };
};

const EXAMPLE_PRICE = 45000;

/**
 * Comisiones globales (PlatformSettingsController). Aplican a los
 * borradores y a los eventos nuevos; los publicados conservan las suyas.
 */
export default function Settings({ settings }: SettingsProps) {
    const [platformFeeBps, setPlatformFeeBps] = useState<number | null>(
        settings.platformFeeBps,
    );
    const [maxOrganizerFeeBps, setMaxOrganizerFeeBps] = useState<number | null>(
        settings.maxOrganizerFeeBps,
    );
    const platform = Math.min(platformFeeBps ?? 0, 10000);
    const organizer = Math.min(maxOrganizerFeeBps ?? 0, 10000 - platform);

    return (
        <>
            <Head title="Comisiones" />

            <div className="flex w-full max-w-2xl flex-col gap-8 p-4 lg:p-6">
                <div className="grid gap-1.5">
                    <h1 className="font-display text-3xl font-bold font-stretch-semi-expanded">
                        Comisiones
                    </h1>
                    <p className="text-muted-foreground">
                        Se cobran sobre lo que queda de cada venta después de la
                        pasarela de pagos; el resto es para los fotógrafos. Un
                        cambio aplica a los borradores y a los eventos nuevos:
                        los publicados conservan la comisión que tenían.
                    </p>
                </div>

                <Form
                    {...PlatformSettingsController.update.form()}
                    options={{ preserveScroll: true }}
                    className="grid gap-8"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="grid gap-6 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="platform_fee_bps">
                                        Plataforma
                                    </Label>
                                    <PercentInput
                                        id="platform_fee_bps"
                                        name="platform_fee_bps"
                                        defaultBps={settings.platformFeeBps}
                                        onBpsChange={setPlatformFeeBps}
                                        required
                                        aria-describedby="platform_fee_bps-hint"
                                        aria-invalid={
                                            errors.platform_fee_bps
                                                ? true
                                                : undefined
                                        }
                                        className="h-11 sm:h-9"
                                    />
                                    <p
                                        id="platform_fee_bps-hint"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Queda fija en cada evento al publicarlo.
                                    </p>
                                    <InputError
                                        message={errors.platform_fee_bps}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="max_organizer_fee_bps">
                                        Tope del organizador
                                    </Label>
                                    <PercentInput
                                        id="max_organizer_fee_bps"
                                        name="max_organizer_fee_bps"
                                        defaultBps={settings.maxOrganizerFeeBps}
                                        onBpsChange={setMaxOrganizerFeeBps}
                                        required
                                        aria-describedby="max_organizer_fee_bps-hint"
                                        aria-invalid={
                                            errors.max_organizer_fee_bps
                                                ? true
                                                : undefined
                                        }
                                        className="h-11 sm:h-9"
                                    />
                                    <p
                                        id="max_organizer_fee_bps-hint"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Cada organizador fija la suya, entre 0%
                                        y este tope.
                                    </p>
                                    <InputError
                                        message={errors.max_organizer_fee_bps}
                                    />
                                </div>
                            </div>

                            <section className="grid gap-3 rounded-lg border bg-card p-4">
                                <h2 className="text-sm font-medium">
                                    El peor caso para el fotógrafo
                                </h2>
                                <p className="text-sm text-muted-foreground">
                                    Con el organizador cobrando el tope.
                                </p>
                                <FeeSplit
                                    price={EXAMPLE_PRICE}
                                    platformFeeBps={platform}
                                    organizerFeeBps={organizer}
                                />
                            </section>

                            <Button
                                disabled={processing}
                                className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                            >
                                Guardar comisiones
                            </Button>
                        </>
                    )}
                </Form>
            </div>
        </>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'Comisiones', href: edit() }],
};
