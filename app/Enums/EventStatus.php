<?php

namespace App\Enums;

enum EventStatus: string
{
    case Open = 'open';
    case Full = 'full';
    case InProgress = 'in_progress';
    case Finished = 'finished';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Inscrições abertas',
            self::Full => 'Lotada',
            self::InProgress => 'Em andamento',
            self::Finished => 'Finalizada',
            self::Cancelled => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'green',
            self::Full => 'orange',
            self::InProgress => 'blue',
            self::Finished => 'gray',
            self::Cancelled => 'red',
        };
    }
}
