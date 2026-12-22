<?php

namespace App\Services\Asaas;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Exceptions\DomainRuleException;
use App\Models\AsaasCustomer;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Notifications\PaymentStatusChanged;
use App\Support\Document;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Regras de cobrança: clientes, assinaturas, pagamentos avulsos, aplicação de status
 * e benefícios do plano. Idempotente: pode receber o mesmo evento várias vezes.
 */
class AsaasBillingService
{
    public const BILLING_TYPES = ['PIX' => 'Pix', 'BOLETO' => 'Boleto', 'CREDIT_CARD' => 'Cartão de crédito'];

    public function __construct(private AsaasClient $client, private AsaasConfig $config) {}

    /** Cria (ou reaproveita) o cliente no Asaas. */
    public function ensureCustomer(User $user): string
    {
        $env = $this->config->environment();
        $existing = $user->asaasCustomer()->where('environment', $env)->first();
        if ($existing) {
            return $existing->asaas_customer_id;
        }
        if (! $user->cpf_cnpj) {
            throw new DomainRuleException('Informe seu CPF ou CNPJ para gerar a cobrança.');
        }

        $remote = $this->client->findCustomerByDocument($user->cpf_cnpj);
        $remote ??= $this->client->createCustomer(array_filter([
            'name' => $user->name,
            'cpfCnpj' => $user->cpf_cnpj,
            'email' => $user->email,
            'mobilePhone' => preg_replace('/\D/', '', (string) $user->phone) ?: null,
            'externalReference' => 'user:'.$user->id,
            'notificationDisabled' => false,
        ]));

        AsaasCustomer::updateOrCreate(['user_id' => $user->id], ['asaas_customer_id' => $remote['id'], 'environment' => $env]);

        return $remote['id'];
    }

    /**
     * Inicia a contratação de um plano. Usa lock por usuário + verificação de cobrança
     * pendente igual para evitar cobranças duplicadas (duplo clique, reenvio do form).
     */
    public function checkout(User $user, Plan $plan, string $billingType): Payment
    {
        if (! array_key_exists($billingType, self::BILLING_TYPES)) {
            throw new DomainRuleException('Forma de pagamento inválida.');
        }
        if ($plan->isFree() || ! $plan->active) {
            throw new DomainRuleException('Este plano não pode ser contratado.');
        }

        $lock = Cache::lock("checkout:{$user->id}", 30);
        if (! $lock->get()) {
            throw new DomainRuleException('Já estamos processando uma cobrança sua. Aguarde alguns segundos.');
        }

        try {
            // Reaproveita cobrança pendente do mesmo plano/forma de pagamento
            $pending = Payment::where('user_id', $user->id)->where('plan_id', $plan->id)
                ->where('billing_type', $billingType)->where('status', PaymentStatus::Pending->value)
                ->where('due_date', '>=', today())->latest()->first();
            if ($pending) {
                return $pending;
            }

            if ($plan->kind === 'subscription') {
                if ($user->subscriptions()->where('plan_id', $plan->id)->where('status', SubscriptionStatus::Active->value)->exists()) {
                    throw new DomainRuleException('Você já possui uma assinatura ativa deste plano.');
                }
                // Tentativas anteriores ainda não pagas são descartadas. A assinatura ativa
                // continua valendo e só é cancelada quando a nova for paga (applyBenefits).
                foreach ($user->subscriptions()->where('status', SubscriptionStatus::Pending->value)->get() as $old) {
                    $this->cancelSubscription($old, 'Nova tentativa de contratação');
                }

                return $this->createSubscription($user, $plan, $billingType);
            }

            return $this->createOneTimePayment($user, $plan, $billingType);
        } finally {
            $lock->release();
        }
    }

    private function createSubscription(User $user, Plan $plan, string $billingType): Payment
    {
        $customerId = $this->ensureCustomer($user);
        $env = $this->config->environment();
        $due = today()->addDays($plan->trial_days ?: 0)->toDateString();

        $sub = Subscription::create([
            'user_id' => $user->id, 'plan_id' => $plan->id, 'billing_type' => $billingType,
            'value_cents' => $plan->price_cents, 'cycle' => $plan->billing_cycle ?? 'MONTHLY',
            'status' => SubscriptionStatus::Pending, 'next_due_date' => $due, 'environment' => $env,
        ]);

        $remote = $this->client->createSubscription([
            'customer' => $customerId,
            'billingType' => $billingType,
            'value' => $plan->price_cents / 100,
            'nextDueDate' => $due,
            'cycle' => $sub->cycle,
            'description' => "SolvPlay — Plano {$plan->name}",
            'externalReference' => 'sub:'.$sub->uuid,
        ]);
        $sub->update(['asaas_subscription_id' => $remote['id']]);

        // A primeira cobrança é gerada pelo Asaas junto com a assinatura
        $first = $this->client->subscriptionPayments($remote['id'])['data'][0] ?? null;
        if (! $first) {
            throw new AsaasException('Assinatura criada, mas a primeira cobrança ainda não foi gerada. Atualize a página em instantes.');
        }

        return $this->upsertFromAsaas($first, $sub);
    }

    private function createOneTimePayment(User $user, Plan $plan, string $billingType): Payment
    {
        $customerId = $this->ensureCustomer($user);
        $idem = "once:{$user->id}:{$plan->id}:{$billingType}:".today()->toDateString();

        // A unique(idempotency_key) impede duas linhas para a mesma intenção no mesmo dia
        $payment = DB::transaction(fn () => Payment::firstOrCreate(['idempotency_key' => $idem], [
            'user_id' => $user->id, 'plan_id' => $plan->id, 'billing_type' => $billingType,
            'value_cents' => $plan->price_cents, 'status' => PaymentStatus::Pending,
            'description' => "SolvPlay — {$plan->name}", 'due_date' => today()->addDays($this->config->dueDays()),
            'asaas_customer_id' => $customerId, 'environment' => $this->config->environment(),
            'payer_name' => $user->name, 'payer_document_hash' => $user->cpf_cnpj_hash,
        ]));

        if ($payment->asaas_payment_id) {
            return $payment;
        }

        $remote = $this->client->createPayment([
            'customer' => $customerId,
            'billingType' => $billingType,
            'value' => $plan->price_cents / 100,
            'dueDate' => $payment->due_date->toDateString(),
            'description' => $payment->description,
            'externalReference' => 'pay:'.$payment->uuid,
        ]);

        return $this->upsertFromAsaas($remote);
    }

    /** Cria/atualiza o pagamento local a partir do objeto `payment` do Asaas. */
    public function upsertFromAsaas(array $data, ?Subscription $sub = null): Payment
    {
        return DB::transaction(function () use ($data, $sub) {
            $payment = Payment::where('asaas_payment_id', $data['id'])->lockForUpdate()->first();

            if (! $payment && str_starts_with((string) ($data['externalReference'] ?? ''), 'pay:')) {
                $payment = Payment::where('uuid', substr($data['externalReference'], 4))->lockForUpdate()->first();
            }
            $sub ??= ! empty($data['subscription'])
                ? Subscription::where('asaas_subscription_id', $data['subscription'])->first()
                : null;

            if (! $payment) {
                $user = $sub?->user ?? AsaasCustomer::where('asaas_customer_id', $data['customer'] ?? '')->first()?->user;
                $payment = new Payment([
                    'idempotency_key' => 'asaas:'.$data['id'],
                    'user_id' => $user?->id,
                    'subscription_id' => $sub?->id,
                    'plan_id' => $sub?->plan_id,
                    'environment' => $sub?->environment ?? $this->config->environment(),
                    'payer_name' => $user?->name,
                    'payer_document_hash' => $user?->cpf_cnpj_hash,
                ]);
            }

            $old = $payment->status;
            $new = PaymentStatus::fromAsaas($data['status'] ?? 'PENDING');

            $payment->fill([
                'asaas_payment_id' => $data['id'],
                'asaas_customer_id' => $data['customer'] ?? $payment->asaas_customer_id,
                'subscription_id' => $payment->subscription_id ?? $sub?->id,
                'billing_type' => $data['billingType'] ?? $payment->billing_type ?? 'UNDEFINED',
                'value_cents' => Money::toCents($data['value'] ?? 0),
                'net_value_cents' => isset($data['netValue']) ? Money::toCents($data['netValue']) : $payment->net_value_cents,
                'asaas_status' => $data['status'] ?? null,
                'status' => $new,
                'description' => $data['description'] ?? $payment->description,
                'due_date' => $data['dueDate'] ?? $payment->due_date ?? today(),
                'invoice_url' => $data['invoiceUrl'] ?? $payment->invoice_url,
                'bank_slip_url' => $data['bankSlipUrl'] ?? $payment->bank_slip_url,
                'last_synced_at' => now(),
            ]);
            if ($payment->net_value_cents !== null) {
                $payment->fee_cents = max(0, $payment->value_cents - $payment->net_value_cents);
            }
            if ($new->isPaid() && ! $payment->paid_at) {
                $payment->paid_at = Carbon::parse($data['clientPaymentDate'] ?? $data['paymentDate'] ?? $data['confirmedDate'] ?? now());
            }
            if ($new === PaymentStatus::Refunded && ! $payment->refunded_at) {
                $payment->refunded_at = now();
            }
            $payment->save();

            if ($old !== $new) {
                $this->applyBenefits($payment, $old);
            }

            return $payment;
        });
    }

    /** Atualiza assinatura e plano do usuário de acordo com a transição de status do pagamento. */
    public function applyBenefits(Payment $payment, ?PaymentStatus $old): void
    {
        $user = $payment->user;
        $plan = $payment->plan ?? $payment->subscription?->plan;
        if (! $user || ! $plan) {
            return;
        }
        $sub = $payment->subscription;
        $grace = $this->config->graceDays();

        switch (true) {
            case $payment->status->isPaid():
                $until = $sub
                    ? Carbon::parse($payment->due_date)->add($sub->cycle === 'YEARLY' ? '1 year' : '1 month')->addDays($grace)->endOfDay()
                    : now()->addDays($plan->duration_days ?: 30)->endOfDay();
                if ($user->plan_id === $plan->id && $user->plan_expires_at && $user->plan_expires_at->gt($until)) {
                    $until = $user->plan_expires_at; // não encurta benefício já concedido
                }
                $user->forceFill(['plan_id' => $plan->id, 'plan_expires_at' => $until])->save();
                $sub?->update(['status' => SubscriptionStatus::Active, 'current_period_end' => $until]);
                if ($sub) {
                    // Troca de plano: só agora, com a nova paga, as outras assinaturas são canceladas
                    $others = $user->subscriptions()->whereKeyNot($sub->id)
                        ->whereIn('status', [SubscriptionStatus::Active->value, SubscriptionStatus::Pending->value, SubscriptionStatus::Overdue->value])->get();
                    foreach ($others as $other) {
                        $this->cancelSubscription($other, 'Troca de plano');
                    }
                }
                break;

            case $payment->status === PaymentStatus::Overdue:
                // Mantém o plano até o fim do período + carência; marca inadimplência
                $sub?->update(['status' => SubscriptionStatus::Overdue]);
                break;

            case in_array($payment->status, [PaymentStatus::Refunded, PaymentStatus::Cancelled], true):
                if ($old?->isPaid() && $user->plan_id === $plan->id) {
                    $user->forceFill(['plan_expires_at' => now()])->save();
                }
                break;
        }

        if ($old !== null || $payment->status !== PaymentStatus::Pending) {
            $user->notify(new PaymentStatusChanged($payment));
        }
    }

    public function cancelSubscription(Subscription $sub, string $reason = 'Cancelada pelo usuário'): void
    {
        if (in_array($sub->status, [SubscriptionStatus::Cancelled, SubscriptionStatus::Expired], true)) {
            return;
        }
        if ($sub->asaas_subscription_id) {
            try {
                $this->client->cancelSubscription($sub->asaas_subscription_id);
            } catch (AsaasException $e) {
                if ($e->status !== 404) {
                    throw $e;
                }
            }
        }
        $sub->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => mb_substr($reason, 0, 255)]);
        // Cobranças pendentes da assinatura são removidas pelo Asaas; espelha localmente
        $sub->payments()->where('status', PaymentStatus::Pending->value)->update(['status' => PaymentStatus::Cancelled->value]);
        // Benefício segue até o fim do período já pago (plan_expires_at)
    }

    /** Busca dados do PIX (QR Code + copia e cola) e guarda no pagamento. */
    public function pixData(Payment $payment): ?array
    {
        if ($payment->billing_type !== 'PIX' || ! $payment->asaas_payment_id || $payment->status !== PaymentStatus::Pending) {
            return null;
        }
        if (! $payment->pix_payload) {
            $qr = $this->client->pixQrCode($payment->asaas_payment_id);
            $payment->update(['pix_payload' => $qr['payload'] ?? null, 'pix_qr_base64' => $qr['encodedImage'] ?? null]);
        }

        return ['payload' => $payment->pix_payload, 'image' => $payment->pix_qr_base64];
    }

    /** Consulta o Asaas e corrige o status local (conciliação). */
    public function sync(Payment $payment): Payment
    {
        if (! $payment->asaas_payment_id) {
            return $payment;
        }

        return $this->upsertFromAsaas($this->client->getPayment($payment->asaas_payment_id));
    }
}
