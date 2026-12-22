<x-layouts.app title="Planos">
    <div class="mx-auto max-w-6xl">
        <div class="text-center">
            <p class="mono text-xs uppercase tracking-wider text-accent">Planos</p>
            <h1 class="mt-2 text-3xl sm:text-4xl">Jogue de graça. Organize como profissional.</h1>
            <p class="mx-auto mt-2 max-w-xl text-muted">Encontrar e participar de partidas é sempre grátis. Os planos liberam recursos para quem organiza.</p>
        </div>
        @unless($paymentsEnabled)
            <p class="mx-auto mt-6 max-w-xl rounded-xl bg-accent-50 p-3 text-center text-sm text-accent-600">Pagamentos temporariamente indisponíveis. Volte em breve!</p>
        @endunless
        <div @class(['mx-auto mt-10 grid gap-4 md:grid-cols-2', 'max-w-3xl' => $plans->count() <= 2, 'max-w-5xl xl:grid-cols-3' => $plans->count() === 3, 'xl:grid-cols-4' => $plans->count() >= 4])>
            @foreach($plans as $plan)
                <div @class(['card relative flex flex-col p-6 animate-fade-up', 'ring-2 ring-accent' => $plan->highlight])>
                    @if($plan->highlight)<span class="badge absolute -top-3 left-6 bg-accent text-white">Mais popular</span>@endif
                    <h2 class="text-lg">{{ $plan->name }}</h2>
                    <p class="mt-1 min-h-10 text-sm text-muted">{{ $plan->description }}</p>
                    <p class="mono mt-4 whitespace-nowrap text-2xl font-semibold xl:text-[1.7rem]">{{ $plan->priceLabel() }}</p>
                    @if($plan->kind === 'one_time')<p class="text-xs text-muted">pagamento único · {{ $plan->duration_days }} dias</p>@endif
                    <ul class="mt-5 flex-1 space-y-2 text-sm">
                        @foreach(\App\Models\Plan::LIMITS as $k => $l)
                            <li class="flex gap-2"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600"/><span><b class="mono">{{ $plan->limit($k) ?: '∞' }}</b> {{ mb_strtolower($l) }}</span></li>
                        @endforeach
                        @foreach(\App\Models\Plan::FEATURES as $k => $l)
                            <li @class(['flex gap-2', 'text-muted/50 line-through' => ! $plan->hasFeature($k)])><x-icon :name="$plan->hasFeature($k) ? 'check' : 'x'" @class(['mt-0.5 size-4 shrink-0', 'text-emerald-600' => $plan->hasFeature($k)])/>{{ $l }}</li>
                        @endforeach
                    </ul>
                    <div class="mt-6">
                        @if($plan->isFree())
                            <a href="{{ auth()->check() ? route('dashboard') : route('register') }}" class="btn-outline w-full">{{ auth()->check() ? 'Seu plano base' : 'Começar grátis' }}</a>
                        @elseif(auth()->check() && $currentPlan?->id === $plan->id)
                            <a href="{{ route('billing.index') }}" class="btn-outline w-full">Plano atual</a>
                        @else
                            <a href="{{ auth()->check() ? route('billing.index').'#plano-'.$plan->slug : route('register') }}" @class(['w-full', 'btn-accent' => $plan->highlight, 'btn-primary' => ! $plan->highlight])>Assinar {{ $plan->name }}</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <p class="mt-8 text-center text-xs text-muted">Pagamentos processados com segurança pelo Asaas (Pix, boleto e cartão). Cancele quando quiser.</p>
    </div>
</x-layouts.app>
