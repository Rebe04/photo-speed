<?php

namespace App\Support;

use App\Enums\OrderItemType;
use App\Models\FacePerson;
use App\Models\Photo;

/**
 * Un ítem del carrito ya validado, con el precio del servidor (1.13): una
 * foto suelta, o el paquete de un dorsal o de una persona (§3.3).
 */
final readonly class CartLine
{
    /**
     * @param  string  $id  el id del ítem en el carrito del navegador
     */
    private function __construct(
        public string $id,
        public OrderItemType $type,
        public int $price,
        public ?Photo $photo = null,
        public ?string $bib = null,
        public ?FacePerson $person = null,
    ) {}

    public static function photo(string $id, Photo $photo, int $price): self
    {
        return new self($id, OrderItemType::Photo, $price, photo: $photo);
    }

    public static function bibPackage(string $id, string $bib, int $price): self
    {
        return new self($id, OrderItemType::Package, $price, bib: $bib);
    }

    public static function personPackage(string $id, FacePerson $person, int $price): self
    {
        return new self($id, OrderItemType::Package, $price, person: $person);
    }

    /**
     * Lo que compra, para no cobrar dos veces lo mismo.
     */
    public function key(): string
    {
        return match (true) {
            $this->photo !== null => "photo:{$this->photo->id}",
            $this->bib !== null => "bib:{$this->bib}",
            default => 'person:'.$this->person?->id,
        };
    }

    /**
     * Si este paquete incluye la foto (§7, fórmula de acceso). Necesita las
     * detecciones confirmadas y las caras de la foto cargadas.
     */
    public function covers(Photo $photo): bool
    {
        return match (true) {
            $this->bib !== null => $photo->bibDetections->contains('bib_number', $this->bib),
            $this->person !== null => $photo->faceDetections->contains('face_person_id', $this->person->id),
            default => false,
        };
    }
}
