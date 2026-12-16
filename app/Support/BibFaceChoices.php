<?php

namespace App\Support;

/**
 * Las caras que eligió esta sesión en un evento (1.36): una por dorsal, para
 * que quien compra los paquetes de varios competidores (sus hijos, su
 * equipo) los lleve en una sola orden. Elegir otra cara para el mismo dorsal
 * reemplaza la anterior. Se guardan las de los últimos dorsales (MAX).
 */
final readonly class BibFaceChoices
{
    public const int MAX = 20;

    /**
     * @param  list<BibFaceChoice>  $choices  de la más antigua a la más reciente
     */
    private function __construct(private array $choices) {}

    public static function sessionKey(int $eventId): string
    {
        return "bib-face.{$eventId}";
    }

    /**
     * Lee la sesión. Antes de guardar una por dorsal se guardaba una sola
     * cara por evento (`{bib, person}`): esa sesión sigue sirviendo.
     */
    public static function fromSession(mixed $value): self
    {
        if (! is_array($value)) {
            return new self([]);
        }

        $entries = array_key_exists('bib', $value) ? [$value] : $value;
        $choices = array_values(array_filter(array_map(BibFaceChoice::fromSession(...), $entries)));

        return new self($choices);
    }

    public function for(string $bib): ?BibFaceChoice
    {
        return array_find($this->choices, fn (BibFaceChoice $choice): bool => $choice->bib === $bib);
    }

    public function with(BibFaceChoice $choice): self
    {
        $others = array_values(array_filter($this->choices, fn (BibFaceChoice $existing): bool => $existing->bib !== $choice->bib));

        return new self(array_slice([...$others, $choice], -self::MAX));
    }

    public function without(string $bib): self
    {
        return new self(array_values(array_filter($this->choices, fn (BibFaceChoice $choice): bool => $choice->bib !== $bib)));
    }

    /**
     * @return list<BibFaceChoice>
     */
    public function all(): array
    {
        return $this->choices;
    }

    public function isEmpty(): bool
    {
        return $this->choices === [];
    }

    /**
     * @return list<array{bib: string, person: int}>
     */
    public function toArray(): array
    {
        return array_map(fn (BibFaceChoice $choice): array => $choice->toArray(), $this->choices);
    }
}
