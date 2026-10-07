import { Form, Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import PayoutAccountController from '@/actions/App/Http/Controllers/Settings/PayoutAccountController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { PayoutAccountSummary } from '@/components/payout-account-summary';
import { PayoutMethodPicker } from '@/components/payout-method-picker';
import { StatusNotice } from '@/components/status-notice';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { edit } from '@/routes/payout-account';
import type { PayoutAccountSummary as Summary, PayoutMethod } from '@/types';

type PayoutAccountProps = {
    account: Summary | null;
    /** Titular de la cuenta: siempre el propio usuario. Null si falta el documento. */
    holder: { name: string; document: string } | null;
    identityUrl: string;
    banks: { value: string; label: string }[];
};

/**
 * Dónde cobra el fotógrafo o el organizador (PayoutAccountController). La
 * cuenta registrada llega enmascarada; para cambiarla se escribe de nuevo.
 */
export default function PayoutAccount({
    account,
    holder,
    identityUrl,
    banks,
}: PayoutAccountProps) {
    const [method, setMethod] = useState<PayoutMethod | null>(null);

    return (
        <>
            <Head title="Datos de pago" />

            <h1 className="sr-only">Datos de pago</h1>

            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Datos de pago"
                    description="La cuenta donde liquidamos tus ventas cada semana"
                />

                {holder === null ? (
                    <StatusNotice
                        tone="warning"
                        title="Primero agrega tu documento de identidad"
                    >
                        La cuenta tiene que estar a tu nombre, así que
                        necesitamos tu documento.{' '}
                        <Link
                            href={identityUrl}
                            className="text-foreground underline underline-offset-4"
                        >
                            Agrégalo en tu perfil
                        </Link>
                        .
                    </StatusNotice>
                ) : (
                    <>
                        {account && (
                            <div className="grid gap-2">
                                <p className="text-sm font-medium">
                                    Cuenta registrada
                                </p>
                                <PayoutAccountSummary account={account} />
                            </div>
                        )}

                        <Form
                            {...PayoutAccountController.update.form()}
                            options={{ preserveScroll: true }}
                            resetOnSuccess
                            onSuccess={() => setMethod(null)}
                            className="space-y-6"
                        >
                            {({ processing, errors }) => (
                                <>
                                    {account && (
                                        <p className="text-sm font-medium">
                                            Cambiar la cuenta
                                        </p>
                                    )}

                                    <PayoutMethodPicker
                                        value={method}
                                        onChange={setMethod}
                                        error={errors.method}
                                    />

                                    {method === 'bank_transfer' && (
                                        <BankFields
                                            banks={banks}
                                            errors={errors}
                                        />
                                    )}

                                    {method === 'nequi' && (
                                        <div className="grid gap-2">
                                            <Label htmlFor="nequi_phone">
                                                Celular de Nequi
                                            </Label>
                                            <Input
                                                id="nequi_phone"
                                                name="nequi_phone"
                                                type="tel"
                                                inputMode="tel"
                                                autoComplete="off"
                                                placeholder="300 123 4567"
                                                required
                                                aria-invalid={
                                                    errors.nequi_phone
                                                        ? true
                                                        : undefined
                                                }
                                                className="h-11 font-mono tabular-nums sm:h-9"
                                            />
                                            <InputError
                                                message={errors.nequi_phone}
                                            />
                                        </div>
                                    )}

                                    <p className="text-sm text-muted-foreground">
                                        La cuenta tiene que estar a nombre de{' '}
                                        <span className="text-foreground">
                                            {holder.name}
                                        </span>
                                        ,{' '}
                                        <span className="text-exif text-foreground">
                                            {holder.document}
                                        </span>
                                        . No liquidamos a cuentas de otras
                                        personas.
                                    </p>

                                    <Button
                                        disabled={processing || method === null}
                                        className="h-12 w-full sm:h-9 sm:w-auto"
                                    >
                                        Guardar cuenta
                                    </Button>
                                </>
                            )}
                        </Form>
                    </>
                )}
            </div>
        </>
    );
}

function BankFields({
    banks,
    errors,
}: {
    banks: PayoutAccountProps['banks'];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <>
            <div className="grid gap-6 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                <div className="grid gap-2">
                    <Label htmlFor="bank">Banco</Label>
                    <Select name="bank" required>
                        <SelectTrigger
                            id="bank"
                            className="h-11 w-full sm:h-9"
                            aria-invalid={errors.bank ? true : undefined}
                        >
                            <SelectValue placeholder="Elige tu banco" />
                        </SelectTrigger>
                        <SelectContent>
                            {banks.map((bank) => (
                                <SelectItem key={bank.value} value={bank.value}>
                                    {bank.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.bank} />
                </div>

                <div className="grid gap-2">
                    <Label htmlFor="bank_account_type">Tipo de cuenta</Label>
                    <Select name="bank_account_type" required>
                        <SelectTrigger
                            id="bank_account_type"
                            className="h-11 w-full sm:h-9"
                            aria-invalid={
                                errors.bank_account_type ? true : undefined
                            }
                        >
                            <SelectValue placeholder="Ahorros o corriente" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="savings">Ahorros</SelectItem>
                            <SelectItem value="checking">Corriente</SelectItem>
                        </SelectContent>
                    </Select>
                    <InputError message={errors.bank_account_type} />
                </div>
            </div>

            <div className="grid gap-2">
                <Label htmlFor="account_number">Número de cuenta</Label>
                <Input
                    id="account_number"
                    name="account_number"
                    inputMode="numeric"
                    autoComplete="off"
                    required
                    aria-invalid={errors.account_number ? true : undefined}
                    className="h-11 font-mono tabular-nums sm:h-9"
                />
                <InputError message={errors.account_number} />
            </div>
        </>
    );
}

PayoutAccount.layout = {
    breadcrumbs: [{ title: 'Datos de pago', href: edit() }],
};
