<?php

namespace App\Enum;

enum ModePaiement: string
{
    case CARTE = 'CARTE';
    case ESPECES = 'ESPECES';
    case SIMULATION = 'SIMULATION';

    public function label(): string
    {
        return match ($this) {
            self::CARTE => 'Carte bancaire',
            self::ESPECES => 'Espèces',
            self::SIMULATION => 'Paiement simulé',
        };
    }
}
