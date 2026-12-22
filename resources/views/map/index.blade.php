<x-layouts.app title="Partidas perto de você" :full="true">
    <div x-data="mapExplorer({ endpoint: @js(route('api.events')), center: @js($center), hasSavedLocation: @js((bool) auth()->user()?->lat) })"
         class="relative h-[calc(100dvh-3.5rem-4.25rem)] overflow-hidden sm:h-[calc(100dvh-4rem)] md:flex">

        {{-- Painel lateral (desktop) / bottom sheet (mobile) --}}
        <aside class="absolute inset-x-0 bottom-0 z-[1001] flex max-h-[78%] flex-col rounded-t-3xl bg-white shadow-(--shadow-float) transition-[height] duration-300 md:static md:z-auto md:h-full md:max-h-none md:w-[400px] md:shrink-0 md:rounded-none md:border-r md:border-line md:shadow-none"
               :class="sheet === 'open' ? 'h-[78%]' : 'h-[16rem] md:h-full'">
            {{-- Puxador: toque ou arraste para abrir/recolher a lista (mobile) --}}
            <button type="button" @click="toggleSheet()" @touchstart.passive="sheetTouchStart($event)" @touchend="sheetTouchEnd($event)"
                    class="flex h-7 w-full shrink-0 items-center justify-center md:hidden" :aria-label="sheet === 'open' ? 'Recolher lista' : 'Expandir lista'" :aria-expanded="sheet === 'open'">
                <span class="h-1.5 w-12 rounded-full bg-line"></span>
            </button>

            <div class="shrink-0 px-4 pb-3 md:pt-5" @touchstart.passive="sheetTouchStart($event)" @touchend="sheetTouchEnd($event)">
                <div class="flex items-center justify-between">
                    <div>
                        <h1 class="text-lg sm:text-xl">Partidas por perto</h1>
                        <p class="text-xs text-muted"><span class="mono font-semibold text-primary" x-text="events.length"></span> encontradas em <span class="mono" x-text="filters.radius + ' km'"></span></p>
                    </div>
                    <button type="button" @click="showFilters = !showFilters" class="btn-outline btn-sm relative">
                        <x-icon name="filter" class="size-4"/>Filtros
                        <span x-show="activeFilterCount" x-text="activeFilterCount" class="mono absolute -right-1.5 -top-1.5 grid size-5 place-items-center rounded-full bg-accent text-[10px] text-white"></span>
                    </button>
                </div>

                {{-- esportes --}}
                <div class="scrollbar-none -mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1">
                    @foreach($sports as $s)
                        <button type="button" @click="toggleSport({{ $s->id }})" class="chip shrink-0" :class="filters.sport.includes({{ $s->id }}) && 'chip-on'">
                            <span>{{ $s->emoji }}</span>{{ $s->name }}
                        </button>
                    @endforeach
                </div>

                {{-- filtros avançados --}}
                <div x-cloak x-show="showFilters" x-transition class="mt-3 space-y-4 rounded-2xl bg-surface p-4">
                    <div>
                        <div class="flex items-center justify-between"><span class="label mb-0">Distância</span><span class="mono text-sm font-semibold text-primary" x-text="filters.radius + ' km'"></span></div>
                        <input type="range" min="1" max="50" step="1" x-model.number="filters.radius" class="mt-2 w-full accent-primary">
                    </div>
                    <div>
                        <span class="label">Quando</span>
                        <div class="scrollbar-none flex gap-1.5 overflow-x-auto">
                            <button type="button" @click="filters.date = ''" class="chip shrink-0 py-1 text-xs" :class="!filters.date && 'chip-on'">Qualquer dia</button>
                            <template x-for="d in dateOptions()" :key="d.iso">
                                <button type="button" @click="filters.date = d.iso" class="chip shrink-0 py-1 text-xs capitalize" :class="filters.date === d.iso && 'chip-on'" x-text="d.label"></button>
                            </template>
                        </div>
                    </div>
                    <div>
                        <span class="label">Horário</span>
                        <div class="grid grid-cols-4 gap-1.5">
                            @foreach(['' => 'Todos', 'morning' => '🌅 Manhã', 'afternoon' => '☀️ Tarde', 'night' => '🌙 Noite'] as $k => $l)
                                <button type="button" @click="filters.period = @js($k)" class="chip justify-center px-1 py-1 text-xs" :class="filters.period === @js($k) && 'chip-on'">{{ $l }}</button>
                            @endforeach
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="label" for="level">Nível</label>
                            <select id="level" x-model="filters.level" class="input py-2">
                                <option value="all">Todos</option><option value="beginner">Iniciante</option><option value="intermediate">Intermediário</option><option value="advanced">Avançado</option>
                            </select>
                        </div>
                        <label class="flex items-end gap-2 pb-2.5 text-sm font-medium"><input type="checkbox" x-model="filters.has_slots" class="checkbox"> Só com vagas</label>
                    </div>
                    <button type="button" @click="clearFilters()" class="text-xs font-semibold text-primary">Limpar filtros</button>
                </div>
            </div>

            {{-- lista --}}
            <div class="min-h-0 flex-1 space-y-2.5 overflow-y-auto overscroll-contain px-4 pb-6" @scroll.passive="if (sheet === 'peek' && $el.scrollTop > 8) sheet = 'open'">
                <template x-if="locating">
                    <div class="py-8 text-center text-sm text-muted"><span class="mx-auto mb-3 block size-6 animate-spin rounded-full border-2 border-primary border-t-transparent"></span>Buscando sua localização…</div>
                </template>
                <template x-if="loading && !events.length && !locating">
                    <div class="space-y-2.5"><template x-for="i in 4"><div class="h-24 animate-pulse rounded-2xl bg-surface"></div></template></div>
                </template>
                <template x-if="!loading && !locating && !events.length">
                    <div class="py-8 text-center">
                        <p class="text-4xl">🏟️</p>
                        <p class="mt-2 text-sm font-semibold">Nenhuma partida nesta área</p>
                        <p class="text-xs text-muted">Aumente a distância ou mova o mapa.</p>
                        @auth @if(auth()->user()->isOrganizer())
                            <a href="{{ route('organizer.events.create') }}" class="btn-accent btn-sm mt-4"><x-icon name="plus" class="size-4"/>Criar a primeira</a>
                        @endif @endauth
                    </div>
                </template>
                <template x-for="ev in events" :key="ev.id">
                    <button type="button" @click="select(ev)" class="card flex w-full items-stretch overflow-hidden text-left transition hover:shadow-(--shadow-float)"
                            :class="selected?.id === ev.id && 'ring-2 ring-primary'">
                        <div class="flex w-16 shrink-0 flex-col items-center justify-center text-white" :style="`background:${ev.sport.color}`">
                            <span class="text-xl leading-none" x-text="ev.sport.emoji"></span>
                            <span class="mono mt-1 text-[10px] font-semibold uppercase" x-text="ev.date_label"></span>
                            <span class="mono text-sm font-semibold" x-text="ev.time"></span>
                        </div>
                        <div class="min-w-0 flex-1 p-3">
                            <p class="truncate text-sm font-semibold" x-text="ev.title"></p>
                            <p class="truncate text-xs text-muted" x-text="ev.venue"></p>
                            <div class="mt-2 flex items-center gap-2">
                                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full" :class="ev.slots ? 'bg-primary' : 'bg-accent'" :style="`width:${occupancy(ev)}%`"></div></div>
                                <span class="mono text-[11px]" :class="ev.slots ? 'text-primary' : 'text-accent-600'" x-text="ev.slots ? ev.slots + ' vagas' : 'lotada'"></span>
                            </div>
                        </div>
                        <div class="flex flex-col items-end justify-between p-3 pl-0">
                            <span class="mono text-[11px] text-muted" x-text="ev.distance_km + ' km'"></span>
                            <span class="mono text-[11px] font-semibold text-ink" x-text="ev.price"></span>
                        </div>
                    </button>
                </template>
            </div>
        </aside>

        {{-- Mapa --}}
        <div class="absolute inset-0 md:relative md:flex-1">
            <div x-ref="map" class="h-full w-full" role="application" aria-label="Mapa de partidas"></div>

            <div class="pointer-events-none absolute inset-x-0 top-3 z-[500] flex justify-center">
                <div x-show="loading" x-transition class="pointer-events-auto flex items-center gap-2 rounded-full bg-white px-3 py-1.5 text-xs font-semibold shadow-(--shadow-card)">
                    <span class="size-3 animate-spin rounded-full border-2 border-primary border-t-transparent"></span>Buscando partidas…
                </div>
            </div>

            <button type="button" @click="locate()" class="absolute right-3 top-28 z-[500] grid size-[38px] place-items-center rounded-xl bg-white text-deep shadow-(--shadow-card) hover:text-primary" aria-label="Minha localização" title="Minha localização">
                <x-icon name="locate" class="size-5"/>
            </button>

            {{-- card da partida selecionada --}}
            <div x-cloak x-show="selected" x-transition.opacity.scale.95 class="absolute inset-x-3 top-3 z-[1002] mx-auto max-w-sm md:bottom-6 md:top-auto">
                <template x-if="selected">
                    <div class="card overflow-hidden">
                        <div class="flex items-center gap-3 p-4 text-white" :style="`background:linear-gradient(135deg, ${selected.sport.color}, #0B2D47)`">
                            <span class="grid size-12 place-items-center rounded-2xl bg-white/15 text-2xl" x-text="selected.sport.emoji"></span>
                            <div class="min-w-0 flex-1">
                                <p class="mono text-[11px] uppercase tracking-wider opacity-80" x-text="selected.sport.name + ' · ' + selected.distance_km + ' km'"></p>
                                <p class="truncate font-semibold" x-text="selected.title"></p>
                            </div>
                            <button type="button" @click="selected = null" class="rounded-lg p-1 hover:bg-white/15" aria-label="Fechar"><x-icon name="x" class="size-5"/></button>
                        </div>
                        <div class="grid grid-cols-3 divide-x divide-line border-b border-line text-center">
                            <div class="p-2.5"><p class="kpi-label text-[10px]">Quando</p><p class="mono text-sm font-semibold" x-text="selected.date_label + ' ' + selected.time"></p></div>
                            <div class="p-2.5"><p class="kpi-label text-[10px]">Vagas</p><p class="mono text-sm font-semibold" :class="selected.slots ? 'text-primary' : 'text-accent-600'" x-text="selected.slots + '/' + selected.max"></p></div>
                            <div class="p-2.5"><p class="kpi-label text-[10px]">Valor</p><p class="mono text-sm font-semibold" x-text="selected.price"></p></div>
                        </div>
                        <div class="flex items-center gap-2 p-3">
                            <p class="min-w-0 flex-1 truncate text-xs text-muted"><span x-text="selected.venue"></span> · por <span x-text="selected.organizer"></span></p>
                            <a :href="selected.url" class="btn-primary btn-sm">Ver partida<x-icon name="chevron-right" class="size-4"/></a>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</x-layouts.app>
