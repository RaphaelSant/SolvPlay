<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando pagamento',
            self::Active => 'Ativa',
            self::Overdue => 'Inadimplente',
            self::Cancelled => 'Cancelada',
            self::Expired => 'Expirada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'orange',
            self::Active => 'green',
            self::Overdue => 'red',
            self::Cancelled, self::Expired => 'gray',
        };
    }
}
