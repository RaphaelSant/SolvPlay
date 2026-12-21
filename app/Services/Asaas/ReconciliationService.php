<?php

namespace App\Services\Asaas;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookEvent;
use Throwable;

/**
 * Conciliação: compara pagamentos locais com o Asaas, importa cobranças novas de
 * assinaturas, reprocessa webhooks com falha e rebaixa planos vencidos.
 */
class ReconciliationService
{
    public function __construct(
        private AsaasClient $client,
        private AsaasBillingService $billing,
        private AsaasWebhookHandler $webhooks,
        private AsaasConfig $config,
    ) {}

    public function run(): array
    {
        $report = ['synced' => 0, 'changed' => 0, 'imported' => 0, 'webhooks_retried' => 0, 'downgraded' => 0, 'errors' => 0];

        if ($this->config->isConfigured()) {
            // 1. Pagamentos pendentes/vencidos ou recentes
            Payment::whereNotNull('asaas_payment_id')
                ->where(fn ($q) => $q->whereIn('status', [PaymentStatus::Pending->value, PaymentStatus::Overdue->value])
                    ->orWhere('updated_at', '>=', now()->subDays(2)))
                ->orderBy('id')->chunkById(50, function ($payments) use (&$report) {
                    foreach ($payments as $p) {
                        try {
                            $before = $p->status;
                            $p = $this->billing->sync($p);
                            $report['synced']++;
                            if ($before !== $p->status) {
                                $report['changed']++;
                            }
                        } catch (Throwable) {
                            $report['errors']++;
                        }
                    }
                });

            // 2. Cobranças novas de assinaturas ativas que não chegaram por webhook
            Subscription::whereNotNull('asaas_subscription_id')
                ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Overdue->value, SubscriptionStatus::Pending->value])
                ->each(function (Subscription $s) use (&$report) {
                    try {
                        foreach ($this->client->subscriptionPayments($s->asaas_subscription_id)['data'] ?? [] as $remote) {
                            if (! Payment::where('asaas_payment_id', $remote['id'])->exists()) {
                                $this->billing->upsertFromAsaas($remote, $s);
                                $report['imported']++;
                            }
                        }
                    } catch (Throwable) {
                        $report['errors']++;
                    }
                });

            // 3. Webhooks com falha
            foreach (WebhookEvent::where('status', 'failed')->where('created_at', '>=', now()->subDays(7))->get() as $evt) {
                try {
                    $this->webhooks->process($evt);
                    $report['webhooks_retried']++;
                } catch (Throwable) {
                    $report['errors']++;
                }
            }
        }

        // 4. Planos vencidos voltam para o gratuito
        $report['downgraded'] = User::whereNotNull('plan_id')->whereNotNull('plan_expires_at')
            ->where('plan_expires_at', '<', now())->update(['plan_id' => null, 'plan_expires_at' => null]);
        Subscription::where('status', SubscriptionStatus::Overdue->value)
            ->whereNotNull('current_period_end')->where('current_period_end', '<', now()->subDays(30))
            ->update(['status' => SubscriptionStatus::Expired->value]);

        return $report;
    }
}
