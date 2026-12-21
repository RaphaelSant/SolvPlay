<?php

namespace App\Enums;

enum Role: string
{
    case Player = 'player';
    case Organizer = 'organizer';
    case Superadmin = 'superadmin';

    public function label(): string
    {
        return match ($this) {
            self::Player => 'Jogador',
            self::Organizer => 'Organizador',
            self::Superadmin => 'Superadministrador',
        };
    }
}
