<?php

namespace App\Enums;

enum ParticipantStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Confirmed = 'confirmed';
    case Waitlist = 'waitlist';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Aguardando aprovação',
            self::Approved => 'Aprovado',
            self::Confirmed => 'Presença confirmada',
            self::Waitlist => 'Lista de espera',
            self::Rejected => 'Recusado',
            self::Cancelled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested => 'orange',
            self::Approved => 'blue',
            self::Confirmed => 'green',
            self::Waitlist => 'gray',
            self::Rejected, self::Cancelled => 'red',
        };
    }

    /** Status que ocupam vaga. */
    public static function occupying(): array
    {
        return [self::Approved->value, self::Confirmed->value];
    }
}
