<?php

namespace App\Enum;

enum StatutRepresentation: string
{
    case PLANIFIEE = 'PLANIFIEE';
    case OUVERTE = 'OUVERTE';
    case COMPLET = 'COMPLET';
    case ANNULEE = 'ANNULEE';
    case TERMINEE = 'TERMINEE';

    public function label(): string
    {
        return match ($this) {
            self::PLANIFIEE => 'Planifiée',
            self::OUVERTE => 'Ouverte à la vente',
            self::COMPLET => 'Complet',
            self::ANNULEE => 'Annulée',
            self::TERMINEE => 'Terminée',
        };
    }
}
