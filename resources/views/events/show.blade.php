@php
    $slots = $event->availableSlots();
    $pct = min(100, round($event->occupiedSlots() / max(1, $event->max_participants) * 100));
    $inviteText = "Bora jogar? {$event->sport->emoji} {$event->title} — ".$event->starts_at->translatedFormat('l, d/m \à\s H:i')." em {$event->venue->name}. Confirme pelo SolvPlay:";
    $levels = ['all' => 'Todos os níveis', 'beginner' => 'Iniciante', 'intermediate' => 'Intermediário', 'advanced' => 'Avançado'];
@endphp
<x-layouts.app :title="$event->title" :description="$event->sport->name.' em '.$event->venue->name.' — '.$event->starts_at->translatedFormat('d/m H:i')">
    <x-slot:meta>
        <meta property="og:title" content="{{ $event->title }} · SolvPlay">
        <meta property="og:description" content="{{ $event->sport->emoji }} {{ $event->starts_at->translatedFormat('l, d/m \à\s H:i') }} — {{ $event->venue->name }}. {{ $slots }} vagas.">
        <meta property="og:type" content="website">
    </x-slot:meta>

    <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="btn-ghost btn-sm -ml-2 mb-3"><x-icon name="arrow-left" class="size-4"/>Voltar</a>

    <div class="grid gap-5 lg:grid-cols-[1fr_360px]">
        {{-- Mobile: blocos viram itens do grid (inscrição logo após o topo); desktop: duas colunas --}}
        <div class="contents lg:block lg:space-y-5">
            {{-- Hero --}}
            <section class="card relative order-1 overflow-hidden animate-fade-up">
                <div class="relative p-5 text-white sm:p-7" style="background: linear-gradient(135deg, {{ $event->sport->color }} 0%, #0B2D47 100%)">
                    <div class="absolute -right-6 -top-6 text-[9rem] leading-none opacity-15 select-none">{{ $event->sport->emoji }}</div>
                    <div class="relative">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="badge bg-white/15 text-white ring-0">{{ $event->sport->emoji }} {{ $event->sport->name }}</span>
                            <span class="badge bg-white/15 text-white ring-0">{{ $levels[$event->skill_level] ?? '' }}</span>
                            @if($event->visibility === 'private')<span class="badge bg-white/15 text-white ring-0"><x-icon name="lock" class="size-3"/> Privada</span>@endif
                            @if($event->status->value === 'in_progress')<span class="badge bg-accent text-white ring-0"><span class="live-dot bg-white"></span> Ao vivo</span>@endif
                        </div>
                        <h1 class="mt-3 text-2xl text-white sm:text-3xl">{{ $event->title }}</h1>
                        <p class="mt-1 text-sm text-white/75">Organizado por <a href="{{ route('players.show', $event->organizer) }}" class="font-semibold text-white underline-offset-2 hover:underline">{{ $event->organizer->name }}</a></p>
                    </div>
                </div>
                <div class="grid grid-cols-2 divide-line border-line sm:grid-cols-4 sm:divide-x">
                    <div class="border-b border-r border-line p-4 sm:border-0"><p class="kpi-label">Data</p><p class="mt-1 font-semibold capitalize">{{ $event->starts_at->translatedFormat('D, d M') }}</p></div>
                    <div class="border-b border-line p-4 sm:border-0"><p class="kpi-label">Horário</p><p class="mono mt-1 font-semibold">{{ $event->starts_at->format('H:i') }}{{ $event->ends_at ? '–'.$event->ends_at->format('H:i') : '' }}</p></div>
                    <div class="border-r border-line p-4 sm:border-0"><p class="kpi-label">Formato</p><p class="mono mt-1 font-semibold">{{ $event->players_per_team }} x {{ $event->players_per_team }}</p></div>
                    <div class="p-4"><p class="kpi-label">Valor</p><p class="mono mt-1 font-semibold">{{ $event->price_cents ? \App\Support\Money::brl($event->price_cents) : 'Grátis' }}</p></div>
                </div>
            </section>

            @if($event->description || $event->rules)
                <section class="card card-pad order-3 space-y-4">
                    @if($event->description)
                        <div><h2 class="text-base">Sobre a partida</h2><p class="mt-1.5 whitespace-pre-line text-sm text-muted">{{ $event->description }}</p></div>
                    @endif
                    @if($event->rules)
                        <div><h2 class="flex items-center gap-2 text-base"><x-icon name="list" class="size-4 text-primary"/>Regras</h2>
                            <ul class="mt-2 space-y-1.5">
                                @foreach(preg_split('/\r?\n/', trim($event->rules)) as $rule)
                                    @if(trim($rule))<li class="flex gap-2 text-sm text-muted"><x-icon name="check" class="mt-0.5 size-4 shrink-0 text-emerald-600"/>{{ $rule }}</li>@endif
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </section>
            @endif

            {{-- Jogadores --}}
            <section class="card card-pad order-4">
                <div class="flex items-center justify-between">
                    <h2 class="text-base">Quem vai <span class="mono text-sm text-muted">({{ $players->count() }}/{{ $event->max_participants }})</span></h2>
                    @if($event->status->value === 'in_progress')<a href="{{ route('events.live', $event) }}" class="btn-accent btn-sm"><span class="live-dot bg-white"></span>Placar ao vivo</a>@endif
                </div>
                @if($players->isEmpty())
                    <x-empty icon="users" title="Ninguém confirmado ainda" text="Seja o primeiro a garantir sua vaga!"/>
                @else
                    <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                        @foreach($players as $p)
                            <li class="flex items-center gap-3 rounded-xl bg-surface px-3 py-2">
                                <x-avatar :user="$p->user" :name="$p->display_name" size="size-8"/>
                                <span class="min-w-0 flex-1 truncate text-sm font-medium">{{ $p->display_name }}</span>
                                @if($p->arrival_order)<span class="mono rounded-md bg-white px-1.5 py-0.5 text-[11px] font-semibold text-primary" title="Ordem de chegada">#{{ $p->arrival_order }}</span>@endif
                                @if($p->status->value === 'confirmed')<x-icon name="check" class="size-4 text-emerald-600"/>@endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if($waitlist->isNotEmpty())
                    <p class="mt-4 text-xs text-muted"><span class="font-semibold">Lista de espera:</span> {{ $waitlist->map->display_name->join(', ') }}</p>
                @endif
            </section>
        </div>

        {{-- Coluna de ação --}}
        <aside class="contents lg:sticky lg:top-24 lg:block lg:space-y-4 lg:self-start">
            <div class="card card-pad order-2 animate-fade-up">
                <div class="flex items-end justify-between">
                    <div><p class="kpi-label">Vagas</p><p class="kpi-value {{ $slots ? 'text-primary' : 'text-accent-600' }}">{{ $slots }}<span class="text-base text-muted">/{{ $event->max_participants }}</span></p></div>
                    <x-badge :color="$event->status->color()">{{ $event->status->label() }}</x-badge>
                </div>
                <div class="mt-3 h-2 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full {{ $slots ? 'bg-primary' : 'bg-accent' }} transition-all" style="width: {{ $pct }}%"></div></div>

                <div class="mt-5 space-y-2">
                    @if($canManage)
                        <a href="{{ route('organizer.events.manage', $event) }}" class="btn-deep w-full"><x-icon name="settings" class="size-4"/>Gerenciar partida</a>
                    @endif

                    @guest
                        <a href="{{ route('login') }}" class="btn-primary btn-lg w-full">Entrar para participar</a>
                    @else
                        @if(! $participation || in_array($participation->status->value, ['cancelled']))
                            @if($event->acceptsRequests() && ! $event->isOwnedBy(auth()->user()))
                                <form method="POST" action="{{ route('participations.store', $event) }}">@csrf
                                    <button class="btn-primary btn-lg w-full">{{ $slots ? ($event->auto_approve ? 'Quero jogar!' : 'Pedir para participar') : 'Entrar na lista de espera' }}</button>
                                </form>
                                @unless($event->auto_approve)<p class="text-center text-xs text-muted">O organizador aprova os pedidos manualmente.</p>@endunless
                            @elseif(! $event->isOwnedBy(auth()->user()))
                                <p class="rounded-xl bg-surface p-3 text-center text-sm text-muted">Inscrições encerradas.</p>
                            @endif
                        @else
                            <div class="rounded-xl bg-surface p-3 text-center">
                                <x-badge :color="$participation->status->color()">{{ $participation->status->label() }}</x-badge>
                                @if($participation->arrival_order)<p class="mono mt-1 text-xs text-muted">Chegada nº {{ $participation->arrival_order }}</p>@endif
                            </div>
                            @if($participation->status->value === 'approved')
                                <form method="POST" action="{{ route('participations.confirm', $participation) }}">@csrf<button class="btn-accent w-full"><x-icon name="check" class="size-4"/>Confirmar presença</button></form>
                            @endif
                            @if(in_array($participation->status->value, ['requested', 'approved', 'confirmed', 'waitlist']) && $event->isEditable() && $event->status->value !== 'in_progress')
                                <form method="POST" action="{{ route('participations.destroy', $participation) }}" x-data x-confirm="'Cancelar sua participação?'">@csrf @method('DELETE')
                                    <button class="btn-ghost w-full text-red-600 hover:bg-red-50 hover:text-red-700">Cancelar participação</button>
                                </form>
                            @endif
                        @endif
                    @endguest

                    @if($event->report)
                        <a href="{{ route('reports.show', $event->report) }}" class="btn-accent w-full"><x-icon name="trophy" class="size-4"/>Ver relatório da partida</a>
                    @endif
                </div>
            </div>

            <div class="card order-5 overflow-hidden">
                <div x-data="miniMap({ lat: {{ $event->lat }}, lng: {{ $event->lng }}, emoji: @js($event->sport->emoji), color: @js($event->sport->color) })" class="h-44 w-full"></div>
                <div class="p-4">
                    <p class="font-semibold">{{ $event->venue->name }}</p>
                    <p class="text-sm text-muted">{{ collect([$event->venue->address, $event->venue->city])->filter()->join(' · ') }}</p>
                    <a href="https://www.google.com/maps/dir/?api=1&destination={{ $event->lat }},{{ $event->lng }}" target="_blank" rel="noopener" class="btn-outline btn-sm mt-3"><x-icon name="pin" class="size-4"/>Como chegar</a>
                </div>
            </div>

            <div class="card card-pad order-6">
                <p class="text-sm font-semibold">Chame a galera</p>
                <div class="mt-3 grid grid-cols-2 gap-2">
                    <a href="https://wa.me/?text={{ rawurlencode($inviteText.' '.route('events.show', $event)) }}" target="_blank" rel="noopener" class="btn w-full bg-[#25D366] text-white hover:brightness-95"><x-icon name="whatsapp" class="size-4"/>WhatsApp</a>
                    <button type="button" x-data x-copy="@js(route('events.show', $event))" class="btn-outline w-full"><x-icon name="copy" class="size-4"/>Copiar link</button>
                </div>
            </div>
        </aside>
    </div>
</x-layouts.app>
