<x-layouts.admin title="Usuários">
    <form method="GET" class="card card-pad grid gap-3 sm:grid-cols-[1fr_auto_auto_auto]">
        <input name="q" value="{{ $f['q'] ?? '' }}" placeholder="Nome, e-mail ou CPF/CNPJ" class="input">
        <select name="role" class="input"><option value="">Todos os perfis</option>@foreach(\App\Enums\Role::cases() as $r)<option value="{{ $r->value }}" @selected(($f['role'] ?? '') === $r->value)>{{ $r->label() }}</option>@endforeach</select>
        <select name="status" class="input"><option value="">Ativos</option><option value="blocked" @selected(($f['status'] ?? '') === 'blocked')>Bloqueados</option><option value="deleted" @selected(($f['status'] ?? '') === 'deleted')>Excluídos</option></select>
        <button class="btn-primary"><x-icon name="search" class="size-4"/>Buscar</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="table min-w-[760px]">
            <thead><tr><th>Usuário</th><th>Perfil</th><th>Plano</th><th>Cadastro</th><th>Último acesso</th><th>Status</th></tr></thead>
            <tbody>
                @forelse($users as $u)
                    <tr>
                        <td><a href="{{ $u->trashed() ? '#' : route('admin.users.show', $u) }}" class="flex items-center gap-3"><x-avatar :user="$u" size="size-8"/><span><span class="block font-medium hover:text-primary">{{ $u->name }}</span><span class="block text-xs text-muted">{{ $u->email }}</span></span></a></td>
                        <td><x-badge :color="$u->isSuperadmin() ? 'deep' : ($u->isOrganizer() ? 'blue' : 'gray')">{{ $u->role->label() }}</x-badge></td>
                        <td class="text-sm">{{ $u->plan?->name ?? 'Grátis' }}</td>
                        <td class="mono text-xs">{{ $u->created_at->format('d/m/Y') }}</td>
                        <td class="mono text-xs">{{ $u->last_login_at?->diffForHumans() ?? '—' }}</td>
                        <td>@if($u->trashed())<x-badge>Excluído</x-badge>@elseif($u->is_blocked)<x-badge color="red">Bloqueado</x-badge>@else<x-badge color="green">Ativo</x-badge>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-muted">Nenhum usuário encontrado.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $users->links() }}</div>
    </div>
</x-layouts.admin>
