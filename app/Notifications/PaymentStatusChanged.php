<?php

namespace App\Notifications;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\Money;

class PaymentStatusChanged extends BaseNotification
{
    protected bool $mail = true;

    public function __construct(public Payment $payment) {}

    protected function payload(): array
    {
        $v = Money::brl($this->payment->value_cents);
        $url = route('billing.index');

        return match ($this->payment->status) {
            PaymentStatus::Confirmed, PaymentStatus::Received => ['icon' => '💚', 'title' => 'Pagamento confirmado', 'body' => "Recebemos {$v}. Seus benefícios premium estão ativos.", 'url' => $url],
            PaymentStatus::Overdue => ['icon' => '⚠️', 'title' => 'Pagamento vencido', 'body' => "A cobrança de {$v} venceu. Regularize para manter seus benefícios.", 'url' => $url],
            PaymentStatus::Refunded => ['icon' => '↩️', 'title' => 'Pagamento estornado', 'body' => "O pagamento de {$v} foi estornado.", 'url' => $url],
            PaymentStatus::Cancelled => ['icon' => '🗑️', 'title' => 'Cobrança cancelada', 'body' => "A cobrança de {$v} foi cancelada.", 'url' => $url],
            default => ['icon' => '🧾', 'title' => 'Nova cobrança', 'body' => "Cobrança de {$v} gerada, vence em {$this->payment->due_date->format('d/m/Y')}.", 'url' => $url],
        };
    }
}
