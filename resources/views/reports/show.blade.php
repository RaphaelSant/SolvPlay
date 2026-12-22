@php
    $e = $r['event'];
    $shareText = "{$e['emoji']} Relatório de \"{$e['title']}\" no SolvPlay! ".collect($r['awards'])->map(fn ($a) => "{$a['icon']} {$a['title']}: {$a['name']}")->take(3)->join(' · ');
    $maxScore = max(1, collect($r['rankings']['scorers'])->max('value') ?? 1);
@endphp
<x-layouts.app :title="'Relatório — '.$e['title']" :description="$shareText">
    <x-slot:meta>
        <meta property="og:title" content="Relatório: {{ $e['title'] }}">
        <meta property="og:description" content="{{ $shareText }}">
        <meta property="og:type" content="article">
    </x-slot:meta>

    <div x-data="reportShare({ url: @js($shareUrl), title: @js('Relatório — '.$e['title']), text: @js($shareText), target: 'report-card' })" class="mx-auto max-w-4xl space-y-5">

        {{-- Cartão compartilhável --}}
        <section id="report-card" class="relative overflow-hidden rounded-[1.75rem] bg-deep p-6 text-white shadow-(--shadow-float) sm:p-10 animate-fade-up">
            <div class="absolute inset-0 opacity-[0.08]" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 20px 20px"></div>
            <div class="absolute -right-16 -top-16 size-72 rounded-full bg-primary/50 blur-3xl"></div>
            <div class="absolute -bottom-20 -left-10 size-64 rounded-full bg-accent/30 blur-3xl"></div>
            <div class="relative">
                <div class="flex items-center justify-between">
                    <x-logo dark/>
                    <span class="mono text-[11px] uppercase tracking-[0.2em] text-white/60">Relatório oficial</span>
                </div>
                <p class="mt-8 text-5xl">{{ $e['emoji'] }}</p>
                <h1 class="mt-2 text-3xl leading-tight text-white sm:text-4xl">{{ $e['title'] }}</h1>
                <p class="mt-2 text-sm text-white/70">{{ $e['sport'] }} · {{ $e['venue'] }}{{ $e['city'] ? ' · '.$e['city'] : '' }} · {{ $e['date'] }}</p>

                <div class="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach([['Jogos', $r['totals']['games']], [ucfirst($e['score_label_plural']), $r['totals']['scores']], ['Média/jogo', $r['totals']['avg_scores']], ['Jogadores', $r['totals']['players']]] as [$l, $v])
                        <div class="rounded-2xl border border-white/10 bg-white/5 p-3.5 backdrop-blur"><p class="mono text-2xl font-semibold sm:text-3xl">{{ $v }}</p><p class="text-[11px] uppercase tracking-wider text-white/60">{{ $l }}</p></div>
                    @endforeach
                </div>

                <div class="mt-7 grid gap-3 sm:grid-cols-2">
                    @foreach($r['awards'] as $i => $a)
                        <div class="flex items-center gap-3.5 rounded-2xl bg-white p-4 text-ink animate-pop" style="animation-delay: {{ $i * 90 }}ms">
                            <span class="grid size-12 shrink-0 place-items-center rounded-xl text-2xl" style="background: {{ $a['color'] }}22">{{ $a['icon'] }}</span>
                            <div class="min-w-0">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $a['title'] }}</p>
                                <p class="truncate text-lg font-semibold">{{ $a['name'] }}</p>
                                <p class="mono text-xs text-primary">{{ $a['detail'] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
                <p class="mt-6 text-center text-[11px] text-white/40">solvplay · partidas perto de você</p>
            </div>
        </section>

        {{-- Compartilhar --}}
        <div class="card card-pad flex flex-wrap items-center gap-2">
            <p class="mr-auto text-sm font-semibold">Compartilhe com a galera</p>
            <button type="button" @click="whatsapp()" class="btn bg-[#25D366] text-white hover:brightness-95"><x-icon name="whatsapp" class="size-4"/>WhatsApp</button>
            <button type="button" @click="native()" class="btn-outline"><x-icon name="share" class="size-4"/>Link</button>
            @if($premium)
                <button type="button" @click="image()" :disabled="generating" class="btn-accent"><x-icon name="download" class="size-4"/><span x-text="generating ? 'Gerando…' : 'Imagem'"></span></button>
            @endif
        </div>

        {{-- Avaliações --}}
        @if($feedback['manager'] && ! $feedback['given'])
            @include('partials.feedback.organizer', ['url' => route('organizer.events.feedback', $report->event), 'open' => request()->boolean('avaliar')])
        @endif
        @if($feedback['player'])
            @include('partials.feedback.player', ['url' => route('feedback.player', $report->event), 'given' => $feedback['given'], 'myScore' => $feedback['my_score']])
        @endif
        @if($feedback['manager'] && $feedback['players_count'])
            <div class="card card-pad">
                <div class="flex items-center gap-3">
                    <span class="mono text-3xl font-bold text-amber-500">★ {{ number_format($feedback['players_avg'], 1, ',', '') }}</span>
                    <p class="text-sm text-muted">Avaliação dos jogadores<br><b class="text-ink">{{ $feedback['players_count'] }}</b> {{ $feedback['players_count'] === 1 ? 'avaliação' : 'avaliações' }} · só você vê</p>
                </div>
                @if($feedback['comments'])
                    <ul class="mt-4 space-y-2">
                        @foreach($feedback['comments'] as $c)
                            <li class="rounded-xl bg-surface px-3 py-2 text-sm"><b>{{ $c['name'] }}</b> <span class="text-amber-500">{{ str_repeat('★', $c['score']) }}</span><p class="text-muted">{{ $c['comment'] }}</p></li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <div class="grid gap-5 md:grid-cols-2">
            {{-- Rankings --}}
            <section class="card card-pad">
                <h2 class="flex items-center gap-2 text-base"><x-icon name="trophy" class="size-4 text-accent"/>Artilharia</h2>
                <ul class="mt-4 space-y-3">
                    @forelse($r['rankings']['scorers'] as $i => $p)
                        <li>
                            <div class="flex items-center justify-between text-sm"><span class="font-medium"><span class="mono mr-2 text-muted">{{ $i + 1 }}º</span>{{ $p['name'] }}</span><span class="mono font-semibold">{{ $p['value'] }}</span></div>
                            <div class="mt-1 h-2 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full transition-all duration-700" style="width: {{ round($p['value'] / $maxScore * 100) }}%; background: {{ $p['color'] }}"></div></div>
                        </li>
                    @empty
                        <li class="text-sm text-muted">Sem {{ $e['score_label_plural'] }} registrados.</li>
                    @endforelse
                </ul>
            </section>

            <section class="card card-pad">
                <h2 class="text-base">Classificação final</h2>
                <table class="table mt-3">
                    <thead><tr><th>Time</th><th class="text-center">V</th><th class="text-center">E</th><th class="text-center">D</th><th class="text-center">SG</th><th class="text-center">P</th></tr></thead>
                    <tbody>
                        @foreach($r['teams'] as $i => $t)
                            <tr><td><span class="mr-1.5 inline-block size-2.5 rounded-full" style="background: {{ $t['color'] }}"></span><span class="font-medium">{{ $t['name'] }}</span> @if($i === 0 && $t['played'])🏆@endif</td>
                                <td class="mono text-center">{{ $t['wins'] }}</td><td class="mono text-center">{{ $t['draws'] }}</td><td class="mono text-center">{{ $t['losses'] }}</td><td class="mono text-center">{{ $t['gd'] }}</td><td class="mono text-center font-semibold">{{ $t['points'] }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
        </div>

        {{-- Curiosidades --}}
        <section class="card card-pad">
            <h2 class="text-base">😂 Curiosidades do dia</h2>
            @if($premium)
                <div class="mt-4 grid gap-3 sm:grid-cols-2">
                    @foreach($r['fun_facts'] as $i => $f)
                        <div class="flex gap-3 rounded-2xl bg-surface p-4 animate-fade-up" style="animation-delay: {{ $i * 70 }}ms"><span class="text-2xl">{{ $f['icon'] }}</span><div><p class="text-sm font-semibold">{{ $f['title'] }}</p><p class="text-sm text-muted">{{ $f['text'] }}</p></div></div>
                    @endforeach
                </div>
            @else
                <div class="relative mt-4">
                    <div class="grid gap-3 blur-sm select-none sm:grid-cols-2" aria-hidden="true">
                        @foreach(array_slice($r['fun_facts'], 0, 2) as $f)
                            <div class="flex gap-3 rounded-2xl bg-surface p-4"><span class="text-2xl">{{ $f['icon'] }}</span><div><p class="text-sm font-semibold">██████</p><p class="text-sm text-muted">████████████ ██████ ███████</p></div></div>
                        @endforeach
                    </div>
                    <div class="absolute inset-0 grid place-items-center"><a href="{{ route('plans') }}" class="btn-accent"><x-icon name="star" class="size-4"/>Curiosidades no plano Pro</a></div>
                </div>
            @endif
        </section>

        @if($r['moments'])
            <section class="card card-pad">
                <h2 class="text-base">🎬 Melhores momentos</h2>
                <ol class="relative mt-4 space-y-4 border-l-2 border-line pl-5">
                    @foreach($r['moments'] as $m)
                        <li class="relative"><span class="absolute -left-[31px] grid size-6 place-items-center rounded-full bg-white text-sm ring-2 ring-line">{{ $m['icon'] }}</span><p class="text-sm font-semibold">{{ $m['title'] }}</p><p class="text-sm text-muted">{{ $m['text'] }}</p></li>
                    @endforeach
                </ol>
            </section>
        @endif

        {{-- Estatísticas individuais --}}
        <section class="card card-pad">
            <h2 class="text-base">Estatísticas individuais</h2>
            <div class="-mx-4 mt-3 overflow-x-auto sm:mx-0">
                <table class="table min-w-[640px]">
                    <thead><tr><th>Jogador</th><th class="text-center">J</th><th class="text-center">V</th><th class="text-center">E</th><th class="text-center">D</th><th class="text-center">{{ mb_strtoupper(mb_substr($e['score_label_plural'], 0, 1)) }}</th><th class="text-center">A</th><th class="text-center">Aprov.</th><th class="text-center">Índice</th></tr></thead>
                    <tbody>
                        @foreach($r['players'] as $p)
                            <tr>
                                <td><span class="mr-1.5 inline-block size-2.5 rounded-full" style="background: {{ $p['color'] }}"></span><span class="font-medium">{{ $p['name'] }}</span></td>
                                <td class="mono text-center">{{ $p['games'] }}</td><td class="mono text-center">{{ $p['wins'] }}</td><td class="mono text-center">{{ $p['draws'] }}</td><td class="mono text-center">{{ $p['losses'] }}</td>
                                <td class="mono text-center font-semibold">{{ $p['scores'] }}</td><td class="mono text-center">{{ $p['assists'] }}</td><td class="mono text-center">{{ $p['win_rate'] }}%</td>
                                <td class="mono text-center"><span class="rounded-md bg-primary-50 px-1.5 py-0.5 font-semibold text-primary">{{ $p['performance'] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Jogos --}}
        <section class="card card-pad">
            <h2 class="text-base">Histórico de confrontos</h2>
            <ul class="mt-3 divide-y divide-line">
                @foreach($r['games'] as $g)
                    <li class="grid grid-cols-[2rem_1fr_auto_1fr] items-center gap-2 py-2.5 text-sm">
                        <span class="mono text-xs text-muted">#{{ $g['sequence'] }}</span>
                        <span @class(['truncate text-right', 'font-semibold' => $g['result'] === 'home'])>{{ $g['home'] }}</span>
                        <span class="mono rounded-lg bg-surface px-2.5 py-0.5 font-semibold">{{ $g['home_score'] }} x {{ $g['away_score'] }}</span>
                        <span @class(['truncate', 'font-semibold' => $g['result'] === 'away'])>{{ $g['away'] }}</span>
                    </li>
                @endforeach
            </ul>
        </section>

        <p class="text-center text-xs text-muted">Gerado em {{ $report->generated_at->format('d/m/Y H:i') }} · <span class="mono">{{ $report->views }}</span> visualizações · Organizado por {{ $e['organizer'] }}</p>
        @auth @if(auth()->id() === $report->event->organizer_id)
            <form method="POST" action="{{ route('organizer.events.report', $report->event) }}" class="text-center">@csrf<button class="btn-ghost btn-sm"><x-icon name="refresh" class="size-4"/>Recalcular relatório</button></form>
        @endif @endauth
    </div>
</x-layouts.app>
