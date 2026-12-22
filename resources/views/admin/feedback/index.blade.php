<x-layouts.admin title="Feedback">
    @include('admin._period')

    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="card card-pad">
            <p class="kpi-label">NPS dos organizadores</p>
            <p @class(['kpi-value mt-1', 'text-emerald-600' => ($nps ?? 0) >= 50, 'text-amber-600' => $nps !== null && $nps < 50 && $nps >= 0, 'text-red-600' => ($nps ?? 0) < 0])>{{ $nps ?? '—' }}</p>
            <p class="mt-1 text-xs text-muted">{{ $orgCount }} respostas</p>
        </div>
        <div class="card card-pad">
            <p class="kpi-label">Promotores / detratores</p>
            <p class="kpi-value mt-1"><span class="text-emerald-600">{{ $promoters }}</span> <span class="text-muted">/</span> <span class="text-red-600">{{ $detractors }}</span></p>
            <p class="mt-1 text-xs text-muted">notas 9–10 / 0–6</p>
        </div>
        <div class="card card-pad">
            <p class="kpi-label">Avaliação dos jogadores</p>
            <p class="kpi-value mt-1">{{ $starsCount ? '★ '.number_format($starsAvg, 1, ',', '') : '—' }}</p>
            <p class="mt-1 text-xs text-muted">{{ $starsCount }} avaliações</p>
        </div>
        <div class="card card-pad">
            <p class="kpi-label">Mais citado</p>
            @php($top = $tags->first())
            <p class="kpi-value mt-1 text-lg">{{ $top && $top['count'] ? $top['label'] : '—' }}</p>
            <p class="mt-1 text-xs text-muted">{{ $top['count'] ?? 0 }} menções</p>
        </div>
    </div>

    <div class="card card-pad">
        <h2 class="font-display font-bold">O que os organizadores marcaram</h2>
        <div class="mt-3 flex flex-wrap gap-2">
            @foreach($tags as $t)
                <span @class(['rounded-full px-3 py-1 text-sm', 'bg-emerald-50 text-emerald-700' => $t['helped'], 'bg-red-50 text-red-700' => ! $t['helped']])>{{ $t['helped'] ? '👍' : '👎' }} {{ $t['label'] }} <b class="mono">{{ $t['count'] }}</b></span>
            @endforeach
        </div>
    </div>

    <div class="card overflow-x-auto">
        <div class="flex gap-1 p-3">
            @foreach([null => 'Todos', 'organizer' => 'Organizadores', 'player' => 'Jogadores'] as $k => $l)
                <a href="{{ request()->fullUrlWithQuery(['role' => $k ?: null, 'page' => null]) }}" @class(['tab py-1', 'tab-on' => $role === ($k ?: null)])>{{ $l }}</a>
            @endforeach
        </div>
        <table class="table min-w-[760px]">
            <thead><tr><th>Data</th><th>Quem</th><th>Partida</th><th>Nota</th><th>Comentário</th></tr></thead>
            <tbody>
                @forelse($list as $f)
                    <tr>
                        <td class="mono text-xs">{{ $f->created_at->format('d/m/Y H:i') }}</td>
                        <td>{{ $f->user?->name }}<p class="text-xs text-muted">{{ $f->role === 'organizer' ? 'Organizador' : 'Jogador' }}</p></td>
                        <td class="text-sm">@if($f->event)<a href="{{ route('events.show', $f->event) }}" class="hover:text-primary">{{ $f->event->title }}</a>@else — @endif</td>
                        <td class="mono whitespace-nowrap">
                            @if($f->role === 'organizer')
                                <span @class(['rounded-md px-2 py-0.5 font-bold', 'bg-emerald-50 text-emerald-700' => $f->score >= 9, 'bg-amber-50 text-amber-700' => $f->score >= 7 && $f->score <= 8, 'bg-red-50 text-red-700' => $f->score <= 6])>{{ $f->score }}</span>
                            @else
                                <span class="text-amber-500">{{ str_repeat('★', $f->score) }}</span><span class="text-line">{{ str_repeat('★', 5 - $f->score) }}</span>
                            @endif
                        </td>
                        <td class="max-w-md text-sm">
                            {{ $f->comment ?? '' }}
                            @if($f->tags)<p class="mt-1 text-xs text-muted">{{ collect($f->tags)->map(fn ($t) => \App\Models\Feedback::ORGANIZER_TAGS[$t] ?? $t)->join(' · ') }}</p>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="py-10 text-center text-muted">Nenhum feedback no período.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-4 pb-4">{{ $list->links() }}</div>
    </div>
</x-layouts.admin>
