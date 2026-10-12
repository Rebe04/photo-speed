<?php

namespace App\Support;

use App\Enums\OrderItemType;
use App\Models\Event;
use App\Models\OrderItem;

/**
 * Un ítem del carrito validado o de la orden como lo ve el comprador, con la
 * forma del tipo OrderLine de React (resources/js/types/orders.ts). La foto
 * va con sus vistas previas con marca de agua (PublicPhoto).
 */
final class OrderLine
{
    /**
     * @return array{id: string, type: string, price: int, photo: array<string, mixed>|null, bib: string|null, person: int|null}
     */
    public static function fromCart(CartLine $line, Event $event): array
    {
        return [
            'id' => $line->id,
            'type' => $line->type->value,
            'price' => $line->price,
            'photo' => $line->photo !== null ? PublicPhoto::present($line->photo, $event->name) : null,
            'bib' => $line->bib,
            'person' => $line->person?->id,
        ];
    }

    /**
     * Necesita `photo.photographer.photographerProfile` cargado.
     *
     * @return array{id: string, type: string, price: int, photo: array<string, mixed>|null, bib: string|null, person: int|null}
     */
    public static function fromItem(OrderItem $item, Event $event): array
    {
        return [
            'id' => (string) $item->id,
            'type' => $item->type->value,
            'price' => $item->price,
            'photo' => $item->type === OrderItemType::Photo && $item->photo !== null ? PublicPhoto::present($item->photo, $event->name) : null,
            'bib' => $item->bib_number,
            'person' => $item->face_person_id,
        ];
    }
}
