<x-layouts.app title="Conectar TV">
    <div class="mx-auto max-w-md space-y-5">
        <div>
            <h1 class="text-2xl">📺 Conectar TV</h1>
            <p class="mt-1 text-sm text-muted">Escolha a partida que vai aparecer no telão.</p>
        </div>

        @if($events->isEmpty())
            <x-empty icon="calendar" title="Nenhuma partida ativa" text="Só aparecem partidas abertas ou em andamento que você organiza." class="card"/>
        @else
            <form method="POST" action="{{ route('tv.pair.store') }}" class="card card-pad space-y-4" x-data="{ ev: @js($events->first()->uuid) }">
                @csrf
                <x-field label="Código da TV" name="code">
                    <input id="code" name="code" value="{{ old('code', $code) }}" required maxlength="12" autocomplete="off" autocapitalize="characters" placeholder="Ex.: K7P2QX" class="input mono text-center text-2xl uppercase tracking-[0.25em]">
                </x-field>
                <div class="space-y-2">
                    <p class="label">Partida</p>
                    @foreach($events as $e)
                        <label class="flex cursor-pointer items-center gap-3 rounded-2xl border-2 p-3 transition" :class="ev === @js($e->uuid) ? 'border-primary bg-primary-50' : 'border-line'">
                            <input type="radio" name="event" value="{{ $e->uuid }}" x-model="ev" class="sr-only">
                            <span class="text-2xl">{{ $e->sport->emoji }}</span>
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-semibold">{{ $e->title }}</span>
                                <span class="block text-xs text-muted"><span class="capitalize">{{ $e->starts_at->translatedFormat('D, d/m') }}</span> · {{ $e->starts_at->format('H:i') }} · {{ $e->venue->name }}</span>
                            </span>
                            @if($e->status->value === 'in_progress')<span class="badge bg-accent/10 text-accent">ao vivo</span>@endif
                        </label>
                    @endforeach
                </div>
                <button class="btn-accent btn-lg w-full">Mostrar na TV</button>
            </form>
        @endif
    </div>
</x-layouts.app>
