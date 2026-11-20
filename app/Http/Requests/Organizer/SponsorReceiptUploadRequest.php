<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use App\Models\PlatformSetting;
use App\Support\SponsorReceipts;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Pedir la URL para subir el comprobante de una transferencia (§3.6,
 * 1.28b): una imagen o un PDF, hasta el peso máximo, y solo si Comisiones
 * acepta transferencias.
 */
class SponsorReceiptUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event
            && $this->user()->can('buySponsorPackages', $event)
            && PlatformSetting::current()->sponsored_accepts_transfers;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'content_type' => ['required', 'string', Rule::in(array_keys(SponsorReceipts::MIME_TYPES))],
            'size' => ['required', 'integer', 'min:1', 'max:'.SponsorReceipts::MAX_BYTES],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_type.in' => __('The receipt must be an image or a PDF.'),
            'size.max' => __('The receipt can weigh up to :size MB.', ['size' => SponsorReceipts::MAX_BYTES / 1024 / 1024]),
        ];
    }
}
