<?php

namespace App\Enums;

/**
 * Documento de identidad de una persona natural. El NIT de una organización
 * va aparte, en organizer_profiles.nit.
 */
enum DocumentType: string
{
    case CitizenshipCard = 'cc';
    case ForeignerId = 'ce';
    case TemporaryProtectionPermit = 'ppt';
    case Passport = 'passport';

    public function label(): string
    {
        return match ($this) {
            self::CitizenshipCard => 'CC',
            self::ForeignerId => 'CE',
            self::TemporaryProtectionPermit => 'PPT',
            self::Passport => 'Pasaporte',
        };
    }

    /**
     * Los pasaportes llevan letras; los demás documentos son solo dígitos.
     */
    public function numberPattern(): string
    {
        return match ($this) {
            self::Passport => '/^[A-Z0-9]{5,20}$/',
            default => '/^\d{5,15}$/',
        };
    }
}
