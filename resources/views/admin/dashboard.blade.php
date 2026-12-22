@php $brl = fn ($c) => \App\Support\Money::brl((int) $c); @endphp
<x-layouts.admin title="Visão geral">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted">Período: <span class="mono">{{ $from->format('d/m/Y') }} – {{ $to->format('d/m/Y') }}</span></p>
        @include('admin._period')
    </div>

    @unless($asaasConfigured)
        <div class="card card-pad flex flex-wrap items-center gap-3 border-accent/40 bg-accent-50">
            <x-icon name="alert" class="size-5 text-accent"/>
            <p class="flex-1 text-sm"><b>Integração Asaas não configurada.</b> Cadastre a chave de API para habilitar cobranças.</p>
            <a href="{{ route('admin.settings.asaas') }}" class="btn-accent btn-sm">Configurar</a>
        </div>
    @else
        <p class="text-xs text-muted">Asaas: <x-badge :color="$asaasEnv === 'production' ? 'green' : 'orange'">{{ $asaasEnv === 'production' ? 'Produção' : 'Sandbox' }}</x-badge></p>
    @endunless

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Faturamento" :value="$brl($kpis['revenue'])" icon="dollar" tone="green" :hint="'Líquido '.$brl($kpis['net'])"/>
        <x-stat label="MRR" :value="$brl($kpis['mrr'])" icon="refresh" :hint="$kpis['subs_active'].' assinaturas ativas'"/>
        <x-stat label="Pendente" :value="$brl($kpis['pending'])" icon="clock" tone="accent" :hint="'Vencido '.$brl($kpis['overdue'])"/>
        <x-stat label="Taxas Asaas" :value="$brl($kpis['fees'])" icon="receipt" tone="deep" :hint="'Estornos '.$brl($kpis['refunded'])"/>
        <x-stat label="Usuários" :value="number_format($kpis['users'], 0, ',', '.')" icon="users" :hint="'+'.$kpis['new_users'].' no período'"/>
        <x-stat label="Organizadores" :value="$kpis['organizers']" icon="flag" tone="deep"/>
        <x-stat label="Partidas ativas" :value="$kpis['events_active']" icon="calendar" tone="accent" :hint="$kpis['events_period'].' criadas · '.$kpis['events_finished'].' finalizadas'"/>
        <x-stat label="Inadimplentes" :value="$kpis['subs_overdue']" icon="alert" tone="red" :hint="$kpis['subs_cancelled'].' cancelamentos no período'"/>
        <a href="{{ route('admin.feedback.index') }}"><x-stat label="NPS organizadores" :value="$kpis['nps'] ?? '—'" icon="heart" tone="green" :hint="$kpis['nps_count'].' respostas no período'"/></a>
        <a href="{{ route('admin.feedback.index', ['role' => 'player']) }}"><x-stat label="Avaliação dos jogadores" :value="$kpis['stars_count'] ? '★ '.number_format($kpis['stars'], 1, ',', '') : '—'" icon="star" tone="accent" :hint="$kpis['stars_count'].' avaliações no período'"/></a>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <section class="card card-pad lg:col-span-2">
            <h2 class="text-base">Faturamento diário</h2>
            <div class="mt-3 h-72" x-data="chart({ type: 'line', money: true, data: { labels: @js($chart['labels']), datasets: [
                { label: 'Bruto', data: @js($chart['gross']), borderColor: '#12649E', backgroundColor: 'rgba(18,100,158,.08)', fill: true, tension: .35, pointRadius: 0 },
                { label: 'Líquido', data: @js($chart['net']), borderColor: '#F17A1C', backgroundColor: 'transparent', tension: .35, pointRadius: 0, borderDash: [4, 4] } ] } })">
                <canvas x-ref="canvas"></canvas>
            </div>
        </section>
        <section class="card card-pad">
            <h2 class="text-base">Assinaturas ativas por plano</h2>
            @if($byPlan->isEmpty())
                <x-empty icon="star" title="Sem assinaturas" class="py-6"/>
            @else
                <div class="mt-3 h-56" x-data="chart({ type: 'doughnut', data: { labels: @js($byPlan->keys()), datasets: [{ data: @js($byPlan->values()), backgroundColor: ['#12649E', '#F17A1C', '#0B2D47', '#16A34A', '#7C3AED'], borderWidth: 0 }] }, options: { cutout: '68%' } })"><canvas x-ref="canvas"></canvas></div>
            @endif
            <h3 class="mt-5 text-sm">Partidas por esporte</h3>
            <ul class="mt-2 space-y-1.5">
                @foreach($bySport as $name => $c)
                    <li class="flex justify-between text-sm"><span>{{ $name }}</span><span class="mono font-semibold">{{ $c }}</span></li>
                @endforeach
            </ul>
        </section>
    </div>

    <section class="card">
        <div class="flex items-center justify-between border-b border-line px-5 py-4"><h2 class="text-base">Últimas transações</h2><a href="{{ route('admin.finance.transactions') }}" class="text-xs font-semibold text-primary">Ver todas →</a></div>
        <div class="overflow-x-auto">
            <table class="table min-w-[640px]">
                <thead><tr><th>Data</th><th>Usuário</th><th>Forma</th><th>Valor</th><th>Status</th></tr></thead>
                <tbody>
                    @forelse($recentPayments as $p)
                        <tr class="cursor-pointer" x-data @click="window.location = @js(route('admin.finance.show', $p))">
                            <td class="mono text-xs">{{ $p->created_at->format('d/m H:i') }}</td>
                            <td><p class="font-medium">{{ $p->user?->name ?? $p->payer_name ?? '—' }}</p><p class="text-xs text-muted">{{ $p->user?->email }}</p></td>
                            <td class="text-xs">{{ $p->billing_type }}</td>
                            <td class="mono">{{ $brl($p->value_cents) }}</td>
                            <td><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="py-8 text-center text-muted">Nenhuma transação.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</x-layouts.admin>
