<?php

namespace App\Enums;

/**
 * Ciclo de vida del evento (docs/ESPECIFICACION.md §4.1).
 *
 * - Draft: lo prepara el organizador; nadie más lo ve.
 * - Published: los fotógrafos pueden inscribirse. Ya no se despublica ni se borra.
 * - Selling: ya tiene fotos a la venta. Pasa a este estado cuando la primera
 *   foto queda lista (DetectBibsJob, tarea 1.10).
 * - Closed: pendiente de definir (§12, decisión 9).
 * - Cancelled: el organizador lo canceló después de publicarlo y el
 *   superadmin lo ocultó porque ya tenía fotos u órdenes (CancelEvent,
 *   1.41). No tiene página pública ni vende; quien compró conserva sus
 *   fotos. No tiene vuelta atrás.
 */
enum EventStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Selling = 'selling';
    case Closed = 'closed';
    case Cancelled = 'cancelled';
}
