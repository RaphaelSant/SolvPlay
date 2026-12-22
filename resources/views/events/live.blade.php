<x-layouts.app :title="'Ao vivo — '.$event->title" :bare="$tv">
    <div x-data="liveBoard({ url: @js($dataUrl), tv: @js($tv) })" @class(['mx-auto space-y-5', 'max-w-3xl' => ! $tv, 'max-w-6xl text-lg' => $tv])>
        <div class="flex items-center justify-between gap-3">
            <div class="min-w-0">
                @if($canView && ! $tv)
                    <a href="{{ route('events.show', $event) }}" class="text-xs font-semibold text-primary">← {{ $event->title }}</a>
                @else
                    <p @class(['truncate font-semibold text-muted', 'text-xs' => ! $tv, 'text-base' => $tv])>{{ $event->sport->emoji }} {{ $event->title }}</p>
                @endif
                <h1 @class(['mt-1 flex items-center gap-2', 'text-xl' => ! $tv, 'text-3xl' => $tv])><span class="live-dot"></span> Placar ao vivo</h1>
            </div>
            @if($tv && $event->live_token)
                {{-- TV: jogadores leem o QR e acompanham no celular --}}
                <div class="flex shrink-0 items-center gap-3 rounded-2xl bg-white p-2 pr-4 shadow-sm">
                    <div x-data="qrCode(@js($event->liveShareUrl()))" class="size-24"></div>
                    <p class="text-sm leading-tight text-muted">Acompanhe<br>no celular</p>
                </div>
            @else
                <span class="mono text-[11px] text-muted" x-show="s" x-text="'Atualizado ' + new Date(s?.updated_at).toLocaleTimeString('pt-BR')"></span>
            @endif
        </div>

        <template x-if="!s"><div class="h-48 animate-pulse rounded-3xl bg-white"></div></template>

        <template x-if="s && s.report_url">
            <a :href="s.report_url" class="card card-pad flex items-center gap-3 bg-gradient-to-r from-accent to-accent-600 text-white"><span class="text-3xl">🏆</span><span class="flex-1"><span class="block font-semibold">Evento finalizado!</span><span class="text-sm text-white/85">Veja o relatório com artilheiro e curiosidades.</span></span><x-icon name="chevron-right"/></a>
        </template>

        <template x-if="s && s.current">
            <section class="card overflow-hidden" :class="flash && 'ring-4 ring-accent/40'">
                <div class="flex items-center justify-between bg-deep px-4 py-2 text-xs text-white/80">
                    <span class="mono" x-text="'JOGO ' + s.current.sequence"></span>
                    <span class="flex items-center gap-1.5 font-semibold" :class="s.current.status === 'live' && 'text-accent'"><span x-show="s.current.status === 'live'" class="live-dot"></span><span x-text="s.current.status_label"></span></span>
                </div>
                <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 p-5 sm:p-8">
                    <div class="text-center"><span class="mx-auto block size-4 rounded-full" :style="`background:${s.current.home.color}`"></span><p class="mt-2 text-sm font-semibold sm:text-base" x-text="s.current.home.name"></p></div>
                    <p class="mono text-5xl font-semibold tabular-nums sm:text-7xl" :class="flash && 'animate-pop'"><span x-text="s.current.home.score"></span><span class="mx-2 text-muted/40">:</span><span x-text="s.current.away.score"></span></p>
                    <div class="text-center"><span class="mx-auto block size-4 rounded-full" :style="`background:${s.current.away.color}`"></span><p class="mt-2 text-sm font-semibold sm:text-base" x-text="s.current.away.name"></p></div>
                </div>
                <div class="-mt-2 pb-4 text-center sm:-mt-4 sm:pb-6" x-show="s.current.status !== 'scheduled' || s.current.timer.duration">
                    <p class="mono inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-2xl font-semibold tabular-nums sm:text-4xl" :class="timeUp ? 'animate-pulse bg-red-50 text-red-600' : (clock?.paused ? 'bg-surface text-muted' : 'bg-surface text-ink')">
                        <x-icon name="clock" class="size-5 sm:size-7"/><span x-text="clockText"></span>
                    </p>
                    <p class="mt-1 text-xs font-semibold" x-show="timeUp || clock?.paused" :class="timeUp ? 'text-red-600' : 'text-muted'" x-text="timeUp ? 'Tempo esgotado' : 'Pausado'"></p>
                </div>
                <div class="grid grid-cols-2 gap-3 border-t border-line px-4 py-3 text-xs" x-show="s.current.lineup">
                    <template x-for="side in ['home', 'away']" :key="side">
                        <ul class="space-y-0.5" :class="side === 'away' && 'text-right'">
                            <template x-for="m in (s.current.lineup?.[side] || []).filter((m) => !m.out)" :key="m.id">
                                <li class="truncate"><span class="mr-1 inline-block size-1.5 rounded-full align-middle" :style="`background:${s.current[side].color}`"></span><span x-text="m.name"></span></li>
                            </template>
                        </ul>
                    </template>
                </div>
                <ul class="max-h-48 space-y-1 overflow-y-auto border-t border-line px-4 py-3 text-sm" x-show="s.current.plays.length">
                    <template x-for="p in [...s.current.plays].reverse()" :key="p.id">
                        <li class="flex items-center gap-2" :class="p.team_id === s.current.away.id && 'flex-row-reverse text-right'">
                            <span x-text="{score:'⚽',own_goal:'🙃',highlight:'🎬',save:'🧤',card:'🟨',sub:'🔁'}[p.type]"></span>
                            <span x-show="p.type === 'sub'"><b x-text="p.player"></b> entrou <span class="text-muted" x-text="'(saiu ' + p.assist + ')'"></span></span>
                            <span x-show="p.type !== 'sub'"><b x-text="p.player || 'Sem autor'"></b><span class="text-muted" x-show="p.assist" x-text="' (assist. ' + p.assist + ')'"></span><span class="text-muted" x-show="p.type === 'own_goal'"> (contra)</span></span>
                            <span class="mono text-[11px] text-muted" x-show="p.clock" x-text="p.clock"></span>
                        </li>
                    </template>
                </ul>
            </section>
        </template>

        <template x-if="s && !s.current && !s.report_url">
            <x-empty icon="clock" title="Aguardando o próximo jogo" text="Assim que o organizador iniciar, o placar aparece aqui automaticamente." class="card"/>
        </template>

        <section class="card card-pad" x-show="s && !s.report_url && s.up_next?.queue.length">
            <h2 class="text-lg">Próximos</h2>
            <div class="mt-3">@include('partials.up-next', ['src' => 's?.up_next', 'big' => true])</div>
        </section>

        <div class="grid gap-5 md:grid-cols-2" x-show="s">
            <section class="card card-pad">
                <h2 class="text-base">Classificação</h2>
                <table class="table mt-3">
                    <thead><tr><th>Time</th><th class="text-center">J</th><th class="text-center">V</th><th class="text-center">SG</th><th class="text-center">P</th></tr></thead>
                    <tbody>
                        <template x-for="(t, i) in s?.table || []" :key="t.id">
                            <tr><td><span class="mr-1.5 inline-block size-2.5 rounded-full" :style="`background:${t.color}`"></span><span class="font-medium" x-text="t.name"></span></td>
                                <td class="mono text-center" x-text="t.played"></td><td class="mono text-center" x-text="t.wins"></td><td class="mono text-center" x-text="t.gd"></td><td class="mono text-center font-semibold" x-text="t.points"></td></tr>
                        </template>
                    </tbody>
                </table>
            </section>
            <section class="card card-pad">
                <h2 class="text-base">Artilharia</h2>
                <ul class="mt-3 space-y-2">
                    <template x-for="p in (s?.players || []).filter(p => p.scores > 0).sort((a,b) => b.scores - a.scores).slice(0, 6)" :key="p.id">
                        <li class="flex items-center gap-2 text-sm"><span class="size-2.5 rounded-full" :style="`background:${p.color}`"></span><span class="flex-1 font-medium" x-text="p.name"></span><span class="mono font-semibold" x-text="p.scores"></span></li>
                    </template>
                    <li x-show="!(s?.players || []).some(p => p.scores > 0)" class="text-sm text-muted">Ninguém marcou ainda.</li>
                </ul>
            </section>
        </div>

        <section class="card card-pad" x-show="finished.length">
            <h2 class="text-base">Jogos encerrados</h2>
            <ul class="mt-3 divide-y divide-line">
                <template x-for="g in finished" :key="g.id">
                    <li class="grid grid-cols-[2rem_1fr_auto_1fr] items-center gap-2 py-2 text-sm">
                        <span class="mono text-xs text-muted" x-text="'#' + g.sequence"></span>
                        <span class="truncate text-right" :class="g.result === 'home' && 'font-semibold'" x-text="g.home.name"></span>
                        <span class="mono rounded-lg bg-surface px-2 py-0.5 font-semibold" x-text="g.home.score + ' x ' + g.away.score"></span>
                        <span class="truncate" :class="g.result === 'away' && 'font-semibold'" x-text="g.away.name"></span>
                        <span x-show="g.draw_winner" class="col-span-3 col-start-2 -mt-1 text-center text-[11px] text-amber-700" x-text="'par ou ímpar: ' + g.draw_winner"></span>
                    </li>
                </template>
            </ul>
        </section>
    </div>
</x-layouts.app>
