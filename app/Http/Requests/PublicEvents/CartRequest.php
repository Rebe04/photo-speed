<?php

namespace App\Http\Requests\PublicEvents;

use App\Models\Event;
use Closure;
use Illuminate\Auth\Access\Response;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * El carrito del navegador al ir a pagar (1.13). Aquí solo se revisa su
 * forma: qué se vende y a qué precio lo decide PriceCart.
 */
class CartRequest extends FormRequest
{
    public const int MAX_ITEMS = 200;

    public function authorize(): Response
    {
        return Gate::inspect('view', $this->event());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_ITEMS],
            'items.*' => ['required', 'array'],
            'items.*.id' => ['required', 'string', 'max:120', 'distinct'],
            'items.*.type' => ['required', 'string', 'in:photo,package'],
            'items.*.photo' => ['nullable', 'required_if:items.*.type,photo', 'integer', 'min:1'],
            'items.*.bib' => ['nullable', 'string', 'max:20'],
            'items.*.person' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * El paquete es de un dorsal, de una persona, o de la persona que eligió
     * su cara para ese dorsal (§3.3, 1.36).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach ($this->items() as $index => $item) {
                if ($item['type'] === 'package' && $item['bib'] === null && $item['person'] === null) {
                    $validator->errors()->add("items.{$index}", __('A package belongs to a bib or to a person.'));
                }
            }
        }];
    }

    /**
     * @return list<array{id: string, type: string, photo: int|null, bib: string|null, person: int|null}>
     */
    public function items(): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = (array) $this->input('items', []);

        return array_map(fn (array $item): array => [
            'id' => (string) $item['id'],
            'type' => (string) $item['type'],
            'photo' => isset($item['photo']) ? (int) $item['photo'] : null,
            'bib' => isset($item['bib']) && $item['bib'] !== '' ? (string) $item['bib'] : null,
            'person' => isset($item['person']) ? (int) $item['person'] : null,
        ], $items);
    }

    private function event(): Event
    {
        /** @var Event */
        return $this->route('event');
    }
}
