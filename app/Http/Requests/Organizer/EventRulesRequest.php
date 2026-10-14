<?php

namespace App\Http\Requests\Organizer;

use App\Enums\EnrollmentMode;
use App\Models\Event;
use App\Support\Money;
use App\Support\Percent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Reglas del evento (docs/ESPECIFICACION.md §3.1). La comisión de la
 * plataforma no se recibe: la pone UpdateEventRules.
 */
class EventRulesRequest extends FormRequest
{
    public const int MAX_PRICE = 5_000_000;

    public const int MAX_GUIDELINES = 5000;

    private ?int $approvedPhotographers = null;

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

        $this->merge([
            'watermark_text' => $watermark === '' ? null : $watermark,
            'guidelines' => $guidelines === '' ? null : $guidelines,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = fn (string $field): array => ['integer', 'min:'.$this->minimumPrice($field), 'max:'.self::MAX_PRICE];
        $eventDate = $this->event()->event_date->toDateString();

        return [
            'photo_price' => ['required', ...$price('photo_price')],
            'package_price' => ['required', ...$price('package_price'), Rule::when(
                is_numeric($this->input('photo_price')),
                'gt:photo_price',
            )],
            // Preventa del paquete, opcional: más barata que el paquete, pero
            // no menos que una foto suelta. Abre con la primera foto y cierra
            // con la subida (1.15c): no tiene fechas.
            'presale_package_price' => ['nullable', ...$price('presale_package_price'), Rule::when(
                is_numeric($this->input('package_price')),
                'lt:package_price',
            ), Rule::when(
                is_numeric($this->input('photo_price')),
                'gte:photo_price',
            )],
            'organizer_fee_bps' => ['required', 'integer', 'min:0', 'max:'.$this->event()->organizerFeeCapBps()],
            'enrollment_mode' => ['required', Rule::enum(EnrollmentMode::class)],
            // El cupo no baja de los fotógrafos ya aprobados.
            'max_photographers' => ['nullable', 'integer', 'min:'.max(1, $this->approvedPhotographers()), 'max:1000'],
            'max_photos_per_photographer' => ['nullable', 'integer', 'min:1', 'max:100000'],
            // Vacía: el día antes del evento (Event::enrollmentClosesAt()).
            'enrollment_deadline' => ['nullable', 'date_format:Y-m-d', 'before:'.$eventDate],
            // Se sube después de la carrera; la fecha del evento cuenta.
            'upload_deadline' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$eventDate],
            'sales_end_at' => ['nullable', 'date_format:Y-m-d', Rule::when(
                $this->filled('upload_deadline'),
                'after_or_equal:upload_deadline',
            )],
            'bib_min' => ['nullable', 'required_with:bib_max', 'integer', 'min:0', 'max:999999'],
            'bib_max' => ['nullable', 'required_with:bib_min', 'integer', 'min:0', 'max:999999', Rule::when(
                is_numeric($this->input('bib_min')),
                'gte:bib_min',
            )],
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
            'max_photographers.min' => $this->approvedPhotographers() > 1
                ? __(':count photographers are already approved. The limit cannot be lower.', ['count' => $this->approvedPhotographers()])
                : __('The limit must be at least :min.', ['min' => max(1, $this->approvedPhotographers())]),
            'enrollment_deadline.before' => __('Enrollment must close before the day of the event.'),
            'organizer_fee_bps.max' => __('Your fee can be up to :cap.', ['cap' => Percent::format($this->event()->organizerFeeCapBps())]),
            'upload_deadline.after_or_equal' => __('The upload deadline cannot be before the event.'),
            'sales_end_at.after_or_equal' => __('Sales cannot end before the upload deadline.'),
            'bib_max.gte' => __('The last bib number cannot be lower than the first one.'),
        ];
    }

    /**
     * Las fechas límite cubren el día entero, en hora de Colombia.
     *
     * @return array{photo_price: int, package_price: int, presale_package_price: int|null, organizer_fee_bps: int, enrollment_mode: EnrollmentMode, enrollment_deadline: CarbonImmutable|null, max_photographers: int|null, max_photos_per_photographer: int|null, upload_deadline: CarbonImmutable, sales_end_at: CarbonImmutable|null, bib_min: int|null, bib_max: int|null, watermark_text: string|null, guidelines: string|null}
     */
    public function rulesData(): array
    {
        return [
            'photo_price' => $this->integer('photo_price'),
            'package_price' => $this->integer('package_price'),
            'presale_package_price' => $this->filled('presale_package_price') ? $this->integer('presale_package_price') : null,
            'organizer_fee_bps' => $this->integer('organizer_fee_bps'),
            'enrollment_mode' => $this->enum('enrollment_mode', EnrollmentMode::class) ?? EnrollmentMode::Open,
            'enrollment_deadline' => $this->endOfDay('enrollment_deadline'),
            'max_photographers' => $this->filled('max_photographers') ? $this->integer('max_photographers') : null,
            'max_photos_per_photographer' => $this->filled('max_photos_per_photographer') ? $this->integer('max_photos_per_photographer') : null,
            'upload_deadline' => $this->endOfDay('upload_deadline') ?? CarbonImmutable::now()->endOfDay(),
            'sales_end_at' => $this->endOfDay('sales_end_at'),
            'bib_min' => $this->filled('bib_min') ? $this->integer('bib_min') : null,
            'bib_max' => $this->filled('bib_max') ? $this->integer('bib_max') : null,
            'watermark_text' => $this->filled('watermark_text') ? $this->string('watermark_text')->toString() : null,
            'guidelines' => $this->filled('guidelines') ? $this->string('guidelines')->toString() : null,
        ];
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
