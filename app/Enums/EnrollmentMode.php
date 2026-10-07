<?php

namespace App\Enums;

/**
 * Cómo se inscriben los fotógrafos a un evento (tarea 1.6).
 *
 * - Open: la inscripción se aprueba sola, mientras haya cupo.
 * - Approval: el organizador aprueba o rechaza cada solicitud.
 */
enum EnrollmentMode: string
{
    case Open = 'open';
    case Approval = 'approval';
}
