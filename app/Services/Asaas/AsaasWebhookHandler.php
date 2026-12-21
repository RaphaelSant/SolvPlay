<?php

namespace App\Services\Asaas;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Processa eventos de webhook já persistidos (dedup pela unique external_id). */
class AsaasWebhookHandler
{
    public function __construct(private AsaasBillingService $billing) {}

    public function process(WebhookEvent $evt): void
    {
        if ($evt->status === 'processed') {
            return;
        }
        try {
            $p = $evt->payload;
            $event = $evt->event;

            if (str_starts_with($event, 'PAYMENT_') && ! empty($p['payment']['id'])) {
                // Nunca confia cegamente no payload: em produção consulta o estado atual na API
                $data = $p['payment'];
                try {
                    $data = app(AsaasClient::class)->getPayment($data['id']);
                } catch (Throwable) {
                    // API fora do ar: segue com o payload recebido (token já validado)
                }
                if ($event === 'PAYMENT_DELETED') {
                    $data['status'] = 'DELETED';
                }
                $this->billing->upsertFromAsaas($data);
                $evt->status = 'processed';
            } elseif (str_starts_with($event, 'SUBSCRIPTION_') && ! empty($p['subscription']['id'])) {
                $sub = Subscription::where('asaas_subscription_id', $p['subscription']['id'])->first();
                if ($sub && in_array($event, ['SUBSCRIPTION_DELETED', 'SUBSCRIPTION_INACTIVATED'], true)
                    && $sub->status !== SubscriptionStatus::Cancelled) {
                    $sub->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Cancelada no Asaas']);
                }
                if ($sub && ! empty($p['subscription']['nextDueDate'])) {
                    $sub->update(['next_due_date' => $p['subscription']['nextDueDate']]);
                }
                $evt->status = $sub ? 'processed' : 'ignored';
            } else {
                $evt->status = 'ignored';
            }
            $evt->processed_at = now();
            $evt->error = null;
            $evt->save();
        } catch (Throwable $e) {
            Log::error('Falha ao processar webhook Asaas', ['id' => $evt->id, 'event' => $evt->event, 'error' => $e->getMessage()]);
            $evt->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
    }
}
