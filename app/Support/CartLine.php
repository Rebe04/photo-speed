<?php

namespace App\Support;

use App\Enums\OrderItemType;
use App\Models\BibDetection;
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

    /**
     * El paquete de una persona (1.36): sus fotos y las de su dorsal leído
     * sin cara. `$bib` es el dorsal que eligió o el de la persona.
     */
    public static function personPackage(string $id, FacePerson $person, ?string $bib, int $price): self
    {
        return new self($id, OrderItemType::Package, $price, bib: $bib, person: $person);
    }

    /**
     * Lo que compra, para no cobrar dos veces lo mismo.
     */
    public function key(): string
    {
        return match (true) {
            $this->photo !== null => "photo:{$this->photo->id}",
            $this->person !== null => "person:{$this->person->id}",
            default => "bib:{$this->bib}",
        };
    }

    /**
     * Si este paquete incluye la foto (§7, fórmula de acceso, PackagePhotos).
     * Necesita las detecciones confirmadas y las caras de la foto cargadas.
     */
    public function covers(Photo $photo): bool
    {
        return match (true) {
            $this->person !== null => $photo->faceDetections->contains('face_person_id', $this->person->id)
                || ($this->bib !== null && $photo->bibDetections->contains(
                    fn (BibDetection $detection): bool => $detection->bib_number === $this->bib && $detection->face_detection_id === null,
                )),
            $this->bib !== null => $photo->bibDetections->contains('bib_number', $this->bib),
            default => false,
        };
    }
}
