<?php

namespace App\Support;

/**
 * El resultado de una búsqueda por selfie en un evento (1.12b): lo único
 * que se guarda, en la sesión de quien lo subió (§6). Las fotos se calculan
 * al mostrarlo, así entran las que se registren después.
 *
 * No va en la URL: con el id de una persona en un enlace, cualquiera podría
 * recorrerlos y ver agrupadas por cara las fotos de un desconocido.
 */
final readonly class SelfieMatch
{
    /**
     * @param  list<int>  $people  personas del evento, de la coincidencia más parecida a la menos: la primera es la suya
     * @param  list<int>  $faces  caras borrosas que coincidieron y todavía no tienen persona
     */
    public function __construct(
        public array $people,
        public array $faces,
    ) {}

    public static function sessionKey(int $eventId): string
    {
        return "selfie-search.{$eventId}";
    }

    /**
     * @return array{people: list<int>, faces: list<int>}
     */
    public function toArray(): array
    {
        return ['people' => $this->people, 'faces' => $this->faces];
    }

    public static function fromSession(mixed $value): ?self
    {
        if (! is_array($value) || ! is_array($value['people'] ?? null) || ! is_array($value['faces'] ?? null)) {
            return null;
        }

        return new self(
            array_values(array_map('intval', $value['people'])),
            array_values(array_map('intval', $value['faces'])),
        );
    }

    public function isEmpty(): bool
    {
        return $this->people === [] && $this->faces === [];
    }
}
