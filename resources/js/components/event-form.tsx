import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import InputError from '@/components/input-error';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { EditableEvent, SportOption } from '@/types/events';

const bogotaToday = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'America/Bogota',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
});

/**
 * Hoy en Colombia más `days` días, como AAAA-MM-DD (el formato de
 * <input type="date">).
 */
function dayInBogota(days: number): string {
    const today = new Date(`${bogotaToday.format(new Date())}T00:00:00Z`);
    today.setUTCDate(today.getUTCDate() + days);

    return today.toISOString().slice(0, 10);
}

type EventFormProps = {
    sports: SportOption[];
    errors: Partial<Record<string, string>>;
    event?: EditableEvent;
    /** Subidor de la portada; con él aparece también el campo del crédito. */
    cover?: ReactNode;
};

/**
 * Campos del evento, para crear y editar (EventRequest). Va dentro del
 * <Form> de la página. La fecha es de mañana en adelante: las inscripciones
 * de fotógrafos cierran a más tardar el día antes. Un evento que ya pasó
 * conserva su fecha. El superadmin también crea eventos de hoy, a los que
 * invita a los fotógrafos.
 */
export function EventForm({ sports, errors, event, cover }: EventFormProps) {
    const { isSuperAdmin } = usePage().props.auth;
    const firstDay = dayInBogota(isSuperAdmin ? 0 : 1);
    const minDate = event && event.eventDate < firstDay ? undefined : firstDay;

    return (
        <div className="grid gap-6">
            <div className="grid content-start gap-2">
                <Label htmlFor="name">Nombre del evento</Label>
                <Input
                    id="name"
                    name="name"
                    defaultValue={event?.name}
                    required
                    maxLength={120}
                    autoComplete="off"
                    placeholder="Media Maratón del Meta"
                    aria-invalid={errors.name ? true : undefined}
                    className="h-11 sm:h-9"
                />
                <InputError message={errors.name} />
            </div>

            <div className="grid gap-6 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="sport_id">Deporte</Label>
                    <Select
                        name="sport_id"
                        defaultValue={event ? String(event.sportId) : undefined}
                        required
                    >
                        <SelectTrigger
                            id="sport_id"
                            className="h-11 w-full sm:h-9"
                            aria-invalid={errors.sport_id ? true : undefined}
                        >
                            <SelectValue placeholder="Elige uno" />
                        </SelectTrigger>
                        <SelectContent>
                            {sports.map((sport) => (
                                <SelectItem
                                    key={sport.id}
                                    value={String(sport.id)}
                                >
                                    {sport.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors.sport_id} />
                </div>

                <div className="grid grid-cols-[3fr_2fr] gap-4">
                    <div className="grid content-start gap-2">
                        <Label htmlFor="event_date">Fecha</Label>
                        <Input
                            id="event_date"
                            name="event_date"
                            type="date"
                            defaultValue={event?.eventDate}
                            min={minDate}
                            required
                            aria-invalid={errors.event_date ? true : undefined}
                            className="h-11 font-mono tabular-nums sm:h-9"
                        />
                    </div>
                    <div className="grid content-start gap-2">
                        <Label htmlFor="start_time">Hora de inicio</Label>
                        <Input
                            id="start_time"
                            name="start_time"
                            type="time"
                            defaultValue={event?.startTime ?? undefined}
                            required
                            aria-invalid={errors.start_time ? true : undefined}
                            className="h-11 font-mono tabular-nums sm:h-9"
                        />
                    </div>
                    <InputError
                        message={errors.event_date}
                        className="col-span-2"
                    />
                    <InputError
                        message={errors.start_time}
                        className="col-span-2"
                    />
                </div>
            </div>

            <div className="grid gap-6 sm:grid-cols-2">
                <div className="grid content-start gap-2">
                    <Label htmlFor="city">Ciudad</Label>
                    <Input
                        id="city"
                        name="city"
                        defaultValue={event?.city}
                        required
                        maxLength={80}
                        autoComplete="address-level2"
                        placeholder="Villavicencio, Meta"
                        aria-invalid={errors.city ? true : undefined}
                        className="h-11 sm:h-9"
                    />
                    <InputError message={errors.city} />
                </div>

                <div className="grid content-start gap-2">
                    <Label htmlFor="venue">Lugar</Label>
                    <Input
                        id="venue"
                        name="venue"
                        defaultValue={event?.venue}
                        required
                        maxLength={120}
                        autoComplete="off"
                        placeholder="Parque Los Fundadores"
                        aria-invalid={errors.venue ? true : undefined}
                        className="h-11 sm:h-9"
                    />
                    <InputError message={errors.venue} />
                </div>
            </div>

            <div className="flex items-start gap-3">
                <Checkbox
                    id="uses_bibs"
                    name="uses_bibs"
                    // Un evento nuevo usa dorsales; se puede cambiar cuando sea (1.23).
                    defaultChecked={event?.usesBibs ?? true}
                    aria-describedby="uses_bibs-hint"
                    className="mt-0.5"
                />
                <div className="grid gap-1">
                    <Label htmlFor="uses_bibs">Este evento usa dorsales</Label>
                    <p
                        id="uses_bibs-hint"
                        className="text-sm text-muted-foreground"
                    >
                        Si no hay dorsales, los competidores encuentran sus
                        fotos con un selfie.
                    </p>
                </div>
            </div>

            <div className="flex items-start gap-3">
                <Checkbox
                    id="has_minors"
                    name="has_minors"
                    defaultChecked={event?.hasMinors}
                    aria-describedby="has_minors-hint"
                    className="mt-0.5"
                />
                <div className="grid gap-1">
                    <Label htmlFor="has_minors">
                        Participan menores de edad
                    </Label>
                    <p
                        id="has_minors-hint"
                        className="text-sm text-muted-foreground"
                    >
                        La búsqueda por selfie sigue activa. Como organizador,
                        te encargas de que la inscripción de cada menor lleve la
                        autorización de sus padres o acudientes.
                    </p>
                </div>
            </div>

            {cover && (
                <fieldset className="grid gap-4">
                    <legend className="mb-2 text-sm font-medium">
                        Portada
                    </legend>
                    {cover}
                    <div className="grid content-start gap-2">
                        <Label htmlFor="cover_credit">
                            ¿Quién tomó la foto?
                        </Label>
                        <Input
                            id="cover_credit"
                            name="cover_credit"
                            defaultValue={event?.coverCredit ?? ''}
                            maxLength={80}
                            autoComplete="off"
                            placeholder="Nombre del fotógrafo"
                            aria-describedby="cover_credit-hint"
                            aria-invalid={
                                errors.cover_credit ? true : undefined
                            }
                            className="h-11 sm:h-9"
                        />
                        <p
                            id="cover_credit-hint"
                            className="text-sm text-muted-foreground"
                        >
                            Se muestra junto a la portada como «Foto: Nombre».
                        </p>
                        <InputError message={errors.cover_credit} />
                    </div>
                </fieldset>
            )}
        </div>
    );
}
