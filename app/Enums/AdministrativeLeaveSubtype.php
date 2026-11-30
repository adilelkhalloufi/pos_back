<?php

namespace App\Enums;

enum AdministrativeLeaveSubtype: string
{
    case MALADIE = 'maladie';
    case EXCEPTIONNEL = 'exceptionnel';
    case MATERNITE = 'maternite';
    case ACCIDENT_TRAVAIL = 'accident_travail';
    case AUTRE = 'autre';

    public function label(): string
    {
        return match ($this) {
            self::MALADIE => 'Maladie',
            self::EXCEPTIONNEL => 'Exceptionnel',
            self::MATERNITE => 'Maternité',
            self::ACCIDENT_TRAVAIL => 'Accident de travail',
            self::AUTRE => 'Autre',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(
            static fn (self $subtype): string => $subtype->value,
            self::cases()
        );
    }
}
