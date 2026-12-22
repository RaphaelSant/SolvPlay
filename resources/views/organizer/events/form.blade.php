@php
    $editing = $event->exists;
    $sportsJson = $sports->mapWithKeys(fn ($s) => [$s->id => ['emoji' => $s->emoji, 'color' => $s->color, 'ppt' => $s->default_players_per_team]]);
    $selSport = old('sport_id', $event->sport_id);
@endphp
<x-layouts.app :title="$editing ? 'Editar partida' : 'Criar partida'">
    <div class="mx-auto max-w-5xl">
        <a href="{{ $editing ? route('organizer.events.manage', $event) : route('organizer.dashboard') }}" class="btn-ghost btn-sm -ml-2"><x-icon name="arrow-left" class="size-4"/>Voltar</a>
        <h1 class="mt-2 text-2xl sm:text-3xl">{{ $editing ? 'Editar partida' : 'Nova partida' }}</h1>
        <p class="text-sm text-muted">Defina modalidade, local, horário e regras. Leva 1 minuto.</p>

        <form method="POST" action="{{ $editing ? route('organizer.events.update', $event) : route('organizer.events.store') }}" class="mt-6 grid gap-5 lg:grid-cols-[1fr_1.1fr]"
              x-data="{ sports: @js($sportsJson), sport: @js((string) $selSport), ppt: {{ (int) old('players_per_team', $event->players_per_team) }}, max: {{ (int) old('max_participants', $event->max_participants) }},
                        pick(id) { this.sport = String(id); const s = this.sports[id]; if (!@js($editing)) { this.ppt = s.ppt; this.max = s.ppt * 3; } window.dispatchEvent(new CustomEvent('sport-changed', { detail: s })); } }">
            @csrf
            @if($editing) @method('PUT') @endif

            {{-- No mobile as seções viram itens do grid e seguem a ordem 01→04; no desktop, coluna à esquerda --}}
            <div class="contents lg:block lg:space-y-5">
                <section class="card card-pad order-1">
                    <h2 class="text-base"><span class="mono mr-1 text-accent">01</span> Modalidade</h2>
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-5">
                        @foreach($sports as $s)
                            <button type="button" @click="pick({{ $s->id }})" class="flex flex-col items-center gap-1 rounded-2xl border-2 p-2.5 text-center transition"
                                    :class="sport === '{{ $s->id }}' ? 'border-primary bg-primary-50' : 'border-line hover:border-primary/40'">
                                <span class="text-2xl">{{ $s->emoji }}</span><span class="text-[11px] font-semibold leading-tight">{{ $s->name }}</span>
                            </button>
                        @endforeach
                    </div>
                    <input type="hidden" name="sport_id" :value="sport">
                    @error('sport_id')<p class="error">{{ $message }}</p>@enderror
                </section>

                <section class="card card-pad order-3 space-y-4">
                    <h2 class="text-base"><span class="mono mr-1 text-accent">03</span> Quando e quem</h2>
                    <x-field label="Título" name="title"><input id="title" name="title" value="{{ old('title', $event->title) }}" required maxlength="120" placeholder="Ex.: Pelada de quinta" class="input @error('title') input-error @enderror"></x-field>
                    <div class="grid grid-cols-3 gap-3">
                        <x-field label="Data" name="date" class="col-span-3 sm:col-span-1"><input id="date" type="date" name="date" value="{{ old('date', $event->starts_at?->format('Y-m-d') ?? today()->addDay()->format('Y-m-d')) }}" min="{{ $editing ? '' : today()->format('Y-m-d') }}" required class="input"></x-field>
                        <x-field label="Início" name="start_time"><input id="start_time" type="time" name="start_time" value="{{ old('start_time', $event->starts_at?->format('H:i') ?? '19:00') }}" required class="input"></x-field>
                        <x-field label="Término" name="end_time"><input id="end_time" type="time" name="end_time" value="{{ old('end_time', $event->ends_at?->format('H:i')) }}" class="input"></x-field>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <x-field label="Jogadores por time" name="players_per_team"><input id="players_per_team" type="number" name="players_per_team" x-model.number="ppt" min="1" max="30" required class="input mono"></x-field>
                        <x-field label="Limite de participantes" name="max_participants" :hint="$maxParticipants ? 'Seu plano: até '.$maxParticipants : null"><input id="max_participants" type="number" name="max_participants" x-model.number="max" min="2" max="{{ $maxParticipants ?: 200 }}" required class="input mono"></x-field>
                    </div>
                    <p class="rounded-xl bg-surface px-3 py-2 text-xs text-muted" x-show="ppt > 0">≈ <b class="mono text-ink" x-text="Math.max(2, Math.floor(max / ppt))"></b> times completos de <span x-text="ppt"></span> <span x-show="max % ppt">+ <b class="mono text-ink" x-text="max % ppt"></b> reserva(s)</span></p>
                    <x-field label="Duração de cada jogo (min)" name="game_minutes" hint="Cronômetro regressivo no painel e no telão. Deixe vazio para não usar."><input id="game_minutes" type="number" name="game_minutes" value="{{ old('game_minutes', $event->exists ? $event->game_minutes : ($event->game_minutes ?? 10)) }}" min="1" max="90" placeholder="Sem cronômetro" class="input mono"></x-field>
                    <div class="grid grid-cols-2 gap-3">
                        <x-field label="Valor por jogador (R$)" name="price" hint="0 = grátis. Combine o pagamento direto com a galera."><input id="price" type="number" step="0.5" min="0" name="price" value="{{ old('price', $event->price_cents ? $event->price_cents / 100 : 0) }}" class="input mono"></x-field>
                        <x-field label="Nível" name="skill_level">
                            <select id="skill_level" name="skill_level" class="input">
                                @foreach(['all' => 'Todos os níveis', 'beginner' => 'Iniciante', 'intermediate' => 'Intermediário', 'advanced' => 'Avançado'] as $k => $l)
                                    <option value="{{ $k }}" @selected(old('skill_level', $event->skill_level) === $k)>{{ $l }}</option>
                                @endforeach
                            </select>
                        </x-field>
                    </div>
                    <x-field label="Chave Pix para receber (opcional)" name="pix_key" hint="Aparece na cobrança que você manda no grupo."><input id="pix_key" type="text" name="pix_key" maxlength="140" value="{{ old('pix_key', $event->pix_key) }}" placeholder="CPF, e-mail, celular ou chave aleatória" class="input"></x-field>
                </section>

                <section class="card card-pad order-4 space-y-4">
                    <h2 class="text-base"><span class="mono mr-1 text-accent">04</span> Regras e privacidade</h2>
                    <x-field label="Descrição" name="description"><textarea id="description" name="description" rows="2" maxlength="2000" class="input" placeholder="Nível da galera, o que levar, estacionamento…">{{ old('description', $event->description) }}</textarea></x-field>
                    <x-field label="Regras (uma por linha)" name="rules"><textarea id="rules" name="rules" rows="3" maxlength="3000" class="input" placeholder="Jogos de 10 min ou 2 gols&#10;Quem ganha fica&#10;Sem carrinho">{{ old('rules', $event->rules) }}</textarea></x-field>
                    <label class="flex items-start gap-3 rounded-xl bg-surface p-3"><input type="hidden" name="auto_approve" value="0"><input type="checkbox" name="auto_approve" value="1" class="checkbox mt-0.5" @checked(old('auto_approve', $event->auto_approve))>
                        <span class="text-sm"><b>Aprovação automática</b><span class="block text-xs text-muted">Desmarque para aprovar cada pedido manualmente.</span></span></label>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="cursor-pointer rounded-xl border-2 p-3 has-checked:border-primary has-checked:bg-primary-50 border-line"><input type="radio" name="visibility" value="public" class="sr-only" @checked(old('visibility', $event->visibility) === 'public')><span class="text-sm font-semibold">🌎 Pública</span><span class="block text-xs text-muted">Aparece no mapa</span></label>
                        <label @class(['rounded-xl border-2 p-3 has-checked:border-primary has-checked:bg-primary-50 border-line', 'cursor-pointer' => $canPrivate, 'opacity-60' => ! $canPrivate])><input type="radio" name="visibility" value="private" class="sr-only" @checked(old('visibility', $event->visibility) === 'private') @disabled(! $canPrivate)><span class="text-sm font-semibold">🔒 Privada {{ $canPrivate ? '' : '· Pro' }}</span><span class="block text-xs text-muted">Só com o link</span></label>
                    </div>
                </section>
            </div>

            {{-- Local --}}
            <section class="card card-pad order-2 lg:sticky lg:top-24 lg:self-start"
                     x-data="locationPicker({ lat: @js(old('lat', $venue?->lat)), lng: @js(old('lng', $venue?->lng)), name: @js(old('venue_name', $venue?->name)), address: @js(old('venue_address', $venue?->address)), city: @js(old('venue_city', $venue?->city)),
                                             fallback: @js(['lat' => auth()->user()->lat ?? -23.5505, 'lng' => auth()->user()->lng ?? -46.6333]), searchUrl: @js(route('geo.search')), reverseUrl: @js(route('geo.reverse')) })">
                <h2 class="text-base"><span class="mono mr-1 text-accent">02</span> Local</h2>
                <p class="text-xs text-muted">Toque no mapa, arraste o pino, use o GPS ou busque o endereço.</p>

                <div class="relative mt-3">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted"/>
                    <input type="search" x-model="query" @input="search()" @keydown.enter.prevent placeholder="Buscar endereço ou quadra" class="input pl-9 pr-24">
                    <button type="button" @click="gps()" class="btn-outline btn-sm absolute right-1.5 top-1/2 -translate-y-1/2"><x-icon name="locate" class="size-4"/>GPS</button>
                    <ul x-cloak x-show="results.length" class="absolute inset-x-0 top-full z-[700] mt-1 max-h-60 overflow-y-auto rounded-xl border border-line bg-white shadow-(--shadow-float)">
                        <template x-for="r in results" :key="r.lat + ',' + r.lng"><li><button type="button" @click="pick(r)" class="block w-full px-3 py-2 text-left text-sm hover:bg-surface"><b x-text="r.name"></b><span class="block truncate text-xs text-muted" x-text="r.label"></span></button></li></template>
                    </ul>
                </div>

                <div x-ref="map" class="mt-3 h-72 overflow-hidden rounded-2xl ring-1 ring-line sm:h-80"></div>
                <p class="mono mt-1.5 text-[11px] text-muted" x-show="lat" x-text="lat && `${lat.toFixed(5)}, ${lng.toFixed(5)}`"></p>
                @error('lat')<p class="error">{{ $message }}</p>@enderror

                @if($recentVenues->isNotEmpty())
                    <div class="mt-3 flex flex-wrap gap-1.5">
                        <span class="text-xs text-muted">Recentes:</span>
                        @foreach($recentVenues as $v)
                            <button type="button" @click="useVenue(@js($v->only(['name', 'address', 'city', 'lat', 'lng'])))" class="chip py-0.5 text-xs">{{ $v->name }}</button>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 space-y-3">
                    <x-field label="Nome do local" name="venue_name"><input id="venue_name" name="venue_name" x-model="name" required maxlength="120" placeholder="Ex.: Arena Society Central" class="input @error('venue_name') input-error @enderror"></x-field>
                    <div class="grid grid-cols-3 gap-3">
                        <x-field label="Endereço" name="venue_address" class="col-span-2"><input id="venue_address" name="venue_address" x-model="address" maxlength="255" class="input"></x-field>
                        <x-field label="Cidade" name="venue_city"><input id="venue_city" name="venue_city" x-model="city" maxlength="120" class="input"></x-field>
                    </div>
                </div>
                <input type="hidden" name="lat" :value="lat"><input type="hidden" name="lng" :value="lng">

                <button class="btn-accent btn-lg mt-5 hidden w-full lg:flex" :disabled="!lat || !sport"><x-icon name="check" class="size-5"/>{{ $editing ? 'Salvar alterações' : 'Publicar partida' }}</button>
                <p class="mt-2 text-center text-xs text-muted" x-show="!lat">Marque o local no mapa para publicar.</p>
            </section>
            <div class="order-5 lg:hidden">
                <button class="btn-accent btn-lg w-full" :disabled="!sport"><x-icon name="check" class="size-5"/>{{ $editing ? 'Salvar alterações' : 'Publicar partida' }}</button>
            </div>
        </form>
    </div>
</x-layouts.app>
