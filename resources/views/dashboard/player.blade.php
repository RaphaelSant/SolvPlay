<x-layouts.app title="Meu painel">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="mono text-xs uppercase tracking-wider text-accent">Painel do jogador</p>
            <h1 class="mt-1 text-2xl sm:text-3xl">E aí, {{ strtok($user->name, ' ') }}! 👋</h1>
        </div>
        <a href="{{ route('home') }}" class="btn-primary"><x-icon name="map" class="size-4"/>Encontrar partidas</a>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Partidas" :value="$career['events']" icon="calendar"/>
        <x-stat label="Jogos" :value="$career['games']" icon="zap" tone="deep" :hint="$career['wins'].'V · '.$career['draws'].'E · '.$career['losses'].'D'"/>
        <x-stat label="Gols / pontos" :value="$career['scores']" icon="trophy" tone="accent" :hint="$career['scores_per_game'].' por jogo'"/>
        <x-stat label="Aproveitamento" :value="$career['win_rate'].'%'" icon="chart" tone="green" :hint="$career['assists'].' assistências'"/>
    </div>

    @if($helping->isNotEmpty())
        <section class="mt-6">
            <h2 class="mb-3 text-lg">Você ajuda a organizar</h2>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                @foreach($helping as $e)
                    <x-event-card :event="$e" :href="route('organizer.events.manage', $e)">
                        <x-slot:meta>
                            <div class="flex items-center gap-2 text-xs">
                                <x-badge color="blue">Co-organizador</x-badge>
                                <span class="font-semibold text-primary">Gerenciar →</span>
                            </div>
                        </x-slot:meta>
                    </x-event-card>
                @endforeach
            </div>
        </section>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <section>
            <h2 class="mb-3 text-lg">Próximas partidas</h2>
            <div class="space-y-3">
                @forelse($upcoming as $p)
                    <x-event-card :event="$p->event">
                        <x-slot:meta>
                            <div class="flex items-center gap-2">
                                <x-badge :color="$p->status->color()">{{ $p->status->label() }}</x-badge>
                                @if($p->event->status->value === 'in_progress')<span class="flex items-center gap-1 text-xs font-semibold text-accent-600"><span class="live-dot"></span>Ao vivo</span>@endif
                            </div>
                        </x-slot:meta>
                    </x-event-card>
                @empty
                    <div class="card"><x-empty icon="map" title="Nenhuma partida marcada" text="Abra o mapa e encontre um jogo perto de você."><a href="{{ route('home') }}" class="btn-primary btn-sm">Abrir mapa</a></x-empty></div>
                @endforelse
            </div>
        </section>
        <section>
            <h2 class="mb-3 text-lg">Histórico</h2>
            <div class="card divide-y divide-line">
                @forelse($history as $p)
                    <a href="{{ $p->event->report ? route('reports.show', $p->event->report) : route('events.show', $p->event) }}" class="flex items-center gap-3 p-3.5 hover:bg-surface">
                        <span class="grid size-10 place-items-center rounded-xl text-lg" style="background: {{ $p->event->sport->color }}22">{{ $p->event->sport->emoji }}</span>
                        <span class="min-w-0 flex-1"><span class="block truncate text-sm font-semibold">{{ $p->event->title }}</span><span class="mono text-xs text-muted">{{ $p->event->starts_at->format('d/m/Y') }}</span></span>
                        @if($p->event->report)<span class="text-xs font-semibold text-primary">Relatório</span>@endif
                        <x-icon name="chevron-right" class="size-4 text-muted"/>
                    </a>
                @empty
                    <p class="p-6 text-center text-sm text-muted">Seu histórico aparece aqui depois do primeiro jogo.</p>
                @endforelse
            </div>
            @unless($user->isOrganizer())
                <div class="card card-pad mt-4 bg-gradient-to-br from-primary to-deep text-white">
                    <p class="text-lg font-semibold">Organize sua pelada 📋</p>
                    <p class="mt-1 text-sm text-white/80">Crie partidas, controle presença, sorteie times e gere relatórios divertidos.</p>
                    <form method="POST" action="{{ route('profile.organizer') }}" class="mt-4">@csrf<button class="btn bg-white text-primary hover:bg-white/90">Ativar modo organizador</button></form>
                </div>
            @endunless
        </section>
    </div>
</x-layouts.app>
