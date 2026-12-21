<x-layouts.app :title="$player->name">
    <div class="mx-auto max-w-3xl space-y-5">
        <section class="card overflow-hidden">
            <div class="h-24 bg-gradient-to-r from-primary to-deep"></div>
            <div class="-mt-10 px-5 pb-5">
                <x-avatar :user="$player" size="size-20" class="ring-4"/>
                <h1 class="mt-3 text-2xl">{{ $player->name }}</h1>
                <p class="text-sm text-muted">{{ $player->city }} · no SolvPlay desde {{ $player->created_at->translatedFormat('M/Y') }}</p>
                @if($player->bio)<p class="mt-3 text-sm">{{ $player->bio }}</p>@endif
                @if($sports->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-1.5">@foreach($sports as $s)<span class="chip py-0.5 text-xs">{{ $s->emoji }} {{ $s->name }}</span>@endforeach</div>
                @endif
            </div>
        </section>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-stat label="Partidas" :value="$career['events']"/>
            <x-stat label="Jogos" :value="$career['games']" :hint="$career['wins'].'V '.$career['draws'].'E '.$career['losses'].'D'"/>
            <x-stat label="Gols/pontos" :value="$career['scores']" :hint="$career['assists'].' assist.'"/>
            <x-stat label="Aproveitamento" :value="$career['win_rate'].'%'"/>
        </div>
        @if($organized)<p class="text-center text-sm text-muted">Organizou <b class="mono text-ink">{{ $organized }}</b> partidas finalizadas.</p>@endif
    </div>
</x-layouts.app>
