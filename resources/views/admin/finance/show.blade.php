@php $brl = fn ($c) => $c === null ? '—' : \App\Support\Money::brl((int) $c); @endphp
<x-layouts.admin title="Detalhes da transação">
    <a href="{{ route('admin.finance.transactions') }}" class="btn-ghost btn-sm -ml-2"><x-icon name="arrow-left" class="size-4"/>Transações</a>
    <div class="grid gap-5 lg:grid-cols-[1.3fr_1fr]">
        <div class="space-y-5">
            <section class="card overflow-hidden">
                <div class="flex flex-wrap items-center gap-4 bg-deep p-5 text-white">
                    <div class="flex-1"><p class="mono text-xs text-white/60">{{ $payment->asaas_payment_id ?? 'sem id Asaas' }}</p><p class="mono text-3xl font-semibold">{{ $brl($payment->value_cents) }}</p><p class="text-sm text-white/70">{{ $payment->description }}</p></div>
                    <x-badge :color="$payment->status->color()" class="text-xs">{{ $payment->status->label() }}</x-badge>
                </div>
                <dl class="grid grid-cols-2 gap-px bg-line text-sm sm:grid-cols-3">
                    @foreach([
                        'Valor líquido' => $brl($payment->net_value_cents), 'Taxa' => $brl($payment->fee_cents), 'Forma' => $payment->billing_type,
                        'Vencimento' => $payment->due_date?->format('d/m/Y'), 'Pago em' => $payment->paid_at?->format('d/m/Y H:i') ?? '—', 'Estornado em' => $payment->refunded_at?->format('d/m/Y H:i') ?? '—',
                        'Status Asaas' => $payment->asaas_status ?? '—', 'Ambiente' => $payment->environment, 'Última sincronização' => $payment->last_synced_at?->format('d/m/Y H:i') ?? '—',
                        'ID local' => $payment->uuid, 'Cliente Asaas' => $payment->asaas_customer_id ?? '—', 'Chave de idempotência' => $payment->idempotency_key,
                    ] as $k => $v)
                        <div class="bg-white p-3.5"><dt class="kpi-label text-[10px]">{{ $k }}</dt><dd class="mono mt-0.5 break-all text-xs font-medium">{{ $v }}</dd></div>
                    @endforeach
                </dl>
                <div class="flex flex-wrap gap-2 p-4">
                    <form method="POST" action="{{ route('admin.finance.sync', $payment) }}">@csrf<button class="btn-outline btn-sm" @disabled(! $payment->asaas_payment_id)><x-icon name="refresh" class="size-4"/>Sincronizar com Asaas</button></form>
                    @if($payment->invoice_url)<a href="{{ $payment->invoice_url }}" target="_blank" rel="noopener" class="btn-ghost btn-sm"><x-icon name="external" class="size-4"/>Fatura</a>@endif
                </div>
            </section>

            <section class="card">
                <h3 class="border-b border-line px-5 py-3 text-sm">Linha do tempo (webhooks)</h3>
                <ol class="space-y-0 p-5">
                    <li class="relative border-l-2 border-line pb-4 pl-5"><span class="absolute -left-[7px] top-1 size-3 rounded-full bg-primary"></span><p class="text-sm font-semibold">Cobrança criada</p><p class="mono text-xs text-muted">{{ $payment->created_at->format('d/m/Y H:i:s') }}</p></li>
                    @foreach($webhooks as $w)
                        <li class="relative border-l-2 border-line pb-4 pl-5" x-data="{ open: false }">
                            <span @class(['absolute -left-[7px] top-1 size-3 rounded-full', 'bg-emerald-500' => $w->status === 'processed', 'bg-red-500' => $w->status === 'failed', 'bg-slate-300' => ! in_array($w->status, ['processed', 'failed'])])></span>
                            <p class="text-sm font-semibold">{{ $w->event }} <span class="badge bg-slate-100 text-muted">{{ $w->status }}</span></p>
                            <p class="mono text-xs text-muted">{{ $w->created_at->format('d/m/Y H:i:s') }} · {{ $w->external_id }}</p>
                            @if($w->error)<p class="text-xs text-red-600">{{ $w->error }}</p>@endif
                            <button type="button" @click="open = !open" class="text-xs font-semibold text-primary">Payload</button>
                            <pre x-show="open" x-cloak class="mono mt-2 max-h-72 overflow-auto rounded-xl bg-deep p-3 text-[11px] text-white/90">{{ json_encode($w->payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                        </li>
                    @endforeach
                    @if($webhooks->isEmpty())<li class="pl-5 text-sm text-muted">Nenhum webhook recebido para esta cobrança.</li>@endif
                </ol>
            </section>
        </div>
        <aside class="space-y-5">
            <section class="card card-pad">
                <h3 class="text-sm">Pagador</h3>
                @if($payment->user)
                    <a href="{{ route('admin.users.show', $payment->user) }}" class="mt-3 flex items-center gap-3"><x-avatar :user="$payment->user"/><span><span class="block font-medium hover:text-primary">{{ $payment->user->name }}</span><span class="block text-xs text-muted">{{ $payment->user->email }}</span></span></a>
                    <p class="mono mt-2 text-xs text-muted">Documento: {{ $payment->user->masked_document ?? '—' }}</p>
                @else
                    <p class="mt-2 text-sm text-muted">{{ $payment->payer_name ?? 'Usuário removido' }}</p>
                @endif
            </section>
            <section class="card card-pad">
                <h3 class="text-sm">Plano / assinatura</h3>
                <p class="mt-2 text-sm">{{ $payment->plan?->name ?? $payment->subscription?->plan?->name ?? '—' }}</p>
                @if($payment->subscription)
                    <p class="mono text-xs text-muted">{{ $payment->subscription->asaas_subscription_id }} · {{ $payment->subscription->status->label() }}</p>
                @endif
            </section>
            <section class="card card-pad">
                <h3 class="text-sm">Ações administrativas</h3>
                <ul class="mt-2 space-y-1.5 text-xs">
                    @forelse($audit as $a)
                        <li><b>{{ $a->action }}</b> por {{ $a->actor?->name ?? 'sistema' }} <span class="mono text-muted">{{ $a->created_at->format('d/m H:i') }}</span></li>
                    @empty <li class="text-muted">Nenhuma.</li> @endforelse
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.admin>
