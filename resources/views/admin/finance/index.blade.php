@php $brl = fn ($c) => \App\Support\Money::brl((int) $c); @endphp
<x-layouts.admin title="Financeiro">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @include('admin._period')
        <div class="flex gap-2">
            <form method="POST" action="{{ route('admin.finance.reconcile') }}">@csrf<button class="btn-outline btn-sm"><x-icon name="refresh" class="size-4"/>Conciliar agora</button></form>
            <a href="{{ route('admin.finance.transactions', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}" class="btn-primary btn-sm"><x-icon name="receipt" class="size-4"/>Transações</a>
        </div>
    </div>
    @if($webhookFailures)
        <a href="{{ route('admin.finance.webhooks', ['status' => 'failed']) }}" class="card card-pad flex items-center gap-3 border-red-200 bg-red-50 text-sm text-red-700"><x-icon name="alert" class="size-5"/><b>{{ $webhookFailures }}</b> webhook(s) com falha aguardando reprocessamento.</a>
    @endif
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
        <x-stat label="Recebido (bruto)" :value="$brl($totals['received'])" icon="dollar" tone="green"/>
        <x-stat label="Líquido" :value="$brl($totals['net'])" icon="check" tone="primary"/>
        <x-stat label="Taxas" :value="$brl($totals['fees'])" icon="receipt" tone="deep"/>
        <x-stat label="Pendente" :value="$brl($totals['pending'])" icon="clock" tone="accent"/>
        <x-stat label="Vencido" :value="$brl($totals['overdue'])" icon="alert" tone="red"/>
        <x-stat label="Estornado" :value="$brl($totals['refunded'])" icon="refresh" tone="deep"/>
    </div>
    <div class="grid gap-5 lg:grid-cols-3">
        <section class="card card-pad lg:col-span-2">
            <h2 class="text-base">Faturamento mensal (12 meses)</h2>
            <div class="mt-3 h-72" x-data="chart({ type: 'bar', money: true, data: { labels: @js($byMonth->pluck('m')->map(fn ($m) => \Illuminate\Support\Carbon::parse($m.'-01')->translatedFormat('M/y'))), datasets: [
                { label: 'Recebido', data: @js($byMonth->pluck('total')->map(fn ($v) => $v / 100)), backgroundColor: '#12649E', borderRadius: 6 },
                { label: 'Taxas', data: @js($byMonth->pluck('fees')->map(fn ($v) => $v / 100)), backgroundColor: '#F17A1C', borderRadius: 6 } ] } })"><canvas x-ref="canvas"></canvas></div>
        </section>
        <section class="card card-pad space-y-4">
            <div>
                <h2 class="text-base">Por status</h2>
                <ul class="mt-2 space-y-1.5">
                    @foreach($statuses as $s)
                        @php $row = $byStatus[$s->value] ?? null; @endphp
                        <li class="flex items-center justify-between text-sm"><a href="{{ route('admin.finance.transactions', ['status' => $s->value, 'from' => $from->toDateString(), 'to' => $to->toDateString()]) }}"><x-badge :color="$s->color()">{{ $s->label() }}</x-badge></a><span class="mono">{{ $row->c ?? 0 }} · {{ $brl($row->total ?? 0) }}</span></li>
                    @endforeach
                </ul>
            </div>
            <div>
                <h2 class="text-base">Recebido por forma</h2>
                <ul class="mt-2 space-y-1.5">
                    @forelse($byType as $t)
                        <li class="flex justify-between text-sm"><span>{{ \App\Services\Asaas\AsaasBillingService::BILLING_TYPES[$t->billing_type] ?? $t->billing_type }}</span><span class="mono">{{ $t->c }} · {{ $brl($t->total) }}</span></li>
                    @empty <li class="text-sm text-muted">Sem recebimentos.</li> @endforelse
                </ul>
            </div>
        </section>
    </div>
</x-layouts.admin>
