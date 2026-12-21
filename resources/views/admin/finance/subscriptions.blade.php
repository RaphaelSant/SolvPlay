<x-layouts.admin title="Assinaturas">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach(\App\Enums\SubscriptionStatus::cases() as $s)
            <a href="{{ route('admin.finance.subscriptions', ['status' => $s->value]) }}" @class(['card card-pad transition hover:shadow-(--shadow-float)', 'ring-2 ring-primary' => ($f['status'] ?? '') === $s->value])><p class="kpi-label">{{ $s->label() }}</p><p class="kpi-value mt-1">{{ $counts[$s->value] ?? 0 }}</p></a>
        @endforeach
    </div>
    <form method="GET" class="card card-pad grid gap-3 sm:grid-cols-[1fr_auto_auto]">
        <input type="hidden" name="status" value="{{ $f['status'] ?? '' }}">
        <input name="q" value="{{ $f['q'] ?? '' }}" placeholder="Usuário ou ID da assinatura (sub_...)" class="input">
        <select name="plan" class="input"><option value="">Todos os planos</option>@foreach($plans as $p)<option value="{{ $p->id }}" @selected(($f['plan'] ?? '') == $p->id)>{{ $p->name }}</option>@endforeach</select>
        <button class="btn-primary"><x-icon name="search" class="size-4"/>Buscar</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="table min-w-[860px]">
            <thead><tr><th>Usuário</th><th>Plano</th><th>Valor</th><th>Forma</th><th>Próx. venc.</th><th>Status</th><th>ID Asaas</th><th></th></tr></thead>
            <tbody>
                @forelse($subs as $s)
                    <tr>
                        <td><a href="{{ route('admin.users.show', $s->user_id) }}" class="font-medium hover:text-primary">{{ $s->user?->name }}</a><p class="text-xs text-muted">{{ $s->user?->email }}</p></td>
                        <td>{{ $s->plan?->name }}</td>
                        <td class="mono">{{ \App\Support\Money::brl($s->value_cents) }}<span class="text-xs text-muted">/{{ $s->cycle === 'YEARLY' ? 'ano' : 'mês' }}</span></td>
                        <td class="text-xs">{{ $s->billing_type }}</td>
                        <td class="mono text-xs">{{ $s->next_due_date?->format('d/m/Y') ?? '—' }}</td>
                        <td><x-badge :color="$s->status->color()">{{ $s->status->label() }}</x-badge>@if($s->cancelled_at)<p class="mono text-[10px] text-muted">{{ $s->cancelled_at->format('d/m/Y') }}</p>@endif</td>
                        <td class="mono text-[11px] text-muted">{{ $s->asaas_subscription_id ?? '—' }}</td>
                        <td class="text-right">
                            @if(in_array($s->status->value, ['active', 'pending', 'overdue']))
                                <form method="POST" action="{{ route('admin.finance.subscriptions.cancel', $s) }}" x-data x-confirm="'Cancelar esta assinatura no Asaas?'">@csrf<button class="btn-ghost btn-sm text-red-600">Cancelar</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="py-10 text-center text-muted">Nenhuma assinatura.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $subs->links() }}</div>
    </div>
</x-layouts.admin>
