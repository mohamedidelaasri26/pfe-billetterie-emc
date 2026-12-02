<?php

namespace App\Enum;

enum StatutBillet: string
{
    case RESERVE = 'RESERVE';
    case VALIDE = 'VALIDE';
    case ANNULE = 'ANNULE';
    case UTILISE = 'UTILISE';

    public function label(): string
    {
        return match ($this) {
            self::RESERVE => 'Réservé temporairement',
            self::VALIDE => 'Valide',
            self::ANNULE => 'Annulé',
            self::UTILISE => 'Utilisé',
        };
    }
}
