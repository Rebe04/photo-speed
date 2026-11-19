<?php

namespace App\Http\Requests\Organizer;

use App\Enums\CouponDiscountType;
use App\Enums\CouponFunding;
use App\Http\Requests\Admin\StoreCouponRequest;
use App\Models\Event;
use App\Support\Percent;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Enum;

/**
 * El organizador crea un cupón para su evento (docs/ESPECIFICACION.md §3.5,
 * tarea 1.27b): el suyo, que pone él solo, o el compartido del evento, que
 * pone con los fotógrafos. Las reglas del código son las del superadmin
 * (StoreCouponRequest), menos el evento (es este), el correo para el
 * cliente (solo el superadmin) y los topes:
 *
 * - Del organizador: el porcentaje no pasa de su comisión. En cada orden,
 *   además, el descuento no pasa de lo que él gana en ella (Coupon::capFor).
 * - Compartido del evento: el porcentaje no pasa del menor máximo que
 *   aceptaron los fotógrafos (Event::sharedDiscountCapBps).
 */
class StoreEventCouponRequest extends StoreCouponRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageCoupons', $this->event()) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['event_id'], $rules['message'], $rules['send']);

        $percent = $this->input('discount_type') === CouponDiscountType::Percent->value;
        $cap = $this->capBps();

        return [
            ...$rules,
            'funding' => ['required', (new Enum(CouponFunding::class))->only(CouponFunding::organizer()), function (string $attribute, mixed $value, \Closure $fail) use ($cap): void {
                if ($cap === 0) {
                    $fail($this->input('funding') === CouponFunding::Organizer->value
                        ? __('With a 0% fee there is nothing to discount from your share.')
                        : __('Set a maximum shared discount in the event rules first, and wait for the photographers to accept it.'));
                }
            }],
            'percent' => $percent && $cap > 0
                ? ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.($cap / 100)]
                : ['exclude'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'percent.max' => $this->input('funding') === CouponFunding::Organizer->value
                ? __('Your coupon goes up to your fee, :cap.', ['cap' => Percent::format($this->capBps())])
                : __('The shared discount goes up to :cap: the lowest maximum the photographers accepted.', ['cap' => Percent::format($this->capBps())]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function coupon(): array
    {
        return [
            ...parent::coupon(),
            'event_id' => $this->event()->id,
            'message' => null,
        ];
    }

    public function send(): bool
    {
        return false;
    }

    /**
     * El porcentaje máximo del tipo elegido, en puntos básicos.
     */
    private function capBps(): int
    {
        $event = $this->event();

        return match ($this->input('funding')) {
            CouponFunding::Organizer->value => $event->rules->organizer_fee_bps ?? 0,
            CouponFunding::EventShared->value => $event->sharedDiscountCapBps(),
            default => 1,
        };
    }

    private function event(): Event
    {
        $event = $this->route('event');

        abort_unless($event instanceof Event, 404);

        return $event;
    }
}
