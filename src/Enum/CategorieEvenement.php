<?php

namespace App\Enum;

enum CategorieEvenement: string
{
    case CONCERT = 'CONCERT';
    case THEATRE = 'THEATRE';
    case CONFERENCE = 'CONFERENCE';

    public function label(): string
    {
        return match ($this) {
            self::CONCERT => 'Concert',
            self::THEATRE => 'Théâtre',
            self::CONFERENCE => 'Conférence',
        };
    }
}
