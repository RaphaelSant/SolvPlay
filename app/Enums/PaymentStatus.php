<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Received = 'received';
    case Overdue = 'overdue';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Confirmed => 'Confirmado',
            self::Received => 'Recebido',
            self::Overdue => 'Vencido',
            self::Refunded => 'Estornado',
            self::Cancelled => 'Cancelado',
            self::Failed => 'Falhou',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'orange',
            self::Confirmed, self::Received => 'green',
            self::Overdue, self::Failed => 'red',
            self::Refunded, self::Cancelled => 'gray',
        };
    }

    public function isPaid(): bool
    {
        return in_array($this, [self::Confirmed, self::Received], true);
    }

    /** Mapeia status do Asaas para status local. */
    public static function fromAsaas(string $status): self
    {
        return match (strtoupper($status)) {
            'CONFIRMED' => self::Confirmed,
            'RECEIVED', 'RECEIVED_IN_CASH', 'DUNNING_RECEIVED' => self::Received,
            'OVERDUE', 'DUNNING_REQUESTED' => self::Overdue,
            'REFUNDED', 'REFUND_REQUESTED', 'REFUND_IN_PROGRESS', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE', 'AWAITING_CHARGEBACK_REVERSAL' => self::Refunded,
            'DELETED', 'CANCELLED' => self::Cancelled,
            default => self::Pending,
        };
    }
}
