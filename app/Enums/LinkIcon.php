<?php

namespace App\Enums;

/**
 * Ícono de un enlace de la página de enlaces (1.31). La lista es cerrada e
 * incluye las redes sociales, para que todas las filas se vean iguales. Cada
 * caso tiene su dibujo en resources/js/components/public/link-row.tsx.
 */
enum LinkIcon: string
{
    case Link = 'link';
    case Camera = 'camera';
    case Calendar = 'calendar';
    case Info = 'info';
    case Store = 'store';
    case Mail = 'mail';
    case Phone = 'phone';
    case MapPin = 'map_pin';
    case Globe = 'globe';
    case Star = 'star';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Tiktok = 'tiktok';
    case Whatsapp = 'whatsapp';
    case Youtube = 'youtube';
}
