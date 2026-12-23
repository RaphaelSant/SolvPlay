@php
    $ph = '__ID__';
    $urls = [
        'state' => route('organizer.events.state', $event),
        'participant' => route('organizer.participants.action', ['participant' => $ph, 'action' => '__ACTION__']),
        'guest' => route('organizer.participants.guest', $event),
        'self' => route('organizer.participants.self', $event),
        'build' => route('organizer.teams.build', $event),
        'move' => route('organizer.teams.move', $event),
        'lock' => route('organizer.teams.lock', $event),
        'team' => route('organizer.teams.rename', $ph),
        'round' => route('organizer.games.round', $event),
        'next' => route('organizer.games.next', $event),
        'start' => route('organizer.games.start', $ph),
        'play' => route('organizer.games.play', $ph),
        'playDestroy' => route('organizer.games.play.destroy', $ph),
        'finish' => route('organizer.games.finish', $ph),
        'reopen' => route('organizer.games.reopen', $ph),
        'gameDestroy' => route('organizer.games.destroy', $ph),
        'finishEvent' => route('organizer.events.finish', $event),
        'drawRule' => route('organizer.events.draw-rule', $event),
        'liveLink' => route('organizer.events.live-link', $event),
        'tvPair' => route('tv.pair.store'),
        'managers' => route('organizer.managers.store', $event),
        'managerDestroy' => route('organizer.managers.destroy', [$event, $ph]),
        'timer' => route('organizer.games.timer', $ph),
        'substitute' => route('organizer.games.substitute', $ph),
        'late' => route('organizer.teams.late', [$event, $ph]),
    ];
    $isOwner = auth()->user()->can('own', $event);
    $scoreLabel = $event->sport->score_label;
    $isBasket = $event->sport->slug === 'basquete';
@endphp
<x-layouts.app :title="'Gerenciar — '.$event->title">
    <div x-data="managePanel({ state: @js($state), urls: @js($urls) })" class="space-y-5">

        {{-- Cabeçalho --}}
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                @if(auth()->user()->isOrganizer() || auth()->user()->isSuperadmin())
                    <a href="{{ route('organizer.dashboard') }}" class="text-xs font-semibold text-primary">← Painel do organizador</a>
                @else
                    <a href="{{ route('dashboard') }}" class="text-xs font-semibold text-primary">← Meu painel</a>
                @endif
                <h1 class="mt-1 flex items-center gap-2 text-xl sm:text-2xl"><span>{{ $event->sport->emoji }}</span><span class="line-clamp-2 sm:truncate">{{ $event->title }}</span></h1>
                <p class="text-sm text-muted"><span class="capitalize">{{ $event->starts_at->translatedFormat('D, d/m') }}</span> · <span class="mono">{{ $event->starts_at->format('H:i') }}</span> · {{ $event->venue->name }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="badge ring-1 ring-inset bg-primary-50 text-primary ring-primary/15" x-text="state.event.status_label"></span>
                <a href="{{ route('events.show', $event) }}" class="btn-outline btn-sm"><x-icon name="eye" class="size-4"/>Página</a>
                <a href="{{ route('events.live', $event) }}" target="_blank" class="btn-outline btn-sm"><x-icon name="external" class="size-4"/>Telão</a>
                <button type="button" @click="openLiveShare()" class="btn-outline btn-sm"><x-icon name="share" class="size-4"/>Compartilhar telão</button>
                @if($isOwner && $event->isEditable())
                    <a href="{{ route('organizer.events.edit', $event) }}" class="btn-outline btn-sm"><x-icon name="edit" class="size-4"/>Editar</a>
                @endif
                @if($event->report)
                    <a href="{{ route('reports.show', $event->report) }}" class="btn-accent btn-sm"><x-icon name="trophy" class="size-4"/>Relatório</a>
                @endif
            </div>
        </div>

        {{-- Feedback do organizador (partida finalizada, ainda sem resposta) --}}
        <template x-if="state.event.status === 'finished' && !state.feedback.given">
            <div>@include('partials.feedback.organizer', ['url' => route('organizer.events.feedback', $event), 'open' => false, 'onState' => '(s) => setState(s)'])</div>
        </template>

        {{-- KPIs --}}
        <div class="grid grid-cols-4 gap-2 sm:gap-3">
            <div class="card px-2 py-3 text-center sm:p-5 sm:text-left"><p class="truncate text-[10px] font-medium uppercase tracking-wider text-muted sm:text-xs"><span class="sm:hidden">Vagas</span><span class="hidden sm:inline">Vagas ocupadas</span></p><p class="mono mt-1 text-lg font-semibold sm:text-3xl"><span x-text="state.event.occupied"></span><span class="text-xs text-muted sm:text-base" x-text="'/' + state.event.max"></span></p></div>
            <div class="card px-2 py-3 text-center sm:p-5 sm:text-left"><p class="truncate text-[10px] font-medium uppercase tracking-wider text-muted sm:text-xs">Chegaram</p><p class="mono mt-1 text-lg font-semibold text-emerald-600 sm:text-3xl" x-text="count('arrived')"></p></div>
            <div class="card px-2 py-3 text-center sm:p-5 sm:text-left"><p class="truncate text-[10px] font-medium uppercase tracking-wider text-muted sm:text-xs">Pendentes</p><p class="mono mt-1 text-lg font-semibold text-accent-600 sm:text-3xl" x-text="count('pending')"></p></div>
            <div class="card px-2 py-3 text-center sm:p-5 sm:text-left"><p class="truncate text-[10px] font-medium uppercase tracking-wider text-muted sm:text-xs">Jogos</p><p class="mono mt-1 text-lg font-semibold sm:text-3xl" x-text="state.live.totals.games"></p></div>
        </div>

        {{-- Barra fixa do jogo atual (visível em todas as abas) --}}
        <template x-if="current">
            <div class="sticky top-14 z-[900] -mx-4 border-y px-4 py-2 shadow-sm backdrop-blur-md sm:top-16 sm:mx-0 sm:rounded-2xl sm:border" :class="timeUp ? 'border-red-200 bg-red-50/95' : 'border-line bg-white/95'">
                <div class="flex items-center gap-2">
                    <button type="button" @click="tab = 'games'; $nextTick(() => window.scrollTo({ top: 0, behavior: 'smooth' }))" class="flex min-w-0 flex-1 items-center gap-2 text-left">
                        <span class="mono shrink-0 text-[11px] text-muted" x-text="'J' + current.sequence"></span>
                        <span class="size-2.5 shrink-0 rounded-full" :style="`background:${current.home.color}`"></span>
                        <span class="mono shrink-0 text-lg font-semibold tabular-nums" x-text="current.home.score + ' x ' + current.away.score"></span>
                        <span class="size-2.5 shrink-0 rounded-full" :style="`background:${current.away.color}`"></span>
                        <span class="ml-auto shrink-0 text-[11px] font-semibold" :class="current.status === 'live' ? 'text-accent' : 'text-muted'" x-text="current.status === 'live' ? (clock?.paused ? 'pausado' : (timeUp ? 'esgotado' : 'ao vivo')) : 'aguardando'"></span>
                    </button>
                    <span class="mono shrink-0 text-2xl font-semibold tabular-nums" x-show="current.status !== 'scheduled' || current.timer.duration" :class="timeUp ? 'animate-pulse text-red-600' : (clock?.paused ? 'text-muted' : 'text-ink')" x-text="clockText"></span>
                    <button type="button" x-show="current.status === 'live' && !clock?.paused" @click="timerAction('pause')" :disabled="busy" class="btn-outline btn-icon shrink-0" aria-label="Pausar cronômetro"><x-icon name="pause" class="size-4"/></button>
                    <button type="button" x-show="current.status === 'live' && clock?.paused" @click="timerAction('resume')" :disabled="busy" class="btn-primary btn-icon shrink-0" aria-label="Retomar cronômetro"><x-icon name="play" class="size-4"/></button>
                    <button type="button" x-show="current.status === 'scheduled'" @click="tab = 'games'" class="btn-primary btn-sm shrink-0">Ver jogo</button>
                </div>
            </div>
        </template>

        {{-- Abas --}}
        <div class="grid grid-cols-4 gap-1 rounded-2xl bg-line/50 p-1 sm:inline-flex">
            <button type="button" @click="tab = 'participants'" class="tab flex flex-col items-center gap-0.5 px-1 text-[11px] sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm" :class="tab === 'participants' && 'tab-on'"><span>👥</span><span class="sm:hidden">Lista</span><span class="hidden sm:inline">Participantes</span></button>
            <button type="button" @click="tab = 'teams'" class="tab flex flex-col items-center gap-0.5 px-1 text-[11px] sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm" :class="tab === 'teams' && 'tab-on'"><span>👕</span>Times</button>
            <button type="button" @click="tab = 'games'" class="tab flex flex-col items-center gap-0.5 px-1 text-[11px] sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm" :class="tab === 'games' && 'tab-on'"><span>⏱️</span><span class="flex items-center gap-1"><span x-show="current?.status === 'live'" class="live-dot"></span>Jogos</span></button>
            <button type="button" @click="tab = 'stats'" class="tab flex flex-col items-center gap-0.5 px-1 text-[11px] sm:flex-row sm:gap-1.5 sm:px-4 sm:text-sm" :class="tab === 'stats' && 'tab-on'"><span>📊</span><span class="sm:hidden">Números</span><span class="hidden sm:inline">Estatísticas</span></button>
        </div>

        {{-- ================= PARTICIPANTES ================= --}}
        <section x-show="tab === 'participants'" class="grid gap-5 lg:grid-cols-[1fr_320px]">
            <div class="card">
                <div class="flex flex-wrap items-center gap-1.5 border-b border-line p-3">
                    @foreach(['all' => 'Todos', 'pending' => 'Pendentes', 'in' => 'Confirmados', 'arrived' => 'Chegaram', 'out' => 'Recusados'] as $k => $l)
                        <button type="button" @click="filter = '{{ $k }}'" class="chip py-1 text-xs" :class="filter === '{{ $k }}' && 'chip-on'">{{ $l }}
                            @if(in_array($k, ['pending', 'in', 'arrived']))<span class="mono" x-text="count('{{ $k }}')"></span>@endif
                        </button>
                    @endforeach
                    <button type="button" x-show="state.event.price_cents > 0" @click="filter = 'unpaid'" class="chip py-1 text-xs" :class="filter === 'unpaid' && 'chip-on'">Falta pagar <span class="mono" x-text="count('unpaid')"></span></button>
                </div>
                <ul class="divide-y divide-line">
                    <template x-for="p in participants" :key="p.id">
                        <li class="flex flex-wrap items-center gap-3 px-3 py-3 sm:px-4">
                            <button type="button" x-show="['approved','confirmed'].includes(p.status)" @click="p.checked_in ? participantAction(p, 'undo-checkin') : participantAction(p, 'checkin')"
                                    class="mono grid size-11 shrink-0 place-items-center rounded-xl border-2 text-sm font-semibold transition active:scale-95"
                                    :class="p.checked_in ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-dashed border-line text-muted hover:border-primary hover:text-primary'"
                                    :title="p.checked_in ? 'Desfazer chegada' : 'Registrar chegada'">
                                <span x-text="p.checked_in ? '#' + p.arrival_order : '✓'"></span>
                            </button>
                            <span x-show="!['approved','confirmed'].includes(p.status)" class="grid size-11 shrink-0 place-items-center rounded-xl bg-surface text-lg">⏳</span>
                            <div class="min-w-0 flex-1">
                                <p class="flex items-center gap-1.5 truncate text-sm font-semibold">
                                    <template x-if="p.user_url"><a :href="p.user_url" class="hover:text-primary" x-text="p.name"></a></template>
                                    <template x-if="!p.user_url"><span x-text="p.name"></span></template>
                                    <span x-show="p.guest" class="badge bg-slate-100 text-muted">avulso</span>
                                    <span x-show="p.left" class="badge bg-red-50 text-red-700">foi embora</span>
                                    <span x-show="p.paid && state.event.price_cents > 0" class="badge bg-emerald-50 text-emerald-700">pago</span>
                                    <span x-show="p.queue_pos" class="badge bg-amber-50 text-amber-700" x-text="'na fila · ' + p.queue_pos + 'º'"></span>
                                    <button type="button" x-show="state.event.teams_locked && !p.team_id && !p.left && !p.queue_pos && ['approved','confirmed'].includes(p.status)" @click="lateModal = p" class="badge bg-primary/10 text-primary">encaixar</button>
                                </p>
                                <p class="flex items-center gap-2 text-xs text-muted">
                                    <span x-text="p.status_label"></span>
                                    <span x-show="p.checked_in_at" class="mono" x-text="'chegou ' + p.checked_in_at"></span>
                                    <span x-show="p.team_id" class="inline-flex items-center gap-1"><span class="size-2 rounded-full" :style="`background:${teamById(p.team_id)?.color}`"></span><span x-text="teamById(p.team_id)?.name"></span></span>
                                </p>
                            </div>
                            <div class="flex items-center gap-0.5" title="Nível (usado no sorteio equilibrado)">
                                <template x-for="n in 5"><button type="button" @click="participantAction(p, 'rating', { rating: n })" class="text-sm leading-none transition hover:scale-125" :class="n <= p.rating ? 'text-accent' : 'text-line'">★</button></template>
                            </div>
                            <div class="flex gap-1">
                                <template x-if="state.event.price_cents > 0 && ['approved','confirmed'].includes(p.status)">
                                    <button type="button" @click="participantAction(p, p.paid ? 'unpaid' : 'paid')" :disabled="busy" class="btn-sm btn rounded-lg border px-2 text-base leading-none transition"
                                            :class="p.paid ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-dashed border-line grayscale opacity-60 hover:opacity-100 hover:grayscale-0'"
                                            :title="p.paid ? 'Pago — toque para desmarcar' : 'Marcar como pago'" :aria-label="p.paid ? 'Desmarcar pagamento' : 'Marcar como pago'">💰</button>
                                </template>
                                <template x-if="['requested','waitlist'].includes(p.status)">
                                    <button type="button" @click="participantAction(p, 'approve')" class="btn-primary btn-sm"><x-icon name="check" class="size-3.5"/>Aprovar</button>
                                </template>
                                <template x-if="!['rejected','cancelled'].includes(p.status) && !p.guest">
                                    <button type="button" @click="confirm('Recusar ' + p.name + '?') && participantAction(p, 'reject')" class="btn-ghost btn-sm text-red-600 hover:bg-red-50" title="Recusar"><x-icon name="x" class="size-3.5"/></button>
                                </template>
                                <template x-if="p.guest">
                                    <button type="button" @click="confirm('Remover ' + p.name + '?') && participantAction(p, 'remove')" class="btn-ghost btn-sm text-red-600 hover:bg-red-50" title="Remover"><x-icon name="trash" class="size-3.5"/></button>
                                </template>
                            </div>
                        </li>
                    </template>
                    <li x-show="!participants.length" class="p-8 text-center text-sm text-muted">Ninguém por aqui ainda.</li>
                </ul>
            </div>

            <div class="space-y-4">
                <div x-show="state.event.price_cents > 0" class="card card-pad space-y-3">
                    <div class="flex items-baseline justify-between gap-2">
                        <p class="text-sm font-semibold">💰 Pagamentos</p>
                        <p class="mono text-xs text-muted"><span x-text="state.payments.paid"></span>/<span x-text="state.payments.total"></span> pagaram</p>
                    </div>
                    <p class="mono text-lg font-semibold"><span class="text-emerald-600" x-text="brl(state.payments.collected_cents)"></span> <span class="text-sm text-muted">de <span x-text="brl(state.payments.expected_cents)"></span></span></p>
                    <div class="h-2 overflow-hidden rounded-full bg-line"><div class="h-full rounded-full bg-emerald-500 transition-all" :style="`width:${state.payments.total ? state.payments.paid * 100 / state.payments.total : 0}%`"></div></div>
                    <button type="button" @click="chargeOpen = true" :disabled="!state.payments.total" class="btn-accent w-full"><x-icon name="share" class="size-4"/>Cobrar no grupo</button>
                </div>
                <button type="button" x-show="!['finished','cancelled'].includes(state.event.status)" @click="whatsapp(reminderText)" class="btn w-full bg-[#25D366] text-white hover:brightness-95"><x-icon name="whatsapp" class="size-4"/>Lembrar no WhatsApp</button>
                <div class="card card-pad">
                    <p class="text-sm font-semibold">Check-in = ordem de chegada</p>
                    <p class="mt-1 text-xs text-muted">Toque no quadrado de cada jogador quando ele chegar. O número registra a ordem usada na divisão dos times.</p>
                </div>
                <form @submit.prevent="addGuest()" class="card card-pad space-y-2">
                    <label class="label" for="guest">Adicionar avulso (sem conta)</label>
                    <div class="flex gap-2"><input id="guest" x-model="guestName" maxlength="80" placeholder="Nome" class="input"><button class="btn-primary btn-icon" :disabled="busy" aria-label="Adicionar"><x-icon name="plus"/></button></div>
                </form>
                <button type="button" @click="act(urls.self)" class="btn-outline w-full"><x-icon name="user" class="size-4"/>Me incluir na lista</button>

                {{-- Co-organizadores --}}
                <div class="card">
                    <div class="border-b border-line px-4 py-3">
                        <p class="text-sm font-semibold">Organização</p>
                        <p class="text-xs text-muted">Co-organizadores cuidam da lista, check-in, times e placar. Só o dono edita ou cancela a partida.</p>
                    </div>
                    <ul class="divide-y divide-line text-sm">
                        <li class="flex items-center gap-2 px-4 py-2.5"><x-icon name="flag" class="size-4 shrink-0 text-accent"/><span class="min-w-0 flex-1 truncate font-medium" x-text="state.organization.owner"></span><span class="badge bg-accent/10 text-accent">Dono</span></li>
                        <template x-for="m in state.organization.managers" :key="m.id">
                            <li class="flex items-center gap-2 px-4 py-2.5">
                                <x-icon name="user" class="size-4 shrink-0 text-primary"/>
                                <span class="min-w-0 flex-1"><span class="block truncate font-medium" x-text="m.name"></span><span class="mono block truncate text-[11px] text-muted" x-text="m.email"></span></span>
                                <button type="button" x-show="state.organization.is_owner" @click="removeManager(m)" :disabled="busy" class="text-muted hover:text-red-600" aria-label="Remover"><x-icon name="trash" class="size-4"/></button>
                                <button type="button" x-show="!state.organization.is_owner && m.id === state.organization.me" @click="removeManager(m)" :disabled="busy" class="btn-ghost btn-sm text-red-600">Sair</button>
                            </li>
                        </template>
                    </ul>
                    <form x-show="state.organization.is_owner" @submit.prevent="addManager()" class="space-y-2 border-t border-line p-4">
                        <label class="label" for="manager-email">Adicionar co-organizador</label>
                        <div class="flex gap-2"><input id="manager-email" type="email" x-model="managerEmail" maxlength="190" placeholder="E-mail da conta no SolvPlay" class="input" autocomplete="off"><button class="btn-primary btn-icon" :disabled="busy" aria-label="Adicionar"><x-icon name="plus"/></button></div>
                        <p class="text-[11px] text-muted">A pessoa precisa ter conta no SolvPlay. Ela recebe um aviso e o link do painel.</p>
                    </form>
                </div>
            </div>
        </section>

        {{-- ================= TIMES ================= --}}
        <section x-show="tab === 'teams'" x-cloak class="space-y-5">
            <div class="card card-pad" x-show="!state.event.teams_locked">
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-full min-w-0 lg:w-auto lg:flex-1">
                        <p class="label">Como dividir os times?</p>
                        <div class="grid grid-cols-2 gap-2 xl:grid-cols-4">
                            <label class="cursor-pointer rounded-2xl border-2 p-3 transition" :class="buildMode === 'pelada' ? 'border-primary bg-primary-50' : 'border-line'">
                                <input type="radio" value="pelada" x-model="buildMode" class="sr-only"><span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="refresh" class="size-4 text-primary"/>Pelada</span><span class="mt-0.5 block text-xs text-muted">Times de <span x-text="state.event.players_per_team"></span> por chegada. Quem perde completa o time incompleto.</span>
                            </label>
                            <label class="cursor-pointer rounded-2xl border-2 p-3 transition" :class="buildMode === 'arrival' ? 'border-primary bg-primary-50' : 'border-line'">
                                <input type="radio" value="arrival" x-model="buildMode" class="sr-only"><span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="sort" class="size-4 text-primary"/>Ordem de chegada</span><span class="mt-0.5 block text-xs text-muted">Alterna 1º→A, 2º→B, 3º→C…</span>
                            </label>
                            <label class="cursor-pointer rounded-2xl border-2 p-3 transition" :class="buildMode === 'random' ? 'border-primary bg-primary-50' : 'border-line'">
                                <input type="radio" value="random" x-model="buildMode" class="sr-only"><span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="shuffle" class="size-4 text-primary"/>Sorteio aleatório</span><span class="mt-0.5 block text-xs text-muted">Embaralha e distribui.</span>
                            </label>
                            <label @class(['rounded-2xl border-2 p-3 transition', 'cursor-pointer' => $canBalanced, 'opacity-60' => ! $canBalanced]) :class="buildMode === 'balanced' ? 'border-primary bg-primary-50' : 'border-line'">
                                <input type="radio" value="balanced" x-model="buildMode" class="sr-only" @disabled(! $canBalanced)><span class="flex items-center gap-2 text-sm font-semibold"><x-icon name="scale" class="size-4 text-primary"/>Equilibrado {{ $canBalanced ? '' : '· Pro' }}</span><span class="mt-0.5 block text-xs text-muted">Usa nível ★ e histórico.</span>
                            </label>
                        </div>
                    </div>
                    <div class="w-24 shrink-0 sm:w-28" x-show="buildMode !== 'pelada'">
                        <label class="label" for="nteams">Nº de times</label>
                        <input id="nteams" type="number" min="2" max="8" x-model.number="buildTeams" class="input mono">
                    </div>
                    <button type="button" @click="buildTeamsNow()" :disabled="busy" class="btn-accent flex-1 lg:flex-none"><x-icon name="zap" class="size-4"/>Montar times</button>
                </div>
                <p class="mt-3 text-xs text-muted"><b class="mono text-ink" x-text="state.event.eligible"></b> jogadores elegíveis (com check-in; se ninguém fez check-in, todos os confirmados). Sugestão: <b class="mono text-ink" x-text="state.event.suggested_teams"></b> times de <span x-text="state.event.players_per_team"></span>.</p>
            </div>

            <div x-show="!state.teams.length" class="card"><x-empty icon="users" title="Times ainda não montados" text="Registre as chegadas e escolha como dividir."/></div>

            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" x-show="state.teams.length">
                <template x-for="t in state.teams" :key="t.id">
                    <div class="card overflow-hidden" @dragover.prevent @drop.prevent="moveTo(t.id)">
                        <div class="flex items-center gap-2 px-4 py-3 text-white" :style="`background:${t.color}`">
                            <template x-if="editingTeam?.id !== t.id">
                                <button type="button" @click="!state.event.teams_locked && (editingTeam = { id: t.id, name: t.name })" class="flex-1 truncate text-left font-semibold" x-text="t.name"></button>
                            </template>
                            <template x-if="editingTeam?.id === t.id">
                                <input x-model="editingTeam.name" @keydown.enter="renameTeam(t)" @blur="renameTeam(t)" x-init="$nextTick(() => $el.focus())" class="min-w-0 flex-1 rounded-lg bg-white/20 px-2 py-0.5 font-semibold text-white outline-none placeholder:text-white/60">
                            </template>
                            <span class="mono text-xs opacity-80" x-text="t.members.length"></span>
                        </div>
                        <ul class="min-h-24 divide-y divide-line/70">
                            <template x-for="m in t.members" :key="m.id">
                                <li class="flex items-center gap-2 px-3 py-2 text-sm" :draggable="!state.event.teams_locked" @dragstart="dragId = m.id" :class="!state.event.teams_locked && 'cursor-grab'">
                                    <x-icon name="grip" class="size-3.5 text-muted/50" x-show="!state.event.teams_locked"/>
                                    <span class="mono w-6 text-[11px] text-muted" x-text="m.arrival_order ? '#' + m.arrival_order : '–'"></span>
                                    <span class="flex-1 truncate font-medium" x-text="m.name"></span>
                                    <span class="text-[10px] text-accent" x-text="'★'.repeat(m.rating)"></span>
                                    <select x-show="!state.event.teams_locked" @change="moveTo(+$event.target.value, m.id)" class="w-6 cursor-pointer appearance-none bg-transparent text-center text-muted sm:hidden" aria-label="Mover para">
                                        <option value="">⇄</option>
                                        <template x-for="o in state.teams.filter(x => x.id !== t.id)" :key="o.id"><option :value="o.id" x-text="o.name"></option></template>
                                    </select>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
            </div>

            <div x-show="(state.event.teams_locked ? lateList.length : unassigned.length) && state.teams.length" class="card card-pad">
                <template x-if="state.event.teams_locked">
                    <div>
                        <p class="text-sm font-semibold">Chegou atrasado / fila de espera <span class="mono text-muted" x-text="'(' + lateList.length + ')'"></span></p>
                        <p class="text-xs text-muted">Times fechados: encaixe quem chegou depois.</p>
                        <ul class="mt-2 divide-y divide-line">
                            <template x-for="p in lateList" :key="p.id">
                                <li class="flex items-center gap-2 py-2 text-sm">
                                    <span class="flex-1 truncate font-medium" x-text="p.short"></span>
                                    <span x-show="p.queue_pos" class="badge bg-amber-50 text-amber-700" x-text="'na fila · ' + p.queue_pos + 'º'"></span>
                                    <button type="button" x-show="!p.queue_pos" @click="lateModal = p" class="btn-primary btn-sm">Encaixar</button>
                                </li>
                            </template>
                        </ul>
                    </div>
                </template>
                <p x-show="!state.event.teams_locked" class="text-sm font-semibold">Sem time <span class="mono text-muted" x-text="'(' + unassigned.length + ')'"></span></p>
                <div x-show="!state.event.teams_locked" class="mt-2 flex flex-wrap gap-2">
                    <template x-for="p in unassigned" :key="p.id">
                        <span class="chip cursor-grab" draggable="true" @dragstart="dragId = p.id">
                            <span x-text="p.short"></span>
                            <select @change="moveTo(+$event.target.value, p.id)" class="bg-transparent text-xs text-primary outline-none" x-show="!state.event.teams_locked">
                                <option value="">+ time</option>
                                <template x-for="o in state.teams" :key="o.id"><option :value="o.id" x-text="o.name"></option></template>
                            </select>
                        </span>
                    </template>
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2" x-show="state.teams.length">
                <p class="mr-auto text-xs text-muted" x-show="!state.event.teams_locked">Arraste jogadores entre times (ou use ⇄ no celular). Toque no nome do time para renomear.</p>
                <button type="button" x-show="!state.event.teams_locked" @click="lockTeams(true)" :disabled="busy" class="btn-deep"><x-icon name="lock" class="size-4"/>Fechar times e começar</button>
                <button type="button" x-show="state.event.teams_locked && !state.live.games.length" @click="lockTeams(false)" :disabled="busy" class="btn-outline"><x-icon name="unlock" class="size-4"/>Reabrir times</button>
            </div>
        </section>

        {{-- ================= JOGOS ================= --}}
        <section x-show="tab === 'games'" x-cloak class="space-y-5">
            <div x-show="!state.event.teams_locked" class="card"><x-empty icon="lock" title="Feche os times primeiro" text="Monte e feche os times na aba Times para começar a registrar os jogos."><button type="button" @click="tab = 'teams'" class="btn-primary btn-sm">Ir para Times</button></x-empty></div>

            <template x-if="state.event.teams_locked">
                <div class="grid gap-5 lg:grid-cols-[1.3fr_1fr]">
                    <div class="space-y-5">
                        {{-- placar atual --}}
                        <template x-if="current">
                            <div class="card overflow-hidden">
                                <div class="flex items-center justify-between bg-deep px-4 py-2.5 text-xs text-white/80">
                                    <span class="mono" x-text="'JOGO ' + current.sequence"></span>
                                    <span class="flex items-center gap-1.5 font-semibold" :class="current.status === 'live' && 'text-accent'"><span x-show="current.status === 'live'" class="live-dot"></span><span x-text="current.status_label"></span></span>
                                </div>
                                <div class="flex flex-wrap items-center justify-center gap-x-3 gap-y-2 border-b px-4 py-3 transition" x-show="current.status !== 'scheduled' || current.timer.duration" :class="timeUp ? 'border-red-200 bg-red-50' : 'border-line'">
                                    <p class="mono text-5xl font-semibold tabular-nums" :class="timeUp ? 'animate-pulse text-red-600' : (clock?.paused ? 'text-muted' : 'text-ink')"><span x-text="clockText"></span></p>
                                    <div class="flex items-center gap-1" x-show="current.status === 'live'">
                                        <button type="button" x-show="!clock?.paused" @click="timerAction('pause')" :disabled="busy" class="btn-outline btn-icon" aria-label="Pausar cronômetro"><x-icon name="pause" class="size-4"/></button>
                                        <button type="button" x-show="clock?.paused" @click="timerAction('resume')" :disabled="busy" class="btn-primary btn-icon" aria-label="Retomar cronômetro"><x-icon name="play" class="size-4"/></button>
                                        <button type="button" @click="timerAction('sub')" :disabled="busy" class="btn-ghost btn-sm mono">−1′</button>
                                        <button type="button" @click="timerAction('add')" :disabled="busy" class="btn-ghost btn-sm mono">+1′</button>
                                    </div>
                                    <p class="w-full text-center text-xs font-semibold" x-show="timeUp || clock?.paused" :class="timeUp ? 'text-red-600' : 'text-muted'" x-text="timeUp ? 'Tempo esgotado — lance o último ponto e encerre o jogo' : 'Cronômetro pausado'"></p>
                                </div>
                                <div class="grid grid-cols-2 divide-x divide-line">
                                    <template x-for="side in ['home', 'away']" :key="side">
                                        <div class="p-4 text-center">
                                            <div class="flex items-center justify-center gap-2"><span class="size-3 rounded-full" :style="`background:${current[side].color}`"></span><p class="truncate text-sm font-semibold" x-text="current[side].name"></p></div>
                                            <p class="mono my-3 text-6xl font-semibold tabular-nums" x-text="current[side].score"></p>
                                            <div class="grid gap-1.5">
                                                <button type="button" @click="openScore(current, current[side].id, 'score')" :disabled="busy" class="btn-accent btn-lg w-full text-lg"><x-icon name="plus" class="size-5"/>{{ ucfirst($scoreLabel) }}</button>
                                                <button type="button" @click="quickScore(current, current[side].id)" :disabled="busy" class="btn-outline btn-sm w-full">+1 rápido (sem autor)</button>
                                                <div class="grid grid-cols-3 gap-1">
                                                    <button type="button" @click="openScore(current, current[side].id, 'save')" class="btn-ghost btn-sm px-1" title="Defesa">🧤</button>
                                                    <button type="button" @click="openScore(current, current[side].id, 'highlight')" class="btn-ghost btn-sm px-1" title="Lance de destaque">🎬</button>
                                                    <button type="button" @click="openScore(current, current[side].id, 'own_goal')" class="btn-ghost btn-sm px-1" title="Gol contra a favor deste time">🙃</button>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                                {{-- Escalação --}}
                                <div class="border-t border-line px-3 py-3" :class="current.status === 'scheduled' && 'bg-primary-50/60'">
                                    <p class="mb-2 flex items-center justify-between px-1 text-xs font-semibold"><span x-text="current.status === 'scheduled' ? 'Confira quem joga antes de iniciar' : 'Escalação'"></span><span class="font-normal text-muted">⇄ = substituir</span></p>
                                    <div class="grid grid-cols-2 gap-2">
                                        <template x-for="side in ['home', 'away']" :key="side">
                                            <ul class="space-y-1">
                                                <template x-for="m in current.lineup[side]" :key="m.id">
                                                    <li class="flex items-center gap-1.5 rounded-lg bg-white px-2 py-1.5 text-sm ring-1 ring-line" :class="m.out && 'opacity-50'">
                                                        <span class="size-2 shrink-0 rounded-full" :style="`background:${current[side].color}`"></span>
                                                        <span class="mono w-5 shrink-0 text-[10px] text-muted" x-text="m.arrival_order ? '#' + m.arrival_order : ''"></span>
                                                        <span class="min-w-0 flex-1 truncate" :class="m.out && 'line-through'" x-text="m.name"></span>
                                                        <span x-show="m.in && !m.out" class="text-[10px] font-semibold text-emerald-600">entrou</span>
                                                        <span x-show="m.out" class="text-xs">🔁</span>
                                                        <button type="button" x-show="!m.out" @click="openSub(m, side)" :disabled="busy" class="-mr-1 shrink-0 rounded-md px-1 text-muted hover:bg-surface hover:text-primary" :aria-label="'Substituir ' + m.name">⇄</button>
                                                    </li>
                                                </template>
                                            </ul>
                                        </template>
                                    </div>
                                </div>
                                <ul class="max-h-52 divide-y divide-line/60 overflow-y-auto border-t border-line" x-show="current.plays.length">
                                    <template x-for="pl in [...current.plays].reverse()" :key="pl.id">
                                        <li class="flex items-center gap-2 px-4 py-2 text-sm">
                                            <span x-text="playIcon(pl.type)"></span>
                                            <span class="size-2 rounded-full" :style="`background:${pl.team_id === current.home.id ? current.home.color : current.away.color}`"></span>
                                            <span class="flex-1 truncate" x-show="pl.type === 'sub'"><b x-text="pl.player"></b> entrou<span class="text-muted" x-text="' · saiu ' + pl.assist + (pl.note ? ' (' + pl.note + ')' : '')"></span></span>
                                            <span class="flex-1 truncate" x-show="pl.type !== 'sub'"><b x-text="pl.player || 'Sem autor'"></b><span class="text-muted" x-show="pl.assist" x-text="' · assist. ' + pl.assist"></span><span class="text-muted" x-show="pl.value > 1" x-text="' · ' + pl.value + ' pts'"></span><span class="text-muted" x-show="pl.note" x-text="' — ' + pl.note"></span></span>
                                            <span class="mono text-[11px] text-muted" x-show="pl.clock" x-text="pl.clock"></span>
                                            <button type="button" x-show="pl.type !== 'sub'" @click="removePlay(pl)" class="text-muted hover:text-red-600" aria-label="Remover lance"><x-icon name="x" class="size-4"/></button>
                                        </li>
                                    </template>
                                </ul>
                                <div class="flex gap-2 border-t border-line p-3">
                                    <button type="button" x-show="current.status === 'scheduled'" @click="startGame(current)" class="btn-primary flex-1"><x-icon name="play" class="size-4"/>Iniciar jogo</button>
                                    <button type="button" x-show="current.status === 'scheduled'" @click="deleteGame(current)" class="btn-ghost text-red-600"><x-icon name="trash" class="size-4"/></button>
                                    <button type="button" x-show="current.status === 'live'" @click="finishGame(current)" :disabled="busy" class="flex-1" :class="timeUp ? 'btn-accent animate-pulse' : 'btn-deep'"><x-icon name="stop" class="size-4"/>Encerrar jogo</button>
                                </div>
                            </div>
                        </template>

                        <template x-if="!current">
                            <div class="card card-pad text-center">
                                <p class="text-4xl">⏱️</p>
                                <p class="mt-2 font-semibold">Nenhum jogo em andamento</p>
                                <p class="text-sm text-muted">Chame o próximo jogo ou crie uma rodada.</p>
                            </div>
                        </template>

                        {{-- próximos jogos agendados --}}
                        <div class="card" x-show="scheduledGames.length">
                            <p class="border-b border-line px-4 py-3 text-sm font-semibold">Na fila</p>
                            <ul class="divide-y divide-line">
                                <template x-for="g in scheduledGames" :key="g.id">
                                    <li class="flex items-center gap-2 px-4 py-2.5 text-sm"><span class="mono text-xs text-muted" x-text="'#' + g.sequence"></span><span class="flex-1" x-text="g.home.name + ' x ' + g.away.name"></span><button type="button" @click="deleteGame(g)" class="text-muted hover:text-red-600"><x-icon name="trash" class="size-4"/></button></li>
                                </template>
                            </ul>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="card card-pad space-y-3">
                            <p class="text-sm font-semibold">Próximo jogo</p>
                            <button type="button" @click="nextGame()" :disabled="busy || current?.status === 'live'" class="btn-accent w-full"><x-icon name="refresh" class="size-4"/>Quem ganha fica</button>
                            <p class="text-xs text-muted">Vencedor permanece e enfrenta quem está esperando há mais tempo.</p>
                            <label class="block">
                                <span class="text-xs font-semibold">Em caso de empate</span>
                                <select class="input mt-1 text-sm" :value="state.event.draw_rule" @change="setDrawRule($event.target.value)" :disabled="busy">
                                    <option value="stays">Par ou ímpar: quem ganha fica</option>
                                    <option value="both_leave">Saem os dois: quem ganha o par ou ímpar volta primeiro</option>
                                </select>
                            </label>
                            <p class="rounded-xl bg-primary-50 px-3 py-2 text-xs text-primary" x-show="state.event.team_mode === 'pelada'">Modo pelada: ao encerrar o jogo, os primeiros a chegar do time que perdeu completam o time incompleto da fila.</p>
                            @include('partials.up-next', ['src' => 'state.live.up_next'])
                            <p class="text-xs text-amber-700" x-show="queuedCount" x-text="'+' + queuedCount + ' atrasado(s) esperando na fila'"></p>
                            <hr class="border-line">
                            <p class="text-sm font-semibold">Ou crie uma rodada</p>
                            <select x-model="roundFormat" class="input">
                                <option value="single">Jogo avulso (escolher times)</option>
                                <option value="round_robin">Todos contra todos</option>
                            </select>
                            <div class="grid grid-cols-2 gap-2" x-show="roundFormat === 'single'">
                                <select x-model="roundHome" class="input"><option value="">Time A</option><template x-for="t in state.teams" :key="t.id"><option :value="t.id" x-text="t.name"></option></template></select>
                                <select x-model="roundAway" class="input"><option value="">Time B</option><template x-for="t in state.teams" :key="t.id"><option :value="t.id" x-text="t.name"></option></template></select>
                            </div>
                            <button type="button" @click="createRound()" :disabled="busy" class="btn-outline w-full"><x-icon name="plus" class="size-4"/>Criar</button>
                        </div>

                        <div class="card">
                            <p class="border-b border-line px-4 py-3 text-sm font-semibold">Histórico de jogos</p>
                            <ul class="max-h-80 divide-y divide-line overflow-y-auto">
                                <template x-for="g in finishedGames" :key="g.id">
                                    <li class="flex items-center gap-2 px-4 py-2.5 text-sm">
                                        <span class="mono w-7 text-xs text-muted" x-text="'#' + g.sequence"></span>
                                        <span class="min-w-0 flex-1"><span class="block truncate"><span :class="g.result === 'home' && 'font-semibold'" x-text="g.home.name"></span> <span class="mono rounded bg-surface px-1.5" x-text="g.home.score + 'x' + g.away.score"></span> <span :class="g.result === 'away' && 'font-semibold'" x-text="g.away.name"></span></span><span x-show="g.draw_winner" class="block text-[11px] text-amber-700" x-text="'par ou ímpar: ' + g.draw_winner"></span></span>
                                        <button type="button" @click="reopenGame(g)" class="text-xs font-semibold text-primary" x-show="state.event.status !== 'finished'">Corrigir</button>
                                    </li>
                                </template>
                                <li x-show="!finishedGames.length" class="p-4 text-center text-xs text-muted">Nenhum jogo encerrado.</li>
                            </ul>
                        </div>

                        <button type="button" x-show="state.event.status !== 'finished'" @click="finishEvent()" :disabled="busy" class="btn-deep btn-lg w-full"><x-icon name="flag" class="size-5"/>Finalizar evento e gerar relatório</button>
                    </div>
                </div>
            </template>
        </section>

        {{-- ================= ESTATÍSTICAS ================= --}}
        <section x-show="tab === 'stats'" x-cloak class="space-y-5">
            <div class="card card-pad" x-show="state.feedback.players_count">
                <div class="flex items-center gap-3">
                    <span class="mono text-3xl font-bold text-amber-500" x-text="'★ ' + String(state.feedback.players_avg).replace('.', ',')"></span>
                    <p class="text-sm text-muted">Avaliação dos jogadores<br><b class="text-ink" x-text="state.feedback.players_count"></b> <span x-text="state.feedback.players_count === 1 ? 'avaliação' : 'avaliações'"></span> · só a organização vê</p>
                </div>
                <ul class="mt-3 space-y-2" x-show="state.feedback.comments.length">
                    <template x-for="(c, i) in state.feedback.comments" :key="i">
                        <li class="rounded-xl bg-surface px-3 py-2 text-sm"><b x-text="c.name"></b> <span class="text-amber-500" x-text="'★'.repeat(c.score)"></span><p class="text-muted" x-text="c.comment"></p></li>
                    </template>
                </ul>
            </div>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="card card-pad"><p class="kpi-label">Jogos</p><p class="kpi-value mt-1" x-text="state.live.totals.games"></p></div>
                <div class="card card-pad"><p class="kpi-label">{{ ucfirst($event->sport->score_label_plural) }}</p><p class="kpi-value mt-1" x-text="state.live.totals.scores"></p></div>
                <div class="card card-pad"><p class="kpi-label">Média/jogo</p><p class="kpi-value mt-1" x-text="state.live.totals.avg_scores"></p></div>
                <div class="card card-pad"><p class="kpi-label">Empates</p><p class="kpi-value mt-1" x-text="state.live.totals.draws"></p></div>
            </div>
            <div class="grid gap-5 lg:grid-cols-[1fr_1.4fr]">
                <div class="card card-pad">
                    <h2 class="text-base">Classificação</h2>
                    <div class="-mx-4 mt-3 overflow-x-auto sm:mx-0"><table class="table min-w-[340px]">
                        <thead><tr><th>Time</th><th class="text-center">J</th><th class="text-center">V</th><th class="text-center">E</th><th class="text-center">D</th><th class="text-center">SG</th><th class="text-center">P</th></tr></thead>
                        <tbody><template x-for="t in state.live.table" :key="t.id"><tr><td><span class="mr-1.5 inline-block size-2.5 rounded-full" :style="`background:${t.color}`"></span><span class="font-medium" x-text="t.name"></span></td><td class="mono text-center" x-text="t.played"></td><td class="mono text-center" x-text="t.wins"></td><td class="mono text-center" x-text="t.draws"></td><td class="mono text-center" x-text="t.losses"></td><td class="mono text-center" x-text="t.gd"></td><td class="mono text-center font-semibold" x-text="t.points"></td></tr></template></tbody>
                    </table></div>
                </div>
                <div class="card card-pad">
                    <div class="flex items-center justify-between">
                        <h2 class="text-base">Jogadores</h2>
                        @if($canExport)<a href="{{ route('organizer.events.export', $event) }}" class="btn-outline btn-sm"><x-icon name="download" class="size-4"/>CSV</a>@endif
                    </div>
                    <div class="-mx-4 mt-3 overflow-x-auto sm:mx-0">
                        <table class="table min-w-[520px]">
                            <thead><tr><th>Jogador</th><th class="text-center">J</th><th class="text-center">V</th><th class="text-center">E</th><th class="text-center">D</th><th class="text-center">{{ mb_strtoupper(mb_substr($event->sport->score_label_plural, 0, 1)) }}</th><th class="text-center">A</th><th class="text-center">Índice</th></tr></thead>
                            <tbody><template x-for="p in state.live.players" :key="p.id"><tr><td><span class="mr-1.5 inline-block size-2.5 rounded-full" :style="`background:${p.color}`"></span><span class="font-medium" x-text="p.short_name"></span></td><td class="mono text-center" x-text="p.games"></td><td class="mono text-center" x-text="p.wins"></td><td class="mono text-center" x-text="p.draws"></td><td class="mono text-center" x-text="p.losses"></td><td class="mono text-center font-semibold" x-text="p.scores"></td><td class="mono text-center" x-text="p.assists"></td><td class="mono text-center text-primary" x-text="p.performance"></td></tr></template></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        {{-- Modal de lance --}}
        {{-- Modal de substituição --}}
        {{-- Encaixar atrasado (times fechados) --}}
        <div x-cloak x-show="lateModal" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @keydown.escape.window="lateModal = null">
            <div x-show="lateModal" x-transition @click.outside="lateModal = null" class="w-full max-w-md rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                <template x-if="lateModal">
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg" x-text="'Encaixar ' + lateModal.short"></h3>
                            <button type="button" @click="lateModal = null" class="btn-ghost btn-icon"><x-icon name="x"/></button>
                        </div>
                        <p class="text-xs text-muted">Os times já estão fechados. Onde ele entra?</p>
                        <div class="mt-4 space-y-2">
                            <button type="button" @click="placeLate('queue')" :disabled="busy || state.event.team_mode !== 'pelada'" class="w-full rounded-2xl border border-line p-3 text-left transition hover:border-primary disabled:opacity-50">
                                <p class="font-semibold">⏳ Fim da lista</p>
                                <p class="text-xs text-muted" x-text="state.event.team_mode === 'pelada' ? 'Espera sem time e completa o próximo time incompleto, depois dos jogadores do time que perder.' : 'Só no modo pelada (o rodízio puxa da fila).'"></p>
                            </button>
                            <button type="button" @click="placeLate('last_team')" :disabled="busy" class="w-full rounded-2xl border border-line p-3 text-left transition hover:border-primary">
                                <p class="flex items-center gap-1.5 font-semibold">
                                    <template x-if="state.late_target?.name && !state.late_target.full"><span class="flex items-center gap-1.5"><span class="size-2.5 rounded-full" :style="`background:${state.late_target.color}`"></span><span x-text="'Último do ' + state.late_target.name"></span></span></template>
                                    <template x-if="!state.late_target?.name || state.late_target.full"><span>➕ Abrir time novo</span></template>
                                </p>
                                <p class="text-xs text-muted" x-text="state.late_target?.name && !state.late_target.full ? 'Entra agora no time que joga por último, como último dele.' : (state.late_target?.name ? 'O ' + state.late_target.name + ' (último da fila) está completo' : 'Não há time esperando') + ': ele abre um time novo no fim da fila, que vai sendo completado.'"></p>
                            </button>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <div x-cloak x-show="subModal" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @keydown.escape.window="subModal = null">
            <div x-show="subModal" x-transition @click.outside="subModal = null" class="max-h-[90dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                <template x-if="subModal">
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg" x-text="'Substituir ' + subModal.player.name"></h3>
                            <button type="button" @click="subModal = null" class="btn-ghost btn-icon"><x-icon name="x"/></button>
                        </div>
                        <p class="text-xs text-muted" x-text="'Joga no ' + current?.[subModal.side]?.name"></p>

                        <p class="label mt-4">O que aconteceu?</p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button type="button" @click="subLeaves = false" class="chip justify-center" :class="!subLeaves && 'chip-on'">🔁 Saiu deste jogo</button>
                            <button type="button" @click="markLeaves()" class="chip justify-center" :class="subLeaves && 'chip-on'">🚑 Foi embora</button>
                        </div>
                        <p class="mt-1.5 text-xs text-muted" x-text="subLeaves ? 'Sai dos times e do rodízio pelo resto da partida.' : 'Troca de time com quem entrar (ou fica de fora se quem entrar não tinha time).'"></p>

                        <template x-if="nextInLine">
                            <div class="mt-4 flex items-center gap-3 rounded-2xl border-2 p-3 transition" :class="subIn === nextInLine.id ? 'border-primary bg-primary-50' : (subLeaves ? 'border-accent/40 bg-accent/5' : 'border-line')">
                                <span class="size-3 shrink-0 rounded-full" :style="`background:${nextInLine.color}`"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Próximo da fila</p>
                                    <p class="truncate font-semibold"><span x-text="nextInLine.name"></span> <span class="text-xs font-normal text-muted" x-text="'· ' + nextInLine.label"></span></p>
                                </div>
                                <button type="button" @click="subIn = nextInLine.id; subGuest = ''" class="btn-sm shrink-0" :class="subIn === nextInLine.id ? 'btn-primary' : 'btn-outline'" x-text="subIn === nextInLine.id ? '✓ Selecionado' : 'Entrar ele'"></button>
                            </div>
                        </template>

                        <p class="label mt-4">Quem entra?</p>
                        <div class="max-h-60 space-y-3 overflow-y-auto">
                            <template x-for="group in subCandidates" :key="group.label">
                                <div>
                                    <p class="mb-1 flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted"><span class="size-2 rounded-full" :style="`background:${group.color}`"></span><span x-text="group.label"></span><span x-show="group.next" class="badge bg-accent/10 normal-case tracking-normal text-accent">próximo</span></p>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <template x-for="p in group.players" :key="p.id">
                                            <button type="button" @click="subIn = subIn === p.id ? '' : p.id; subGuest = ''" class="chip justify-start" :class="subIn === p.id && 'chip-on'"><span class="mono text-[10px] text-muted" x-text="p.arrival_order ? '#' + p.arrival_order : ''"></span><span class="truncate" x-text="p.name"></span></button>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <p x-show="!subCandidates.length" class="text-sm text-muted">Ninguém disponível fora deste jogo. Adicione um avulso abaixo.</p>
                        </div>
                        <label class="label mt-4" for="sub-guest">Ou um avulso novo (sem conta)</label>
                        <input id="sub-guest" x-model="subGuest" @input="subGuest && (subIn = '')" maxlength="80" placeholder="Nome de quem chegou" class="input">

                        <button type="button" @click="saveSub()" :disabled="busy || (!subIn && subGuest.trim().length < 2)" class="btn-accent btn-lg sticky bottom-0 mt-5 w-full">Confirmar substituição</button>
                    </div>
                </template>
            </div>
        </div>

        <div x-cloak x-show="scoreModal" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @keydown.escape.window="scoreModal = null">
            <div x-show="scoreModal" x-transition @click.outside="scoreModal = null" class="max-h-[90dvh] w-full max-w-md overflow-y-auto overscroll-contain rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                <template x-if="scoreModal">
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-lg" x-text="{ score: '{{ ucfirst($scoreLabel) }} para ' + teamById(scoreModal.teamId)?.name, own_goal: 'Gol contra (a favor de ' + teamById(scoreModal.teamId)?.name + ')', save: 'Defesa', highlight: 'Lance de destaque', card: 'Cartão' }[scoreModal.type]"></h3>
                            <button type="button" @click="scoreModal = null" class="btn-ghost btn-icon"><x-icon name="x"/></button>
                        </div>
                        <p class="mono mt-1 flex items-center gap-1.5 text-sm tabular-nums" x-show="current?.id === scoreModal.game.id && current.status === 'live'" :class="timeUp ? 'text-red-600' : 'text-muted'"><x-icon name="clock" class="size-4"/><span x-text="clockText"></span><span x-show="clock?.paused">(pausado)</span></p>
                        <p class="label mt-4" x-text="scoreModal.type === 'own_goal' ? 'Quem fez contra?' : 'Quem?'"></p>
                        <div class="grid grid-cols-2 gap-1.5">
                            <template x-for="m in membersOf(authorTeam())" :key="m.id">
                                <button type="button" @click="scorer = scorer === m.id ? '' : m.id" class="chip justify-start" :class="scorer === m.id && 'chip-on'"><span class="truncate" x-text="m.name"></span></button>
                            </template>
                        </div>
                        <template x-if="scoreModal.type === 'score'">
                            <div>
                                <p class="label mt-4">Assistência (opcional)</p>
                                <div class="grid grid-cols-2 gap-1.5">
                                    <template x-for="m in membersOf(scoreModal.teamId).filter(x => x.id !== scorer)" :key="m.id">
                                        <button type="button" @click="assist = assist === m.id ? '' : m.id" class="chip justify-start" :class="assist === m.id && 'chip-on'"><span class="truncate" x-text="m.name"></span></button>
                                    </template>
                                </div>
                                @if($isBasket)
                                    <p class="label mt-4">Pontos</p>
                                    <div class="grid grid-cols-3 gap-1.5">@foreach([1, 2, 3] as $v)<button type="button" @click="playValue = {{ $v }}" class="chip justify-center" :class="playValue === {{ $v }} && 'chip-on'">{{ $v }} pt{{ $v > 1 ? 's' : '' }}</button>@endforeach</div>
                                @endif
                            </div>
                        </template>
                        <template x-if="scoreModal.type === 'highlight'">
                            <div><label class="label mt-4" for="note">Descrição</label><input id="note" x-model="playNote" maxlength="200" placeholder="Ex.: Gol de bicicleta!" class="input"></div>
                        </template>
                        <div class="sticky -bottom-5 -mx-5 mt-5 bg-white px-5 pb-[max(env(safe-area-inset-bottom),1.25rem)] pt-3"><button type="button" @click="savePlay()" :disabled="busy" class="btn-accent btn-lg w-full">Registrar</button></div>
                    </div>
                </template>
            </div>
        </div>

        {{-- Empate: quem ganhou o par ou ímpar --}}
        <div x-cloak x-show="drawModal" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @click.self="drawModal = null" @keydown.escape.window="drawModal = null">
            <template x-if="drawModal">
                <div class="w-full max-w-md rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                    <p class="text-3xl">✊✌️</p>
                    <h2 class="mt-1 text-xl">Empate! Quem ganhou o par ou ímpar?</h2>
                    <p class="mt-1 text-sm text-muted" x-text="state.event.draw_rule === 'stays' ? 'Quem ganhar fica em campo. Na tabela continua sendo empate.' : 'Saem os dois. Quem ganhar volta primeiro na fila.'"></p>
                    <div class="mt-4 grid grid-cols-2 gap-2">
                        <template x-for="side in ['home', 'away']" :key="side">
                            <button type="button" @click="drawPick = side" :aria-pressed="drawPick === side" class="relative flex flex-col items-center gap-2 rounded-2xl border-2 p-4 font-semibold transition active:scale-95" :class="drawPick === side ? 'border-primary bg-primary-50' : 'border-line'">
                                <span x-show="drawPick === side" class="absolute right-2 top-2 flex size-5 items-center justify-center rounded-full bg-primary text-xs text-white">✓</span>
                                <span class="size-6 rounded-full" :style="`background:${drawModal[side].color}`"></span>
                                <span class="max-w-full truncate" x-text="drawModal[side].name"></span>
                            </button>
                        </template>
                    </div>
                    <div class="mt-2 flex gap-2">
                        <button type="button" @click="drawPick = 'random'" :aria-pressed="drawPick === 'random'" class="flex-1 rounded-2xl border-2 px-3 py-2.5 text-sm font-semibold transition active:scale-95" :class="drawPick === 'random' ? 'border-primary bg-primary-50' : 'border-line'">🎲 Sortear pelo app</button>
                        <button type="button" x-show="state.event.draw_rule !== 'stays'" @click="drawPick = 'skip'" :aria-pressed="drawPick === 'skip'" class="flex-1 rounded-2xl border-2 px-3 py-2.5 text-sm font-semibold transition active:scale-95" :class="drawPick === 'skip' ? 'border-primary bg-primary-50' : 'border-line'">Pular</button>
                    </div>
                    <p class="mt-3 min-h-5 text-center text-sm text-muted" x-text="!drawPick ? 'Selecione uma opção.' : (drawPick === 'random' ? 'O app sorteia quem ganhou.' : (drawPick === 'skip' ? 'Encerra sem desempate.' : drawModal[drawPick].name + (state.event.draw_rule === 'stays' ? ' fica em campo.' : ' volta primeiro na fila.')))"></p>
                    <div class="mt-2 flex gap-2">
                        <button type="button" @click="drawModal = null" class="btn-ghost flex-1">Voltar</button>
                        <button type="button" @click="confirmDraw()" :disabled="!drawPick || busy" class="btn-accent flex-[2] disabled:opacity-50">Confirmar e encerrar</button>
                    </div>
                </div>
            </template>
        </div>

        {{-- Compartilhar telão: link secreto para o grupo + conectar TV --}}
        <div x-cloak x-show="liveShareOpen" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @click.self="liveShareOpen = false" @keydown.escape.window="liveShareOpen = false">
            <div class="max-h-[94dvh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg">📺 Compartilhar telão</h2>
                    <button type="button" @click="liveShareOpen = false" class="btn-ghost btn-sm" aria-label="Fechar"><x-icon name="x" class="size-5"/></button>
                </div>
                <p class="mt-1 text-sm text-muted">Quem tiver o link vê placar, próximos times e jogadores em tempo real, sem precisar de conta. Só leitura.</p>
                <div class="mt-4 flex gap-2">
                    <input readonly :value="liveUrl || 'Gerando link…'" class="input mono min-w-0 flex-1 text-xs" aria-label="Link do telão" @focus="$el.select()">
                    <button type="button" @click="copyLiveLink()" :disabled="!liveUrl" class="btn-outline btn-icon" aria-label="Copiar"><x-icon name="copy" class="size-4"/></button>
                </div>
                <div class="mt-2 grid grid-cols-2 gap-2">
                    <button type="button" @click="whatsapp(liveShareText)" :disabled="!liveUrl" class="btn bg-[#25D366] text-white hover:brightness-95"><x-icon name="whatsapp" class="size-4"/>WhatsApp</button>
                    <button type="button" @click="shareLiveLink()" :disabled="!liveUrl" class="btn-outline"><x-icon name="share" class="size-4"/>Mais opções</button>
                </div>
                <button type="button" @click="regenerateLiveLink()" :disabled="busy || !liveUrl" class="mt-2 text-xs font-semibold text-muted underline-offset-2 hover:underline">Gerar novo link (o anterior para de funcionar)</button>

                <div class="mt-5 border-t border-line pt-4">
                    <h3 class="text-base">Conectar uma TV</h3>
                    <p class="mt-1 text-sm text-muted">Na TV, abra <b class="mono text-ink">{{ str_replace(['https://', 'http://'], '', route('tv.show')) }}</b>. Leia o QR com o celular ou digite aqui o código que aparecer.</p>
                    <form @submit.prevent="pairTv()" class="mt-3 flex gap-2">
                        <input x-model="tvCode" maxlength="12" autocomplete="off" autocapitalize="characters" placeholder="Código" class="input mono min-w-0 flex-1 text-center text-lg uppercase tracking-[0.25em]" aria-label="Código da TV">
                        <button type="submit" :disabled="busy || tvCode.trim().length < 6" class="btn-accent">Conectar</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Cobrança no grupo: prévia da imagem + compartilhar --}}
        <div x-cloak x-show="chargeOpen" x-transition.opacity class="fixed inset-0 z-[1500] flex items-end justify-center bg-deep/50 p-0 backdrop-blur-sm sm:items-center sm:p-4" @keydown.escape.window="chargeOpen = false">
            <div x-show="chargeOpen" x-transition @click.outside="chargeOpen = false" class="max-h-[94dvh] w-full max-w-md overflow-y-auto rounded-t-3xl bg-white p-5 shadow-(--shadow-float) sm:rounded-3xl">
                <div class="flex items-center justify-between">
                    <h2 class="text-lg">Cobrar no grupo</h2>
                    <button type="button" @click="chargeOpen = false" class="btn-ghost btn-sm" aria-label="Fechar"><x-icon name="x" class="size-5"/></button>
                </div>
                <p class="text-sm text-muted">Mande a imagem no grupo da galera. Quem já pagou aparece em verde.</p>

                <div class="mt-4 overflow-hidden rounded-2xl ring-1 ring-line">
                    <div id="charge-card" class="w-[360px] max-w-full bg-deep p-5 text-white" style="font-feature-settings: 'tnum'">
                        <div class="flex items-center justify-between"><x-logo dark/><span class="mono text-[10px] uppercase tracking-[0.2em] text-white/60">Pagamento</span></div>
                        <p class="mt-4 text-lg font-bold leading-tight" x-text="state.event.title"></p>
                        <p class="text-xs text-white/70"><span class="capitalize" x-text="state.event.when"></span><span x-show="state.event.venue" x-text="' · ' + state.event.venue"></span></p>
                        <div class="mt-3 flex items-end justify-between gap-2 rounded-xl bg-white/10 p-3">
                            <div><p class="text-[10px] uppercase tracking-wider text-white/60">Por pessoa</p><p class="mono text-2xl font-bold" x-text="brl(state.event.price_cents)"></p></div>
                            <div class="text-right"><p class="text-[10px] uppercase tracking-wider text-white/60">Pagaram</p><p class="mono text-2xl font-bold"><span class="text-emerald-300" x-text="state.payments.paid"></span><span class="text-white/50" x-text="'/' + state.payments.total"></span></p></div>
                        </div>
                        <template x-if="state.event.pix_key">
                            <p class="mt-2 rounded-xl bg-accent px-3 py-2 text-center text-sm font-semibold">Pix: <span class="mono break-all" x-text="state.event.pix_key"></span></p>
                        </template>
                        <div class="mt-3" x-show="charge.unpaid.length">
                            <p class="text-xs font-semibold uppercase tracking-wider text-amber-300" x-text="'⏳ Falta pagar (' + charge.unpaid.length + ')'"></p>
                            <div class="mt-1 grid grid-cols-2 gap-x-3 text-sm font-semibold">
                                <template x-for="n in charge.unpaid.slice(0, 40)"><p class="truncate" x-text="n"></p></template>
                            </div>
                            <p x-show="charge.unpaid.length > 40" class="text-xs text-white/60" x-text="'+' + (charge.unpaid.length - 40)"></p>
                        </div>
                        <div class="mt-3" x-show="charge.paid.length">
                            <p class="text-xs font-semibold uppercase tracking-wider text-emerald-300" x-text="'✅ Pagaram (' + charge.paid.length + ')'"></p>
                            <div class="mt-1 grid grid-cols-2 gap-x-3 text-xs text-white/80">
                                <template x-for="n in charge.paid.slice(0, 40)"><p class="truncate" x-text="n"></p></template>
                            </div>
                            <p x-show="charge.paid.length > 40" class="text-xs text-white/60" x-text="'+' + (charge.paid.length - 40)"></p>
                        </div>
                        <p class="mt-4 text-center text-[10px] text-white/40">solvplay · partidas perto de você</p>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2">
                    <button type="button" @click="shareCharge()" :disabled="generating" class="btn-accent"><x-icon name="download" class="size-4"/><span x-text="generating ? 'Gerando…' : 'Imagem'"></span></button>
                    <button type="button" @click="whatsapp(chargeText)" class="btn bg-[#25D366] text-white hover:brightness-95"><x-icon name="whatsapp" class="size-4"/>Texto</button>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
