@php $brl = fn ($c) => \App\Support\Money::brl((int) $c); @endphp
<x-layouts.admin title="Transações">
    <form method="GET" class="card card-pad grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <input name="q" value="{{ $f['q'] ?? '' }}" placeholder="Nome ou e-mail do usuário" class="input">
        <input name="document" value="{{ $f['document'] ?? '' }}" placeholder="CPF/CNPJ" inputmode="numeric" class="input mono">
        <input name="charge" value="{{ $f['charge'] ?? '' }}" placeholder="ID da cobrança (pay_...)" class="input mono">
        <select name="status" class="input"><option value="">Todos os status</option>@foreach($statuses as $s)<option value="{{ $s->value }}" @selected(($f['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach</select>
        <select name="billing_type" class="input"><option value="">Todas as formas</option>@foreach(\App\Services\Asaas\AsaasBillingService::BILLING_TYPES as $k => $l)<option value="{{ $k }}" @selected(($f['billing_type'] ?? '') === $k)>{{ $l }}</option>@endforeach</select>
        <select name="plan" class="input"><option value="">Todos os planos</option>@foreach($plans as $p)<option value="{{ $p->id }}" @selected(($f['plan'] ?? '') == $p->id)>{{ $p->name }}</option>@endforeach</select>
        <div class="grid grid-cols-2 gap-2"><input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="input" aria-label="De"><input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="input" aria-label="Até"></div>
        <div class="flex gap-2"><button class="btn-primary flex-1"><x-icon name="search" class="size-4"/>Buscar</button><a href="{{ route('admin.finance.transactions') }}" class="btn-ghost">Limpar</a></div>
    </form>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-muted"><b class="mono text-ink">{{ $sum->c }}</b> transações · total <b class="mono text-ink">{{ $brl($sum->total) }}</b> · líquido <b class="mono text-ink">{{ $brl($sum->net) }}</b> · taxas <b class="mono text-ink">{{ $brl($sum->fees) }}</b></p>
        <div class="flex gap-2">
            <a href="{{ route('admin.finance.export', request()->query() + ['format' => 'csv']) }}" class="btn-outline btn-sm"><x-icon name="download" class="size-4"/>CSV</a>
            <a href="{{ route('admin.finance.export', request()->query() + ['format' => 'xls']) }}" class="btn-outline btn-sm"><x-icon name="download" class="size-4"/>Excel</a>
        </div>
    </div>

    <div class="card overflow-x-auto">
        <table class="table min-w-[920px]">
            <thead><tr><th>Criada</th><th>Usuário</th><th>Plano</th><th>Forma</th><th>Vencimento</th><th class="text-right">Valor</th><th class="text-right">Taxa</th><th>Status</th><th>ID Asaas</th></tr></thead>
            <tbody>
                @forelse($payments as $p)
                    <tr class="cursor-pointer" x-data @click="window.location = @js(route('admin.finance.show', $p))">
                        <td class="mono text-xs">{{ $p->created_at->format('d/m/Y H:i') }}</td>
                        <td><p class="font-medium">{{ $p->user?->name ?? $p->payer_name ?? '—' }}</p><p class="text-xs text-muted">{{ $p->user?->email }}</p></td>
                        <td class="text-sm">{{ $p->plan?->name ?? '—' }}</td>
                        <td class="text-xs">{{ $p->billing_type }}</td>
                        <td class="mono text-xs">{{ $p->due_date?->format('d/m/Y') }}</td>
                        <td class="mono text-right">{{ $brl($p->value_cents) }}</td>
                        <td class="mono text-right text-xs text-muted">{{ $p->fee_cents !== null ? $brl($p->fee_cents) : '—' }}</td>
                        <td><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge> @if($p->environment === 'sandbox')<span class="badge bg-slate-100 text-muted">sandbox</span>@endif</td>
                        <td class="mono text-[11px] text-muted">{{ $p->asaas_payment_id ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="py-10 text-center text-muted">Nenhuma transação encontrada.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $payments->links() }}</div>
    </div>
</x-layouts.admin>
