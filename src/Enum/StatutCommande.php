<?php

namespace App\Enum;

enum StatutCommande: string
{
    case EN_ATTENTE = 'EN_ATTENTE';
    case PAYEE = 'PAYEE';
    case ANNULEE = 'ANNULEE';
    case EXPIREE = 'EXPIREE';
    case REMBOURSEE = 'REMBOURSEE';

    public function label(): string
    {
        return match ($this) {
            self::EN_ATTENTE => 'En attente de paiement',
            self::PAYEE => 'Payée',
            self::ANNULEE => 'Annulée',
            self::EXPIREE => 'Expirée',
            self::REMBOURSEE => 'Remboursée',
        };
    }
}
