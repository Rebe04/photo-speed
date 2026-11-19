<?php

namespace App\Enums;

/**
 * Quién pone el descuento de un cupón (docs/ESPECIFICACION.md §3.5):
 *
 * - `Platform` (1.27): la plataforma. Fotógrafos y organizador cobran como
 *   a precio completo; la parte de la plataforma puede quedar en negativo.
 *   También el cupón gratis (100 %).
 * - `Shared` (1.27): el compartido especial del superadmin, acordado por
 *   fuera con los fotógrafos. El reparto de siempre (§3.2) sobre el precio
 *   con descuento: cada parte pone en proporción a lo que gana. Hasta el 99 %.
 * - `Organizer` (1.27b): el del organizador, para su evento. Lo pone él
 *   solo, hasta lo que gana en la orden; la plataforma y los fotógrafos
 *   cobran como a precio completo.
 * - `EventShared` (1.27b): el compartido normal del organizador. La
 *   plataforma cobra como a precio completo y el organizador y los
 *   fotógrafos ponen en proporción a lo que ganan, hasta el máximo de la
 *   regla del evento que aceptaron los fotógrafos.
 */
enum CouponFunding: string
{
    case Platform = 'platform';
    case Shared = 'shared';
    case Organizer = 'organizer';
    case EventShared = 'event_shared';

    public function label(): string
    {
        return match ($this) {
            self::Platform => 'De la plataforma',
            self::Shared => 'Compartido especial',
            self::Organizer => 'Del organizador',
            self::EventShared => 'Compartido del evento',
        };
    }

    /**
     * Los que crea el organizador para su evento: nunca tocan la parte de
     * la plataforma.
     */
    public function isOrganizers(): bool
    {
        return $this === self::Organizer || $this === self::EventShared;
    }

    /**
     * Los del superadmin, los que se crean en Admin → Cupones.
     *
     * @return list<self>
     */
    public static function admin(): array
    {
        return [self::Platform, self::Shared];
    }

    /**
     * Los que el organizador crea para su evento.
     *
     * @return list<self>
     */
    public static function organizer(): array
    {
        return [self::Organizer, self::EventShared];
    }
}
