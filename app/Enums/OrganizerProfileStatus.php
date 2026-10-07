<?php

namespace App\Enums;

/**
 * El perfil de organizador es también la solicitud del rol: nace en
 * `pending` y el admin la aprueba o la rechaza. Una solicitud rechazada se
 * puede volver a enviar.
 */
enum OrganizerProfileStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
