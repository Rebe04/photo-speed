<?php

namespace App\Support;

/**
 * La cara que eligió quien buscó un dorsal (1.36): «¿Cuál eres tú?». Lo
 * único que se guarda, en su sesión, como el selfie (SelfieMatch). De ella
 * sale su paquete: las fotos de su cara y las de su dorsal leído sin cara
 * (PackagePhotos). Solo cambia lo que compra esa sesión, nunca el dorsal de
 * nadie.
 */
final readonly class BibFaceChoice
{
    public function __construct(
        public string $bib,
        public int $person,
    ) {}

    public static function sessionKey(int $eventId): string
    {
        return "bib-face.{$eventId}";
    }

    /**
     * @return array{bib: string, person: int}
     */
    public function toArray(): array
    {
        return ['bib' => $this->bib, 'person' => $this->person];
    }

    public static function fromSession(mixed $value): ?self
    {
        if (! is_array($value) || ! is_string($value['bib'] ?? null) || ! is_int($value['person'] ?? null)) {
            return null;
        }

        return new self($value['bib'], $value['person']);
    }
}
