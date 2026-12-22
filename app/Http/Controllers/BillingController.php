<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Plan;
use App\Services\Asaas\AsaasBillingService;
use App\Services\Asaas\AsaasConfig;
use App\Support\Document;
use Illuminate\Http\Request;

class BillingController extends Controller
{
    public function __construct(private AsaasBillingService $billing) {}

    public function plans(AsaasConfig $config)
    {
        return view('billing.plans', [
            'plans' => Plan::active()->get(),
            'paymentsEnabled' => $config->isConfigured() && \App\Models\FeatureFlag::isOn('payments'),
        ]);
    }

    public function index(Request $request)
    {
        $user = $request->user();

        return view('billing.index', [
            'user' => $user,
            'subscription' => $user->subscriptions()->with('plan')->latest()->first(),
            'payments' => $user->payments()->with('plan')->latest()->paginate(10),
            'plans' => Plan::active()->get(),
        ]);
    }

    public function document(Request $request)
    {
        $request->validate(['cpf_cnpj' => ['required', 'string', function ($a, $v, $fail) {
            if (! Document::isValid($v)) {
                $fail('CPF ou CNPJ inválido.');
            }
        }]]);
        $user = $request->user();
        $user->setDocument($request->cpf_cnpj);
        $user->save();

        return back()->with('success', 'Documento salvo com segurança.');
    }

    public function checkout(Request $request, Plan $plan)
    {
        if (! \App\Models\FeatureFlag::isOn('payments')) {
            return back()->with('error', 'Contratações temporariamente indisponíveis.');
        }
        $data = $request->validate([
            'billing_type' => ['required', 'in:'.implode(',', array_keys(AsaasBillingService::BILLING_TYPES))],
            'cpf_cnpj' => ['nullable', 'string'],
        ]);
        $user = $request->user();
        if (! $user->cpf_cnpj) {
            if (! Document::isValid($data['cpf_cnpj'] ?? null)) {
                return back()->withErrors(['cpf_cnpj' => 'Informe um CPF ou CNPJ válido para emitir a cobrança.'])->withInput();
            }
            $user->setDocument($data['cpf_cnpj']);
            $user->save();
        }

        $payment = $this->billing->checkout($user, $plan, $data['billing_type']);

        return redirect()->route('billing.payment', $payment);
    }

    public function payment(Request $request, Payment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 404);
        $pix = null;
        try {
            $pix = $this->billing->pixData($payment);
        } catch (\Throwable) {
            // QR indisponível no momento: o link da fatura continua funcionando
        }

        // assinatura atual (de outro plano) continua até este pagamento ser confirmado
        $current = $request->user()->subscriptions()->with('plan')->where('status', 'active')
            ->when($payment->subscription_id, fn ($q) => $q->whereKeyNot($payment->subscription_id))->first();

        return view('billing.payment', ['payment' => $payment->load('plan'), 'pix' => $pix, 'current' => $current]);
    }

    public function status(Request $request, Payment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id, 404);
        // Se ainda pendente, consulta o Asaas no máximo a cada 15s (fallback do webhook)
        if ($payment->status === PaymentStatus::Pending && (! $payment->last_synced_at || $payment->last_synced_at->lt(now()->subSeconds(15)))) {
            try {
                $payment = $this->billing->sync($payment);
            } catch (\Throwable) {
            }
        }

        return response()->json(['status' => $payment->status->value, 'label' => $payment->status->label(), 'paid' => $payment->status->isPaid()]);
    }

    public function cancel(Request $request)
    {
        $sub = $request->user()->subscriptions()->whereIn('status', ['active', 'pending', 'overdue'])->latest()->firstOrFail();
        $this->billing->cancelSubscription($sub);

        return back()->with('success', 'Assinatura cancelada. Seus benefícios seguem até o fim do período já pago.');
    }
}
