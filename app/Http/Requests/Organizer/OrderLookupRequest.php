<?php

namespace App\Http\Requests\Organizer;

use App\Models\Event;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * El organizador abre una orden pagada de su evento con su número y el
 * correo del comprador, para entregarle sus fotos (tarea 1.30).
 */
class OrderLookupRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof Event && ($this->user()?->can('viewSales', $event) ?? false);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'order' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'order' => __('order number'),
        ];
    }

    public function orderId(): int
    {
        return $this->integer('order');
    }

    public function email(): string
    {
        return $this->string('email')->trim()->lower()->toString();
    }
}
