import { Lock } from 'lucide-react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { DocumentType, Identity } from '@/types';

export const documentTypes: { value: DocumentType; label: string }[] = [
    { value: 'cc', label: 'Cédula de ciudadanía (CC)' },
    { value: 'ce', label: 'Cédula de extranjería (CE)' },
    { value: 'ppt', label: 'Permiso por protección temporal (PPT)' },
    { value: 'passport', label: 'Pasaporte' },
];

const shortLabels: Record<DocumentType, string> = {
    cc: 'CC',
    ce: 'CE',
    ppt: 'PPT',
    passport: 'Pasaporte',
};

type IdentityFieldsProps = {
    identity: Identity;
    errors: Partial<
        Record<'phone' | 'document_type' | 'document_number', string>
    >;
};

/**
 * Celular y documento de identidad, dentro de un <Form> de Inertia. Una vez
 * verificado, el documento se muestra fijo y no se envía.
 */
export function IdentityFields({ identity, errors }: IdentityFieldsProps) {
    return (
        <fieldset className="grid gap-6">
            <legend className="mb-4 text-sm font-medium">
                Tus datos de contacto e identidad
            </legend>

            <div className="grid gap-2">
                <Label htmlFor="phone">Celular</Label>
                <Input
                    id="phone"
                    name="phone"
                    type="tel"
                    inputMode="tel"
                    autoComplete="tel-national"
                    defaultValue={identity.phone ?? ''}
                    placeholder="300 123 4567"
                    required
                    aria-invalid={errors.phone ? true : undefined}
                    className="h-11 sm:h-9"
                />
                <InputError message={errors.phone} />
            </div>

            {identity.locked ? (
                <div className="grid gap-2">
                    <p className="text-sm font-medium">Documento</p>
                    <p className="text-exif">
                        {identity.documentType &&
                            shortLabels[identity.documentType]}{' '}
                        {identity.documentNumber}
                    </p>
                    <p className="flex items-start gap-2 text-sm text-muted-foreground">
                        <Lock className="mt-0.5 size-4 shrink-0" />
                        Ya verificamos tu documento. Si necesitas cambiarlo,
                        escríbenos.
                    </p>
                </div>
            ) : (
                <div className="grid gap-6 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
                    <div className="grid gap-2">
                        <Label htmlFor="document_type">Tipo de documento</Label>
                        <Select
                            name="document_type"
                            defaultValue={identity.documentType ?? undefined}
                            required
                        >
                            <SelectTrigger
                                id="document_type"
                                className="h-11 w-full sm:h-9"
                                aria-invalid={
                                    errors.document_type ? true : undefined
                                }
                            >
                                <SelectValue placeholder="Elige uno" />
                            </SelectTrigger>
                            <SelectContent>
                                {documentTypes.map((type) => (
                                    <SelectItem
                                        key={type.value}
                                        value={type.value}
                                    >
                                        {type.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={errors.document_type} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="document_number">
                            Número de documento
                        </Label>
                        <Input
                            id="document_number"
                            name="document_number"
                            autoComplete="off"
                            defaultValue={identity.documentNumber ?? ''}
                            required
                            aria-invalid={
                                errors.document_number ? true : undefined
                            }
                            className="h-11 font-mono tabular-nums sm:h-9"
                        />
                        <InputError message={errors.document_number} />
                    </div>
                </div>
            )}
        </fieldset>
    );
}
