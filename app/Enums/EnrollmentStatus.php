<?php

namespace App\Enums;

/**
 * Estado de la inscripción de un fotógrafo a un evento (tarea 1.6).
 *
 * - Pending: espera la decisión del organizador (modo `approval`).
 * - Approved: puede subir fotos. Solo los aprobados ocupan cupo.
 * - Rejected: el organizador lo rechazó o lo retiró. No vuelve a pedir
 *   cupo en ese evento, pero el organizador lo puede aprobar después.
 */
enum EnrollmentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
}
