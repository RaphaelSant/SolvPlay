<x-layouts.app title="Pagamento">
    <div class="mx-auto max-w-lg" x-data="paymentStatus({ status: @js($payment->status->value), label: @js($payment->status->label()), paid: @js($payment->status->isPaid()), url: @js(route('billing.status', $payment)), successUrl: @js(route('billing.index')) })">
        <a href="{{ route('billing.index') }}" class="btn-ghost btn-sm -ml-2"><x-icon name="arrow-left" class="size-4"/>Assinatura</a>
        <div class="card mt-2 overflow-hidden">
            <div class="bg-deep p-5 text-white">
                <p class="mono text-xs uppercase tracking-wider text-white/60">Cobrança</p>
                <p class="mt-1 text-lg font-semibold">{{ $payment->plan?->name ?? $payment->description }}</p>
                <p class="mono mt-2 text-3xl font-semibold">{{ \App\Support\Money::brl($payment->value_cents) }}</p>
                <p class="mono text-xs text-white/60">Vencimento {{ $payment->due_date->format('d/m/Y') }}</p>
            </div>
            <div class="p-5">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-muted">Status</span>
                    <span class="flex items-center gap-2 text-sm font-semibold" :class="paid ? 'text-emerald-600' : (status === 'pending' ? 'text-accent-600' : 'text-red-600')">
                        <span x-show="status === 'pending'" class="size-3 animate-spin rounded-full border-2 border-accent border-t-transparent"></span>
                        <span x-text="label"></span>
                    </span>
                </div>

                <template x-if="paid"><div class="mt-5 rounded-2xl bg-emerald-50 p-5 text-center animate-pop"><p class="text-4xl">🎉</p><p class="mt-2 font-semibold text-emerald-700">Pagamento confirmado!</p><p class="text-sm text-emerald-700/80">Seus benefícios já estão ativos.</p></div></template>

                @if($current)
                    <p x-show="status === 'pending'" class="mt-4 rounded-xl bg-primary-50 p-3 text-xs text-primary">Sua assinatura atual ({{ $current->plan?->name }}) continua valendo até este pagamento ser confirmado. Se desistir, nada muda.</p>
                @endif
                <div x-show="status === 'pending'">
                    @if($pix)
                        <div class="mt-5 text-center">
                            <p class="text-sm font-semibold">Pague com Pix</p>
                            @if($pix['image'])<img src="data:image/png;base64,{{ $pix['image'] }}" alt="QR Code Pix" class="mx-auto mt-3 size-56 rounded-2xl ring-1 ring-line">@endif
                            <div class="mt-3 flex gap-2"><input readonly value="{{ $pix['payload'] }}" class="input mono text-xs" aria-label="Pix copia e cola"><button type="button" x-data x-copy="@js($pix['payload'])" class="btn-primary"><x-icon name="copy" class="size-4"/>Copiar</button></div>
                            <p class="mt-2 text-xs text-muted">A confirmação é automática em poucos segundos após o pagamento.</p>
                        </div>
                    @endif
                    @if($payment->invoice_url)
                        <a href="{{ $payment->invoice_url }}" target="_blank" rel="noopener" class="btn-outline mt-4 w-full"><x-icon name="external" class="size-4"/>{{ $payment->billing_type === 'CREDIT_CARD' ? 'Pagar com cartão (ambiente seguro Asaas)' : 'Abrir fatura' }}</a>
                    @endif
                    @if($payment->bank_slip_url)
                        <a href="{{ $payment->bank_slip_url }}" target="_blank" rel="noopener" class="btn-ghost mt-2 w-full"><x-icon name="receipt" class="size-4"/>Baixar boleto</a>
                    @endif
                </div>
            </div>
        </div>
        <p class="mt-3 text-center text-xs text-muted">ID da cobrança: <span class="mono">{{ $payment->asaas_payment_id ?? $payment->uuid }}</span></p>
    </div>
</x-layouts.app>
