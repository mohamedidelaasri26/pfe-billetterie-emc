<?php

namespace App\Enum;

enum CanalCommande: string
{
    case EN_LIGNE = 'EN_LIGNE';
    case GUICHET = 'GUICHET';

    public function label(): string
    {
        return match ($this) {
            self::EN_LIGNE => 'En ligne',
            self::GUICHET => 'Guichet',
        };
    }
}
