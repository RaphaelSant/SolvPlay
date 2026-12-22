<x-layouts.app title="Assinatura">
    <div class="mx-auto max-w-4xl space-y-5">
        <h1 class="text-2xl">Assinatura e pagamentos</h1>

        <section class="card card-pad">
            <div class="flex flex-wrap items-center gap-4">
                <span class="grid size-12 place-items-center rounded-2xl bg-primary-50 text-primary"><x-icon name="star" class="size-6"/></span>
                <div class="flex-1">
                    <p class="kpi-label">Plano atual</p>
                    <p class="text-xl font-semibold">{{ $currentPlan->name }}</p>
                    @if($user->plan_expires_at && ! $currentPlan->isFree())<p class="text-xs text-muted">Benefícios válidos até <span class="mono">{{ $user->plan_expires_at->format('d/m/Y') }}</span></p>@endif
                </div>
                @if($subscription)
                    <div class="text-right">
                        <x-badge :color="$subscription->status->color()">{{ $subscription->status->label() }}</x-badge>
                        <p class="mt-1 text-xs text-muted">{{ $subscription->plan->name }} · {{ \App\Support\Money::brl($subscription->value_cents) }}/{{ $subscription->cycle === 'YEARLY' ? 'ano' : 'mês' }}</p>
                        @if($subscription->next_due_date && in_array($subscription->status->value, ['active', 'overdue', 'pending']))<p class="mono text-xs text-muted">Próx. venc.: {{ $subscription->next_due_date->format('d/m/Y') }}</p>@endif
                    </div>
                @endif
            </div>
            @if($subscription && in_array($subscription->status->value, ['active', 'pending', 'overdue']))
                <form method="POST" action="{{ route('billing.cancel') }}" class="mt-4 border-t border-line pt-4 text-right" x-data x-confirm="'Cancelar a assinatura? Os benefícios seguem até o fim do período pago.'">@csrf
                    <button class="btn-ghost btn-sm text-red-600 hover:bg-red-50">Cancelar assinatura</button>
                </form>
            @endif
            @if($subscription?->status->value === 'overdue')
                <p class="mt-3 rounded-xl bg-red-50 p-3 text-sm text-red-700">Há uma cobrança vencida. Regularize para não perder os benefícios.</p>
            @endif
        </section>

        <section>
            <h2 class="mb-3 text-lg">Contratar ou trocar de plano</h2>
            <div @class(['grid gap-3', 'md:grid-cols-3' => $plans->reject->isFree()->count() > 1, 'max-w-md' => $plans->reject->isFree()->count() <= 1])>
                @foreach($plans->reject->isFree() as $plan)
                    <form id="plano-{{ $plan->slug }}" method="POST" action="{{ route('billing.checkout', $plan) }}" @class(['card card-pad flex flex-col gap-3', 'ring-2 ring-accent' => $plan->highlight]) x-data="{ type: 'PIX' }">
                        @csrf
                        <div><p class="font-semibold">{{ $plan->name }}</p><p class="mono text-xl font-semibold text-primary">{{ $plan->priceLabel() }}</p><p class="text-xs text-muted">{{ $plan->description }}</p></div>
                        <div class="grid grid-cols-3 gap-1.5">
                            @foreach(\App\Services\Asaas\AsaasBillingService::BILLING_TYPES as $k => $l)
                                <label class="chip justify-center px-1 py-1 text-[11px]" :class="type === '{{ $k }}' && 'chip-on'"><input type="radio" name="billing_type" value="{{ $k }}" x-model="type" class="sr-only">{{ $k === 'CREDIT_CARD' ? 'Cartão' : $l }}</label>
                            @endforeach
                        </div>
                        @unless($user->cpf_cnpj)
                            <input name="cpf_cnpj" required placeholder="CPF ou CNPJ do pagador" inputmode="numeric" value="{{ old('cpf_cnpj') }}" class="input @error('cpf_cnpj') input-error @enderror">
                        @endunless
                        <button class="btn-primary mt-auto w-full" @disabled($currentPlan->id === $plan->id && $subscription?->status->value === 'active')>{{ $currentPlan->id === $plan->id ? 'Plano atual' : 'Contratar' }}</button>
                    </form>
                @endforeach
            </div>
            @error('cpf_cnpj')<p class="error mt-2">{{ $message }}</p>@enderror
            <p class="mt-2 text-xs text-muted"><x-icon name="lock" class="inline size-3"/> Seu CPF/CNPJ é usado apenas para emitir a cobrança e fica criptografado. Dados de cartão são digitados diretamente no ambiente seguro do Asaas.
                @if($user->cpf_cnpj) Documento cadastrado: <span class="mono">{{ $user->masked_document }}</span>.@endif</p>
        </section>

        <section class="card">
            <h2 class="border-b border-line px-5 py-4 text-base">Histórico de cobranças</h2>
            <div class="overflow-x-auto">
                <table class="table min-w-[560px]">
                    <thead><tr><th>Descrição</th><th>Vencimento</th><th>Valor</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @forelse($payments as $p)
                            <tr>
                                <td><p class="font-medium">{{ $p->plan?->name ?? $p->description }}</p><p class="text-xs text-muted">{{ \App\Services\Asaas\AsaasBillingService::BILLING_TYPES[$p->billing_type] ?? $p->billing_type }}</p></td>
                                <td class="mono text-xs">{{ $p->due_date->format('d/m/Y') }}</td>
                                <td class="mono">{{ \App\Support\Money::brl($p->value_cents) }}</td>
                                <td><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge></td>
                                <td class="text-right"><a href="{{ route('billing.payment', $p) }}" class="btn-ghost btn-sm">{{ in_array($p->status->value, ['pending', 'overdue']) ? 'Pagar' : 'Detalhes' }}</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="py-8 text-center text-sm text-muted">Nenhuma cobrança ainda.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 pb-4">{{ $payments->links() }}</div>
        </section>
    </div>
</x-layouts.app>
