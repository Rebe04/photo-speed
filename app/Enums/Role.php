<?php

namespace App\Enums;

enum Role: string
{
    case Admin = 'admin';
    case Organizer = 'organizer';
    case Photographer = 'photographer';
    case Athlete = 'athlete';

    /**
     * Roles a user can pick when signing up. Everyone is an athlete;
     * photographers get both roles. Organizers are approved by an admin.
     *
     * @return list<self>
     */
    public static function selfAssignable(): array
    {
        return [self::Athlete, self::Photographer];
    }
}
