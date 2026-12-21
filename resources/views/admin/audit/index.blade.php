<x-layouts.admin title="Auditoria">
    <form method="GET" class="card card-pad grid gap-3 sm:grid-cols-[1fr_1fr_auto_auto_auto]">
        <select name="action" class="input"><option value="">Todas as ações</option>@foreach($actions as $a)<option value="{{ $a }}" @selected(($f['action'] ?? '') === $a)>{{ $a }}</option>@endforeach</select>
        <input name="actor" value="{{ $f['actor'] ?? '' }}" placeholder="Autor (nome/e-mail)" class="input">
        <input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="input">
        <input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="input">
        <button class="btn-primary"><x-icon name="search" class="size-4"/>Filtrar</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="table min-w-[760px]">
            <thead><tr><th>Data</th><th>Autor</th><th>Ação</th><th>Alvo</th><th>IP</th><th></th></tr></thead>
            <tbody>
                @forelse($logs as $l)
                    <tr>
                        <td class="mono text-xs">{{ $l->created_at->format('d/m/Y H:i:s') }}</td>
                        <td class="text-sm">{{ $l->actor?->name ?? 'Sistema' }}<p class="text-[11px] text-muted">{{ $l->actor_role }}</p></td>
                        <td class="mono text-xs font-semibold">{{ $l->action }}</td>
                        <td class="mono text-xs text-muted">{{ $l->subject_type ? class_basename($l->subject_type).' #'.$l->subject_id : '—' }}</td>
                        <td class="mono text-xs text-muted">{{ $l->ip }}</td>
                        <td class="text-right"><a href="{{ route('admin.audit.show', $l) }}" class="btn-ghost btn-sm">Ver</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-10 text-center text-muted">Nenhum registro.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $logs->links() }}</div>
    </div>
</x-layouts.admin>
