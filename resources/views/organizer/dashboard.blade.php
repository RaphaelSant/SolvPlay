<x-layouts.app title="Painel do organizador">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="mono text-xs uppercase tracking-wider text-accent">Painel do organizador</p>
            <h1 class="mt-1 text-2xl sm:text-3xl">Suas partidas</h1>
        </div>
        <a href="{{ route('organizer.events.create') }}" class="btn-accent"><x-icon name="plus" class="size-4"/>Criar partida</a>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <x-stat label="Partidas criadas" :value="$kpis['events_total']" icon="calendar"/>
        <x-stat label="Este mês" :value="$kpis['events_month'].($monthlyLimit ? '/'.$monthlyLimit : '')" icon="zap" tone="deep" :hint="$monthlyLimit ? 'Limite do plano '.$plan->name : 'Ilimitado'"/>
        <x-stat label="Jogadores únicos" :value="$kpis['players']" icon="users" tone="green"/>
        <x-stat label="Pedidos pendentes" :value="$kpis['pending']" icon="bell" tone="accent"/>
    </div>

    @if($plan->isFree())
        <div class="card card-pad mt-4 flex flex-wrap items-center gap-3 border-accent/30 bg-accent-50">
            <span class="text-2xl">⚡</span>
            <p class="flex-1 text-sm"><b>Plano Grátis.</b> Faça upgrade para sorteio equilibrado, partidas privadas, exportação e relatórios completos com curiosidades.</p>
            <a href="{{ route('plans') }}" class="btn-accent btn-sm">Ver planos</a>
        </div>
    @endif

    <section class="mt-8">
        <h2 class="mb-3 text-lg">Ativas</h2>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            @forelse($active as $e)
                <x-event-card :event="$e" :href="route('organizer.events.manage', $e)">
                    <x-slot:meta>
                        <div class="flex items-center gap-2 text-xs">
                            @if($e->pending_count)<x-badge color="orange">{{ $e->pending_count }} pendente(s)</x-badge>@endif
                            <span class="font-semibold text-primary">Gerenciar →</span>
                        </div>
                    </x-slot:meta>
                </x-event-card>
            @empty
                <div class="card md:col-span-2 xl:col-span-3"><x-empty icon="flag" title="Nenhuma partida ativa" text="Crie uma partida, marque o local no mapa e compartilhe com a galera."><a href="{{ route('organizer.events.create') }}" class="btn-accent btn-sm">Criar partida</a></x-empty></div>
            @endforelse
        </div>
    </section>

    @if($helping->isNotEmpty())
        <section class="mt-8">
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

    @if($past->isNotEmpty())
        <section class="mt-8">
            <h2 class="mb-3 text-lg">Encerradas</h2>
            <div class="card overflow-x-auto">
                <table class="table min-w-[560px]">
                    <thead><tr><th>Partida</th><th>Data</th><th>Status</th><th class="text-right">Ações</th></tr></thead>
                    <tbody>
                        @foreach($past as $e)
                            <tr>
                                <td><span class="mr-1">{{ $e->sport->emoji }}</span><a href="{{ route('organizer.events.manage', $e) }}" class="font-medium hover:text-primary">{{ $e->title }}</a></td>
                                <td class="mono text-xs">{{ $e->starts_at->format('d/m/Y H:i') }}</td>
                                <td><x-badge :color="$e->status->color()">{{ $e->status->label() }}</x-badge></td>
                                <td class="text-right">
                                    <form method="POST" action="{{ route('organizer.events.duplicate', $e) }}" class="inline">@csrf<button class="btn-ghost btn-sm"><x-icon name="copy" class="size-4"/>Repetir</button></form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</x-layouts.app>
