import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import PlatformSettingsController from '@/actions/App/Http/Controllers/Admin/PlatformSettingsController';
import { FeeSplit } from '@/components/fee-split';
import InputError from '@/components/input-error';
import { MoneyInput } from '@/components/money-input';
import { PercentInput } from '@/components/percent-input';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
        /** Costo de transferencia de cada liquidación, en puntos básicos (1.39). */
        transferFeeBps: number;
        /** Su tope, en pesos. */
        transferFeeCap: number;
    };
    /** Los paquetes del evento patrocinado (§3.6, 1.28b). */
    sponsored: SponsoredPricing;
};

type SponsoredPricing = {
    /** Precio base por foto, con la pasarela incluida. */
    photoPrice: number;
    /** Lo mínimo que se queda la plataforma por foto, después de descuento y pasarela. */
    minPhotoNet: number;
    /** El mínimo de fotos de «Arma tu cupo». */
    minPhotos: number;
    /** Los predefinidos, con lo que pagaría el organizador hoy. */
    tiers: {
        photos: number;
        discountBps: number;
        amount: number;
        /** El descuento se corta en el mínimo. */
        floored: boolean;
    }[];
    acceptsTransfers: boolean;
    transferInstructions: string | null;
};

const MAX_TIERS = 6;

const EXAMPLE_PRICE = 45000;

/**
 * Comisiones globales (PlatformSettingsController). Aplican a los
 * borradores y a los eventos nuevos; los publicados conservan las suyas.
 */
export default function Settings({ settings, sponsored }: SettingsProps) {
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
                                <div className="grid gap-6 sm:grid-cols-2">
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="transfer_fee_bps">
                                            Costo de transferencia
                                        </Label>
                                        <PercentInput
                                            id="transfer_fee_bps"
                                            name="transfer_fee_bps"
                                            defaultBps={settings.transferFeeBps}
                                            required
                                            aria-describedby="transfer_fee-hint"
                                            aria-invalid={
                                                errors.transfer_fee_bps
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                        <InputError
                                            message={errors.transfer_fee_bps}
                                        />
                                    </div>
                                    <div className="grid content-start gap-2">
                                        <Label htmlFor="transfer_fee_cap">
                                            Tope por liquidación
                                        </Label>
                                        <MoneyInput
                                            id="transfer_fee_cap"
                                            name="transfer_fee_cap"
                                            defaultValue={
                                                settings.transferFeeCap
                                            }
                                            required
                                            aria-describedby="transfer_fee-hint"
                                            aria-invalid={
                                                errors.transfer_fee_cap
                                                    ? true
                                                    : undefined
                                            }
                                            className="h-11 sm:h-9"
                                        />
                                        <InputError
                                            message={errors.transfer_fee_cap}
                                        />
                                    </div>
                                    <p
                                        id="transfer_fee-hint"
                                        className="text-sm text-muted-foreground sm:col-span-2"
                                    >
                                        Se descuenta de cada liquidación, hasta
                                        el tope, y queda para la plataforma:
                                        cubre la transferencia y a quien la
                                        hace. Al fotógrafo solo se le cuenta en
                                        el correo del pago. Aplica a las
                                        liquidaciones que se preparen desde
                                        ahora.
                                    </p>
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

                <SponsoredPricingForm pricing={sponsored} />
            </div>
        </>
    );
}

/**
 * Los precios de los paquetes que compra el organizador para su evento
 * patrocinado (1.28b). El precio por foto incluye la comisión de la
 * pasarela; el mínimo es lo que se queda la plataforma por foto al final,
 * y ningún descuento baja de ahí.
 */
function SponsoredPricingForm({ pricing }: { pricing: SponsoredPricing }) {
    const [tiers, setTiers] = useState(() =>
        pricing.tiers.map((tier, position) => ({
            key: position,
            photos: tier.photos,
            discountBps: tier.discountBps,
        })),
    );
    const [nextKey, setNextKey] = useState(pricing.tiers.length);
    const [acceptsTransfers, setAcceptsTransfers] = useState(
        pricing.acceptsTransfers,
    );

    return (
        <Form
            {...PlatformSettingsController.updateSponsored.form()}
            options={{ preserveScroll: true }}
            className="grid gap-6 border-t pt-8"
        >
            {({ processing, errors }) => (
                <>
                    <div className="grid gap-1.5">
                        <h2 className="font-display text-lg font-bold font-stretch-semi-expanded">
                            Paquetes del evento patrocinado
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Lo que paga el organizador por las fotos de su
                            evento patrocinado. El precio por foto ya incluye la
                            comisión de la pasarela. El mínimo es lo que se
                            queda la plataforma por foto después del descuento y
                            de la pasarela: si un descuento lo baja, el precio
                            se corta ahí.
                        </p>
                    </div>

                    <div className="grid gap-6 sm:grid-cols-3">
                        <div className="grid content-start gap-2">
                            <Label htmlFor="sponsored_photo_price">
                                Precio por foto
                            </Label>
                            <MoneyInput
                                id="sponsored_photo_price"
                                name="sponsored_photo_price"
                                defaultValue={pricing.photoPrice}
                                required
                                className="h-11 sm:h-9"
                            />
                            <InputError
                                message={errors.sponsored_photo_price}
                            />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="sponsored_min_photo_net">
                                Mínimo por foto
                            </Label>
                            <MoneyInput
                                id="sponsored_min_photo_net"
                                name="sponsored_min_photo_net"
                                defaultValue={pricing.minPhotoNet}
                                required
                                className="h-11 sm:h-9"
                            />
                            <InputError
                                message={errors.sponsored_min_photo_net}
                            />
                        </div>
                        <div className="grid content-start gap-2">
                            <Label htmlFor="sponsored_min_photos">
                                Mínimo de «Arma tu cupo»
                            </Label>
                            <Input
                                id="sponsored_min_photos"
                                name="sponsored_min_photos"
                                type="number"
                                inputMode="numeric"
                                min={1}
                                step={1}
                                defaultValue={pricing.minPhotos}
                                required
                                className="h-11 font-mono tabular-nums sm:h-9"
                            />
                            <InputError message={errors.sponsored_min_photos} />
                        </div>
                    </div>

                    <fieldset className="grid gap-3">
                        <legend className="mb-1 text-sm font-medium">
                            Paquetes predefinidos
                        </legend>
                        <ul className="grid gap-3">
                            {tiers.map((tier, position) => {
                                const saved = pricing.tiers.find(
                                    (item) =>
                                        item.photos === tier.photos &&
                                        item.discountBps === tier.discountBps,
                                );

                                return (
                                    <li
                                        key={tier.key}
                                        className="grid gap-3 rounded-md border p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end"
                                    >
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor={`tier-photos-${tier.key}`}
                                            >
                                                Fotos
                                            </Label>
                                            <Input
                                                id={`tier-photos-${tier.key}`}
                                                name={`sponsored_tiers[${position}][photos]`}
                                                type="number"
                                                inputMode="numeric"
                                                min={1}
                                                step={1}
                                                defaultValue={tier.photos}
                                                required
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label
                                                htmlFor={`tier-discount-${tier.key}`}
                                            >
                                                Descuento
                                            </Label>
                                            <PercentInput
                                                id={`tier-discount-${tier.key}`}
                                                name={`sponsored_tiers[${position}][discount_bps]`}
                                                defaultBps={tier.discountBps}
                                                required
                                                className="h-11 sm:h-9"
                                            />
                                        </div>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={tiers.length === 1}
                                            onClick={() =>
                                                setTiers((current) =>
                                                    current.filter(
                                                        (item) =>
                                                            item.key !==
                                                            tier.key,
                                                    ),
                                                )
                                            }
                                            className="h-11 sm:h-9"
                                        >
                                            Quitar
                                        </Button>
                                        {saved && (
                                            <p className="text-sm text-muted-foreground sm:col-span-3">
                                                Hoy cuesta{' '}
                                                <span className="text-figure">
                                                    {formatCop(saved.amount)}
                                                </span>
                                                {saved.floored &&
                                                    ', con el tope del mínimo'}
                                                .
                                            </p>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                        <InputError message={errors.sponsored_tiers} />
                        <Button
                            type="button"
                            variant="outline"
                            disabled={tiers.length >= MAX_TIERS}
                            onClick={() => {
                                setTiers((current) => [
                                    ...current,
                                    {
                                        key: nextKey,
                                        photos: 1000,
                                        discountBps: 0,
                                    },
                                ]);
                                setNextKey((current) => current + 1);
                            }}
                            className="h-11 justify-self-start sm:h-9"
                        >
                            Agregar paquete
                        </Button>
                    </fieldset>

                    <fieldset className="grid gap-3">
                        <legend className="mb-1 text-sm font-medium">
                            Transferencias
                        </legend>
                        <input
                            type="hidden"
                            name="sponsored_accepts_transfers"
                            value={acceptsTransfers ? '1' : '0'}
                        />
                        <div className="flex items-start gap-3">
                            <Checkbox
                                id="sponsored_accepts_transfers"
                                checked={acceptsTransfers}
                                onCheckedChange={(checked) =>
                                    setAcceptsTransfers(checked === true)
                                }
                                className="mt-0.5"
                            />
                            <Label
                                htmlFor="sponsored_accepts_transfers"
                                className="leading-snug font-normal"
                            >
                                Aceptar transferencias con comprobante. Apágalo
                                cuando la plataforma facture: desde ahí solo se
                                paga en línea.
                            </Label>
                        </div>
                        {acceptsTransfers && (
                            <div className="grid gap-2">
                                <Label htmlFor="sponsored_transfer_instructions">
                                    A dónde transfieren
                                </Label>
                                <Textarea
                                    id="sponsored_transfer_instructions"
                                    name="sponsored_transfer_instructions"
                                    defaultValue={
                                        pricing.transferInstructions ?? ''
                                    }
                                    maxLength={1000}
                                    rows={4}
                                    placeholder="Banco, tipo y número de cuenta, titular y NIT."
                                />
                                <InputError
                                    message={
                                        errors.sponsored_transfer_instructions
                                    }
                                />
                            </div>
                        )}
                    </fieldset>

                    <Button
                        disabled={processing}
                        className="h-12 w-full sm:h-9 sm:w-auto sm:justify-self-start"
                    >
                        Guardar precios de los paquetes
                    </Button>
                </>
            )}
        </Form>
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
