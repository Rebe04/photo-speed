<?php

namespace App\Http\Requests\Organizer;

use App\Enums\EnrollmentMode;
use App\Enums\SalesOpening;
use App\Models\Coupon;
use App\Models\Event;
use App\Models\EventRule;
use App\Support\BibNumber;
use App\Support\Deadline;
use App\Support\Money;
use App\Support\Percent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Reglas del evento (docs/ESPECIFICACION.md §3.1). La comisión de la
 * plataforma no se recibe: la pone UpdateEventRules.
 */
class EventRulesRequest extends FormRequest
{
    public const int MAX_PRICE = 5_000_000;

    public const int MAX_GUIDELINES = 5000;

    /** Formato de un campo `datetime-local` de HTML, en hora de Colombia. */
    public const string DATETIME_LOCAL = 'Y-m-d\TH:i';

    /** Un dorsal del rango: hasta 6 cifras, con ceros a la izquierda si se quiere (1.34). */
    private const string BIB_PATTERN = '/^[0-9]{1,6}$/';

    private ?int $approvedPhotographers = null;

    private ?bool $salesOpeningLocked = null;

    /** @var array{photo: int, package: int}|null */
    private ?array $minimumPrices = null;

    public function authorize(): bool
    {
        return $this->user()->can('update', $this->event());
    }

    protected function prepareForValidation(): void
    {
        $guidelines = str_replace("\r\n", "\n", trim((string) $this->input('guidelines')));
        $watermark = trim((string) $this->input('watermark_text'));

        // Abrir las ventas no se deshace (1.33): ya abiertas, se conserva
        // cómo y cuándo abrieron. Sin el campo, también lo guardado (o la
        // apertura inmediata, la de siempre).
        if ($this->salesOpeningLocked() || ! $this->has('sales_opening')) {
            $rules = $this->event()->rules;
            $this->merge([
                'sales_opening' => $rules?->sales_opening->value ?? SalesOpening::Immediate->value,
                'sales_start_at' => $rules?->sales_start_at?->format(self::DATETIME_LOCAL),
            ]);
        }

        $opening = $this->input('sales_opening');

        $this->merge([
            'watermark_text' => $watermark === '' ? null : $watermark,
            'guidelines' => $guidelines === '' ? null : $guidelines,
            // Sin precio de preventa no hay preventa que cerrar. Con apertura
            // programada o manual, la preventa termina al abrir (1.33).
            'presale_ends_at' => $this->filled('presale_package_price') && $opening === SalesOpening::Immediate->value
                ? $this->input('presale_ends_at')
                : null,
            // Solo la apertura programada lleva hora; la manual la pone el botón.
            'sales_start_at' => $opening === SalesOpening::Scheduled->value || $this->salesOpeningLocked()
                ? $this->input('sales_start_at')
                : null,
        ]);

        // Sin dorsales (1.23) el formulario no muestra su rango: se conserva
        // el guardado, por si el evento los vuelve a usar.
        if (! $this->event()->uses_bibs) {
            $rules = $this->event()->rules;
            $this->merge([
                // Con sus ceros, para conservar también sus cifras (1.34).
                'bib_min' => $rules?->bib_min !== null ? BibNumber::pad($rules->bib_min, $rules->bib_digits) : null,
                'bib_max' => $rules?->bib_max,
            ]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = fn (string $field): array => ['integer', 'min:'.$this->minimumPrice($field), 'max:'.self::MAX_PRICE];
        $eventDate = $this->event()->event_date->toDateString();
        // Sin hora de inicio, desde el comienzo del día del evento.
        $presaleFrom = ($this->event()->startsAt() ?? $this->event()->event_date->startOfDay())->format(self::DATETIME_LOCAL);
        $uploadClosesAt = $this->uploadClosesAt();

        return [
            'photo_price' => ['required', ...$price('photo_price')],
            'package_price' => ['required', ...$price('package_price'), Rule::when(
                is_numeric($this->input('photo_price')),
                'gt:photo_price',
            )],
            // Preventa del paquete, opcional: más barata que el paquete, pero
            // no menos que una foto suelta. Abre con la primera foto (1.15c).
            'presale_package_price' => ['nullable', ...$price('presale_package_price'), Rule::when(
                is_numeric($this->input('package_price')),
                'lt:package_price',
            ), Rule::when(
                is_numeric($this->input('photo_price')),
                'gte:photo_price',
            )],
            // Cierre de la preventa, opcional (1.21): cualquier momento entre
            // el inicio del evento y el cierre de la subida, en hora de
            // Colombia. Vacío: cierra con la subida.
            'presale_ends_at' => ['nullable', 'bail', 'date_format:'.self::DATETIME_LOCAL, 'after_or_equal:'.$presaleFrom, Rule::when(
                $uploadClosesAt !== null,
                fn (): string => 'before_or_equal:'.$uploadClosesAt?->format(self::DATETIME_LOCAL),
            )],
            'organizer_fee_bps' => ['required', 'integer', 'min:0', 'max:'.$this->event()->organizerFeeCapBps()],
            // El compartido del evento máximo (§3.5, 1.27b): nunca toca la
            // parte de la plataforma, así que no pasa de lo que queda sin ella.
            'max_shared_discount_bps' => ['nullable', 'integer', 'min:1', 'max:'.$this->maxSharedDiscountBps()],
            'enrollment_mode' => ['required', Rule::enum(EnrollmentMode::class)],
            // El cupo no baja de los fotógrafos ya aprobados.
            'max_photographers' => ['nullable', 'integer', 'min:'.max(1, $this->approvedPhotographers()), 'max:1000'],
            'max_photos_per_photographer' => ['nullable', 'integer', 'min:1', 'max:100000'],
            // Fotos desde las que se vende el paquete (1.40). Vacío: 4.
            'package_min_photos' => ['nullable', 'integer', 'min:1', 'max:'.EventRule::MAX_PACKAGE_MIN_PHOTOS],
            // Vacía: el día antes del evento (Event::enrollmentClosesAt()).
            'enrollment_deadline' => ['nullable', 'date_format:Y-m-d', 'before:'.$eventDate],
            // Se sube después de la carrera; la fecha del evento cuenta. La
            // hora es opcional (1.32): sin ella, el día entero. Que no cierre
            // antes de la hora de inicio lo revisa after().
            'upload_deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$eventDate],
            'upload_deadline_time' => ['nullable', 'date_format:H:i'],
            'sales_end_at' => ['nullable', 'required_with:sales_end_time', 'date_format:Y-m-d', Rule::when(
                $this->filled('upload_deadline'),
                'after_or_equal:upload_deadline',
            )],
            'sales_end_time' => ['nullable', 'date_format:H:i'],
            // Apertura de ventas (1.33). La programada, en el futuro y desde
            // el inicio del evento; que no pase del fin de ventas lo revisa
            // after(). Ya abiertas, lo guardado no se valida otra vez.
            'sales_opening' => ['required', Rule::enum(SalesOpening::class)],
            'sales_start_at' => $this->salesOpeningLocked()
                ? ['nullable']
                : ['nullable', 'required_if:sales_opening,'.SalesOpening::Scheduled->value, 'bail', 'date_format:'.self::DATETIME_LOCAL, 'after:now', 'after_or_equal:'.$presaleFrom],
            // Como texto, para no perder sus ceros: «0001» dice que los
            // dorsales tienen 4 cifras (1.34). Vacío con el último lleno, el
            // primero es 0. Que el último no sea menor ni pase de esas cifras
            // lo revisa after(), comparando números y no textos.
            'bib_min' => ['nullable', 'regex:'.self::BIB_PATTERN],
            'bib_max' => ['nullable', 'required_with:bib_min', 'regex:'.self::BIB_PATTERN],
            'watermark_text' => ['nullable', 'string', 'max:40'],
            'guidelines' => ['nullable', 'string', 'max:'.self::MAX_GUIDELINES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'photo_price.min' => __('A single photo must cost at least :price.', ['price' => Money::format($this->minimumPrice('photo_price'))]),
            'package_price.min' => __('The package must cost at least :price.', ['price' => Money::format($this->minimumPrice('package_price'))]),
            'presale_package_price.min' => __('The presale price must be at least :price.', ['price' => Money::format($this->minimumPrice('presale_package_price'))]),
            'package_price.gt' => __('The package must cost more than a single photo.'),
            'presale_package_price.lt' => __('The presale price must be lower than the package price.'),
            'presale_package_price.gte' => __('The presale price cannot be lower than a single photo.'),
            'presale_ends_at.after_or_equal' => __('The presale cannot close before the event starts.'),
            'presale_ends_at.before_or_equal' => __('The presale cannot close after the upload deadline.'),
            'max_photographers.min' => $this->approvedPhotographers() > 1
                ? __(':count photographers are already approved. The limit cannot be lower.', ['count' => $this->approvedPhotographers()])
                : __('The limit must be at least :min.', ['min' => max(1, $this->approvedPhotographers())]),
            'enrollment_deadline.before' => __('Enrollment must close before the day of the event.'),
            'organizer_fee_bps.max' => __('Your fee can be up to :cap.', ['cap' => Percent::format($this->event()->organizerFeeCapBps())]),
            'max_shared_discount_bps.max' => __('The shared discount can be up to :cap.', ['cap' => Percent::format($this->maxSharedDiscountBps())]),
            'upload_deadline.after_or_equal' => __('The upload deadline cannot be before the event.'),
            'sales_end_at.after_or_equal' => __('Sales cannot end before the upload deadline.'),
            'sales_end_at.required_with' => __('Choose the day sales end.'),
            'sales_start_at.required_if' => __('Choose when sales open.'),
            'sales_start_at.after' => __('The scheduled opening must be in the future.'),
            'sales_start_at.after_or_equal' => __('Sales cannot open before the event starts.'),
            'bib_min.regex' => __('Write only the digits of the bib, up to 6.'),
            'bib_max.regex' => __('Write only the digits of the bib, up to 6.'),
            'bib_max.required_with' => __('Write the last bib number too.'),
        ];
    }

    /**
     * Las reglas que comparan día y hora juntos (1.32). Solo corren si los
     * campos de cada una ya pasaron sus propias reglas.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $errors = $validator->errors();
                $uploadClosesAt = $this->uploadClosesAt();

                if ($uploadClosesAt === null || $errors->hasAny(['upload_deadline', 'upload_deadline_time'])) {
                    return;
                }

                // La subida abre a la hora de inicio (§4.2): cerrar antes,
                // o a esa misma hora, la dejaría sin ventana.
                $startsAt = $this->event()->startsAt() ?? $this->event()->event_date->startOfDay();

                if ($uploadClosesAt->lessThanOrEqualTo($startsAt)) {
                    $errors->add('upload_deadline_time', __('The upload cannot close before the event starts.'));
                }

                $salesEndAt = $this->salesEndAt();

                if ($salesEndAt !== null && ! $errors->hasAny(['sales_end_at', 'sales_end_time'])
                    && $salesEndAt->lessThan($uploadClosesAt)) {
                    $errors->add('sales_end_time', __('Sales cannot end before the upload deadline.'));
                }
            },
            function (Validator $validator): void {
                $errors = $validator->errors();
                $opensAt = $this->salesStartAt();
                $salesEndAt = $this->salesEndAt();

                if ($opensAt !== null && $salesEndAt !== null && ! $this->salesOpeningLocked()
                    && ! $errors->hasAny(['sales_start_at', 'sales_end_at', 'sales_end_time'])
                    && $opensAt->greaterThanOrEqualTo($salesEndAt)) {
                    $errors->add('sales_start_at', __('Sales must open before they end.'));
                }
            },
            function (Validator $validator): void {
                $errors = $validator->errors();

                if (! $this->filled('bib_max') || $errors->hasAny(['bib_min', 'bib_max'])) {
                    return;
                }

                $min = $this->bibMin();
                $max = $this->integer('bib_max');
                $digits = $this->bibDigits();

                if ($max < $min) {
                    $errors->add('bib_max', __('The last bib number cannot be lower than the first one.'));
                } elseif ($digits !== null && strlen((string) $max) > $digits) {
                    $errors->add('bib_max', __('With :min as the first bib, the bibs have :digits digits: the last one can be up to :max.', [
                        'min' => BibNumber::pad($min, $digits),
                        'digits' => $digits,
                        'max' => str_repeat('9', $digits),
                    ]));
                }
            },
        ];
    }

    /**
     * Las fechas límite cubren el día entero, en hora de Colombia, salvo que
     * la subida o el fin de ventas traigan hora (1.32). El cierre de la
     * preventa llega con fecha y hora de Colombia, al minuto.
     *
     * @return array{photo_price: int, package_price: int, presale_package_price: int|null, presale_ends_at: CarbonImmutable|null, package_min_photos: int, organizer_fee_bps: int, max_shared_discount_bps: int|null, enrollment_mode: EnrollmentMode, enrollment_deadline: CarbonImmutable|null, max_photographers: int|null, max_photos_per_photographer: int|null, upload_deadline: CarbonImmutable, sales_opening: SalesOpening, sales_start_at: CarbonImmutable|null, sales_end_at: CarbonImmutable|null, bib_min: int|null, bib_max: int|null, bib_digits: int|null, watermark_text: string|null, guidelines: string|null}
     */
    public function rulesData(): array
    {
        return [
            'photo_price' => $this->integer('photo_price'),
            'package_price' => $this->integer('package_price'),
            'presale_package_price' => $this->filled('presale_package_price') ? $this->integer('presale_package_price') : null,
            'presale_ends_at' => $this->filled('presale_ends_at')
                ? CarbonImmutable::createFromFormat('!'.self::DATETIME_LOCAL, $this->string('presale_ends_at')->toString(), config('app.timezone'))
                : null,
            'package_min_photos' => $this->filled('package_min_photos')
                ? $this->integer('package_min_photos')
                : EventRule::DEFAULT_PACKAGE_MIN_PHOTOS,
            'organizer_fee_bps' => $this->integer('organizer_fee_bps'),
            'max_shared_discount_bps' => $this->filled('max_shared_discount_bps') ? $this->integer('max_shared_discount_bps') : null,
            'enrollment_mode' => $this->enum('enrollment_mode', EnrollmentMode::class) ?? EnrollmentMode::Open,
            'enrollment_deadline' => $this->endOfDay('enrollment_deadline'),
            'max_photographers' => $this->filled('max_photographers') ? $this->integer('max_photographers') : null,
            'max_photos_per_photographer' => $this->filled('max_photos_per_photographer') ? $this->integer('max_photos_per_photographer') : null,
            'upload_deadline' => $this->uploadClosesAt() ?? CarbonImmutable::now()->endOfDay(),
            'sales_opening' => $this->enum('sales_opening', SalesOpening::class) ?? SalesOpening::Immediate,
            'sales_start_at' => $this->salesStartAt(),
            'sales_end_at' => $this->salesEndAt(),
            // Solo hay rango con el último dorsal; sin el primero, empieza en 0.
            'bib_min' => $this->filled('bib_max') ? $this->bibMin() : null,
            'bib_max' => $this->filled('bib_max') ? $this->integer('bib_max') : null,
            'bib_digits' => $this->filled('bib_max') ? $this->bibDigits() : null,
            'watermark_text' => $this->filled('watermark_text') ? $this->string('watermark_text')->toString() : null,
            'guidelines' => $this->filled('guidelines') ? $this->string('guidelines')->toString() : null,
        ];
    }

    /**
     * El primer dorsal recibido; vacío es 0 (1.34).
     */
    private function bibMin(): int
    {
        return $this->filled('bib_min') ? $this->integer('bib_min') : 0;
    }

    /**
     * Las cifras de los dorsales, según cómo se escribió el primero: «0001»
     * son 4 (1.34). Null sin ceros a la izquierda o sin primer dorsal. Los
     * ceros del último no cuentan.
     */
    private function bibDigits(): ?int
    {
        return $this->filled('bib_min') ? BibNumber::widthOf((string) $this->input('bib_min')) : null;
    }

    /**
     * El cierre de la subida recibido: el día y la hora, o el día entero sin
     * hora. Null si alguno no es válido; su propia regla ya da el error.
     */
    private function uploadClosesAt(): ?CarbonImmutable
    {
        return Deadline::at($this->input('upload_deadline'), $this->input('upload_deadline_time'));
    }

    /**
     * La apertura programada recibida, en hora de Colombia, o la guardada
     * si las ventas ya abrieron. Null en la inmediata, en la manual sin
     * abrir o si no es válida.
     */
    private function salesStartAt(): ?CarbonImmutable
    {
        $value = $this->input('sales_start_at');

        if (! is_string($value) || $value === '') {
            return null;
        }

        $opensAt = CarbonImmutable::createFromFormat('!'.self::DATETIME_LOCAL, $value, config('app.timezone'));

        return $opensAt instanceof CarbonImmutable && $opensAt->format(self::DATETIME_LOCAL) === $value ? $opensAt : null;
    }

    /**
     * Si ya no se puede cambiar cómo abren las ventas: abrieron (1.33).
     */
    private function salesOpeningLocked(): bool
    {
        return $this->salesOpeningLocked ??= $this->event()->salesOpeningLocked();
    }

    /**
     * El fin de ventas recibido, igual que el cierre de la subida. Null si
     * está vacío o no es válido.
     */
    private function salesEndAt(): ?CarbonImmutable
    {
        return $this->filled('sales_end_at')
            ? Deadline::at($this->input('sales_end_at'), $this->input('sales_end_time'))
            : null;
    }

    private function endOfDay(string $key): ?CarbonImmutable
    {
        return $this->filled($key)
            ? CarbonImmutable::createFromFormat('Y-m-d', $this->string($key)->toString(), config('app.timezone'))?->endOfDay()
            : null;
    }

    /**
     * El precio mínimo del evento (§3.1). Un evento publicado conserva el
     * precio que tenía aunque el admin suba el mínimo, pero no lo baja más.
     *
     * @param  string  $field  photo_price, package_price o presale_package_price
     */
    private function minimumPrice(string $field): int
    {
        $this->minimumPrices ??= $this->event()->minimumPrices();
        $minimum = $field === 'photo_price' ? $this->minimumPrices['photo'] : $this->minimumPrices['package'];
        $current = $this->event()->isDraft() ? null : $this->event()->rules?->{$field};

        return is_int($current) ? min($minimum, $current) : $minimum;
    }

    /**
     * Hasta cuánto puede llegar el compartido del evento: el 99 %, sin pasar
     * de lo que queda después de la comisión de la plataforma.
     */
    public function maxSharedDiscountBps(): int
    {
        return min(Coupon::MAX_SHARED_BPS, 10_000 - $this->event()->platformFeeBps());
    }

    private function approvedPhotographers(): int
    {
        return $this->approvedPhotographers ??= $this->event()->approvedPhotographersCount();
    }

    private function event(): Event
    {
        $event = $this->route('event');

        abort_unless($event instanceof Event, 404);

        return $event;
    }
}
