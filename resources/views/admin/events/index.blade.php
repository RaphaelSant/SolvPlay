<x-layouts.admin title="Partidas">
    <form method="GET" class="card card-pad grid gap-3 sm:grid-cols-[1fr_auto_auto_auto]">
        <input name="q" value="{{ $f['q'] ?? '' }}" placeholder="Título ou organizador" class="input">
        <select name="sport" class="input"><option value="">Esportes</option>@foreach($sports as $s)<option value="{{ $s->id }}" @selected(($f['sport'] ?? '') == $s->id)>{{ $s->emoji }} {{ $s->name }}</option>@endforeach</select>
        <select name="status" class="input"><option value="">Status</option>@foreach(\App\Enums\EventStatus::cases() as $s)<option value="{{ $s->value }}" @selected(($f['status'] ?? '') === $s->value)>{{ $s->label() }}</option>@endforeach</select>
        <button class="btn-primary"><x-icon name="search" class="size-4"/>Filtrar</button>
    </form>
    <div class="card overflow-x-auto">
        <table class="table min-w-[860px]">
            <thead><tr><th>Partida</th><th>Organizador</th><th>Data</th><th>Ocupação</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($events as $e)
                    <tr>
                        <td><span class="mr-1">{{ $e->sport->emoji }}</span><a href="{{ route('events.show', $e) }}" target="_blank" class="font-medium hover:text-primary">{{ $e->title }}</a><p class="text-xs text-muted">{{ $e->venue->name }} · {{ $e->venue->city }}</p></td>
                        <td class="text-sm"><a href="{{ route('admin.users.show', $e->organizer_id) }}" class="hover:text-primary">{{ $e->organizer?->name }}</a></td>
                        <td class="mono text-xs">{{ $e->starts_at->format('d/m/Y H:i') }}</td>
                        <td class="mono text-xs">{{ $e->occupiedSlots() }}/{{ $e->max_participants }}</td>
                        <td><x-badge :color="$e->status->color()">{{ $e->status->label() }}</x-badge></td>
                        <td class="text-right">
                            @if(! in_array($e->status->value, ['finished', 'cancelled']))
                                <form method="POST" action="{{ route('admin.events.cancel', $e) }}" class="flex justify-end gap-1" x-data x-confirm="'Cancelar esta partida pela moderação?'">@csrf
                                    <input name="reason" required maxlength="255" placeholder="Motivo" class="input w-32 py-1 text-xs"><button class="btn-ghost btn-sm text-red-600">Cancelar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="py-8 text-center text-muted">Nenhuma partida.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $events->links() }}</div>
    </div>
</x-layouts.admin>
