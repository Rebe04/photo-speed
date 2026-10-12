<?php

namespace App\Enums;

/**
 * Qué compra un ítem de la orden (docs/ESPECIFICACION.md §3.3 y §7): una
 * foto suelta, o el paquete de un dorsal o de una persona (por cara).
 */
enum OrderItemType: string
{
    case Photo = 'photo';
    case Package = 'package';
}
