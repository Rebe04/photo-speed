<?php

namespace App\Http\Requests\Admin;

use App\Models\PlatformSetting;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Los precios de los paquetes del evento patrocinado, en Comisiones
 * (docs/ESPECIFICACION.md §3.6, tarea 1.28b): el precio base por foto, lo
 * mínimo que se queda la plataforma por foto, el mínimo de «Arma tu cupo»,
 * los paquetes predefinidos con su descuento y las transferencias.
 */
class SponsoredPricingRequest extends FormRequest
{
    public const int MAX_TIERS = 6;

    public function authorize(): bool
    {
        return $this->user()->can('update', PlatformSetting::current());
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sponsored_transfer_instructions' => filled($this->input('sponsored_transfer_instructions'))
                ? trim((string) $this->input('sponsored_transfer_instructions'))
                : null,
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sponsored_photo_price' => ['required', 'integer', 'min:100', 'max:1000000'],
            'sponsored_min_photo_net' => ['required', 'integer', 'min:0', 'max:1000000'],
            'sponsored_min_photos' => ['required', 'integer', 'min:1', 'max:100000'],
            'sponsored_tiers' => ['present', 'array', 'max:'.self::MAX_TIERS],
            'sponsored_tiers.*.photos' => ['required', 'integer', 'min:1', 'max:200000', 'distinct'],
            'sponsored_tiers.*.discount_bps' => ['required', 'integer', 'min:0', 'max:9000'],
            'sponsored_accepts_transfers' => ['required', 'boolean'],
            'sponsored_transfer_instructions' => ['nullable', 'required_if_accepted:sponsored_accepts_transfers', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sponsored_transfer_instructions.required_if_accepted' => __('Write where the organizers transfer.'),
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                // El precio base ya tiene que dejar el mínimo.
                if ($this->integer('sponsored_min_photo_net') > $this->integer('sponsored_photo_price')) {
                    $validator->errors()->add('sponsored_min_photo_net', __('The minimum cannot be over the price per photo.'));
                }
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        /** @var array<array{photos: int|string, discount_bps: int|string}> $tiers */
        $tiers = $this->input('sponsored_tiers', []);

        return [
            'sponsored_photo_price' => $this->integer('sponsored_photo_price'),
            'sponsored_min_photo_net' => $this->integer('sponsored_min_photo_net'),
            'sponsored_min_photos' => $this->integer('sponsored_min_photos'),
            'sponsored_tiers' => array_values(array_map(fn (array $tier): array => [
                'photos' => (int) $tier['photos'],
                'discount_bps' => (int) $tier['discount_bps'],
            ], $tiers)),
            'sponsored_accepts_transfers' => $this->boolean('sponsored_accepts_transfers'),
            'sponsored_transfer_instructions' => $this->input('sponsored_transfer_instructions'),
        ];
    }
}
