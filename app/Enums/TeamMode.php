<?php

namespace App\Enums;

enum TeamMode: string
{
    case Arrival = 'arrival';
    case Random = 'random';
    case Balanced = 'balanced';

    public function label(): string
    {
        return match ($this) {
            self::Arrival => 'Ordem de chegada',
            self::Random => 'Sorteio aleatório',
            self::Balanced => 'Sorteio equilibrado',
        };
    }
}
