@php $brl = fn ($c) => \App\Support\Money::brl((int) $c); @endphp
<x-layouts.admin :title="$user->name">
    <a href="{{ route('admin.users.index') }}" class="btn-ghost btn-sm -ml-2"><x-icon name="arrow-left" class="size-4"/>Usuários</a>
    <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
        <div class="space-y-5">
            <section class="card card-pad flex flex-wrap items-center gap-4">
                <x-avatar :user="$user" size="size-14"/>
                <div class="flex-1">
                    <h2 class="text-xl">{{ $user->name }}</h2>
                    <p class="text-sm text-muted">{{ $user->email }} · {{ $user->phone ?? 'sem telefone' }} · {{ $user->city }}</p>
                    <p class="mono text-xs text-muted">ID {{ $user->id }} · doc {{ $user->masked_document ?? '—' }} · Asaas {{ $user->asaasCustomer?->asaas_customer_id ?? '—' }} · LGPD {{ $user->lgpd_consent_at?->format('d/m/Y') ?? '—' }}</p>
                </div>
            </section>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <x-stat label="Partidas" :value="$career['events']"/><x-stat label="Jogos" :value="$career['games']"/><x-stat label="Gols/pontos" :value="$career['scores']"/><x-stat label="Aproveit." :value="$career['win_rate'].'%'"/>
            </div>
            <section class="card">
                <h3 class="border-b border-line px-5 py-3 text-sm">Pagamentos</h3>
                <div class="overflow-x-auto"><table class="table min-w-[560px]"><thead><tr><th>Data</th><th>Descrição</th><th>Valor</th><th>Status</th></tr></thead><tbody>
                    @forelse($payments as $p)
                        <tr><td class="mono text-xs">{{ $p->created_at->format('d/m/Y') }}</td><td><a href="{{ route('admin.finance.show', $p) }}" class="hover:text-primary">{{ $p->description }}</a></td><td class="mono">{{ $brl($p->value_cents) }}</td><td><x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge></td></tr>
                    @empty <tr><td colspan="4" class="py-6 text-center text-muted">Sem pagamentos.</td></tr> @endforelse
                </tbody></table></div>
            </section>
            <section class="card">
                <h3 class="border-b border-line px-5 py-3 text-sm">Partidas organizadas</h3>
                <ul class="divide-y divide-line">
                    @forelse($events as $e)
                        <li class="flex items-center gap-3 px-4 py-2.5 text-sm sm:px-5"><span>{{ $e->sport->emoji }}</span><div class="min-w-0 flex-1"><a href="{{ route('events.show', $e) }}" class="block truncate font-medium hover:text-primary">{{ $e->title }}</a><span class="mono text-xs text-muted">{{ $e->starts_at->format('d/m/Y') }}</span></div><x-badge :color="$e->status->color()" class="shrink-0">{{ $e->status->label() }}</x-badge></li>
                    @empty <li class="px-5 py-6 text-center text-sm text-muted">Nenhuma.</li> @endforelse
                </ul>
            </section>
        </div>
        <aside class="space-y-5">
            <form method="POST" action="{{ route('admin.users.update', $user) }}" class="card card-pad space-y-4" x-data="{ blocked: @js($user->is_blocked) }">
                @csrf @method('PATCH')
                <h3 class="text-base">Permissões e plano</h3>
                <x-field label="Perfil" name="role"><select name="role" class="input">@foreach(\App\Enums\Role::cases() as $r)<option value="{{ $r->value }}" @selected($user->role === $r)>{{ $r->label() }}</option>@endforeach</select></x-field>
                <x-field label="Plano (concessão manual)" name="plan_id"><select name="plan_id" class="input"><option value="">Grátis</option>@foreach($plans as $pl)<option value="{{ $pl->id }}" @selected($user->plan_id === $pl->id)>{{ $pl->name }}</option>@endforeach</select></x-field>
                <x-field label="Plano válido até" name="plan_expires_at" hint="Vazio = sem expiração"><input type="date" name="plan_expires_at" value="{{ $user->plan_expires_at?->format('Y-m-d') }}" class="input"></x-field>
                <label class="flex items-center gap-2 text-sm font-medium"><input type="hidden" name="is_blocked" value="0"><input type="checkbox" name="is_blocked" value="1" x-model="blocked" class="checkbox"> Bloquear acesso</label>
                <x-field label="Motivo do bloqueio" name="blocked_reason" x-show="blocked"><input name="blocked_reason" value="{{ $user->blocked_reason }}" maxlength="255" class="input"></x-field>
                <button class="btn-primary w-full">Salvar</button>
                <p class="text-xs text-muted">Alterações são registradas na auditoria.</p>
            </form>
            <section class="card card-pad">
                <h3 class="text-sm">Assinaturas</h3>
                <ul class="mt-2 space-y-2">
                    @forelse($user->subscriptions as $s)
                        <li class="flex items-center justify-between text-sm"><span>{{ $s->plan->name }} <span class="mono text-xs text-muted">{{ $s->created_at->format('d/m/Y') }}</span></span><x-badge :color="$s->status->color()">{{ $s->status->label() }}</x-badge></li>
                    @empty <li class="text-sm text-muted">Nenhuma.</li> @endforelse
                </ul>
            </section>
            <section class="card card-pad">
                <h3 class="text-sm">Auditoria</h3>
                <ul class="mt-2 space-y-2 text-xs">
                    @forelse($audit as $a)
                        <li><a href="{{ route('admin.audit.show', $a) }}" class="font-semibold text-primary">{{ $a->action }}</a> <span class="mono text-muted">{{ $a->created_at->format('d/m/Y H:i') }}</span></li>
                    @empty <li class="text-muted">Sem registros.</li> @endforelse
                </ul>
            </section>
        </aside>
    </div>
</x-layouts.admin>
