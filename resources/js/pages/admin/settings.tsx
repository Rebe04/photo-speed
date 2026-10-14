import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import PlatformSettingsController from '@/actions/App/Http/Controllers/Admin/PlatformSettingsController';
import { FeeSplit } from '@/components/fee-split';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { PercentInput } from '@/components/percent-input';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCop } from '@/lib/format';
import { minimumPrice } from '@/lib/pricing';
import { edit } from '@/routes/admin/settings';

type SettingsProps = {
    settings: {
        platformFeeBps: number;
        maxOrganizerFeeBps: number;
        minPhotoFee: number;
        minPackageFee: number;
        /** Días antes de que la parte de una venta se pueda liquidar (§3.4). */
        balanceHoldDays: number;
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
    const [minPhotoFee, setMinPhotoFee] = useState<number | null>(
        settings.minPhotoFee,
    );
    const [minPackageFee, setMinPackageFee] = useState<number | null>(
        settings.minPackageFee,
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

                            <fieldset className="grid gap-4">
                                <legend className="mb-1 font-display text-lg font-bold font-stretch-semi-expanded">
                                    Comisión mínima
                                </legend>
                                <p className="text-sm text-muted-foreground">
                                    Lo mínimo que deja a la plataforma cada
                                    venta, en pesos. De ella sale el precio
                                    mínimo de cada evento, con su comisión de la
                                    plataforma.
                                </p>
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <MinimumFeeField
                                        name="min_photo_fee"
                                        label="Por foto"
                                        defaultValue={settings.minPhotoFee}
                                        onValueChange={setMinPhotoFee}
                                        minimum={minimumPrice(
                                            minPhotoFee ?? 0,
                                            platform,
                                        )}
                                        what="la foto"
                                        error={errors.min_photo_fee}
                                    />
                                    <MinimumFeeField
                                        name="min_package_fee"
                                        label="Por paquete"
                                        defaultValue={settings.minPackageFee}
                                        onValueChange={setMinPackageFee}
                                        minimum={minimumPrice(
                                            minPackageFee ?? 0,
                                            platform,
                                        )}
                                        what="el paquete, también en preventa,"
                                        error={errors.min_package_fee}
                                    />
                                </div>
                            </fieldset>

                            <fieldset className="grid gap-4">
                                <legend className="mb-1 font-display text-lg font-bold font-stretch-semi-expanded">
                                    Liquidaciones
                                </legend>
                                <div className="grid gap-2 sm:max-w-xs">
                                    <Label htmlFor="balance_hold_days">
                                        Días de retención
                                    </Label>
                                    <Input
                                        id="balance_hold_days"
                                        name="balance_hold_days"
                                        type="number"
                                        inputMode="numeric"
                                        min={0}
                                        max={120}
                                        step={1}
                                        defaultValue={settings.balanceHoldDays}
                                        required
                                        aria-describedby="balance_hold_days-hint"
                                        aria-invalid={
                                            errors.balance_hold_days
                                                ? true
                                                : undefined
                                        }
                                        className="h-11 sm:h-9"
                                    />
                                    <p
                                        id="balance_hold_days-hint"
                                        className="text-sm text-muted-foreground"
                                    >
                                        Lo que gana un fotógrafo u organizador
                                        se puede liquidar estos días después del
                                        pago, por si hay una devolución o un
                                        contracargo, y nunca antes de que venza
                                        el retracto (5 días hábiles). Aplica a
                                        las ventas nuevas.
                                    </p>
                                    <InputError
                                        message={errors.balance_hold_days}
                                    />
                                </div>
                            </fieldset>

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

function MinimumFeeField({
    name,
    label,
    defaultValue,
    onValueChange,
    minimum,
    what,
    error,
}: {
    name: string;
    label: string;
    defaultValue: number;
    onValueChange: (value: number | null) => void;
    /** Precio mínimo que resulta con la comisión de la plataforma. */
    minimum: number;
    what: string;
    error?: string;
}) {
    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={name}>{label}</Label>
            <MoneyInput
                id={name}
                name={name}
                defaultValue={defaultValue}
                onValueChange={onValueChange}
                required
                aria-describedby={`${name}-hint`}
                aria-invalid={error ? true : undefined}
                className="h-11 sm:h-9"
            />
            <p id={`${name}-hint`} className="text-sm text-muted-foreground">
                En un evento nuevo, {what} cuesta al menos{' '}
                <span className="text-figure">{formatCop(minimum)}</span>.
            </p>
            <InputError message={error} />
        </div>
    );
}

Settings.layout = {
    breadcrumbs: [{ title: 'Comisiones', href: edit() }],
};
