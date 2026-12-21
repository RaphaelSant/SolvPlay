<x-layouts.app title="Notificações">
    <div class="mx-auto max-w-2xl">
        <h1 class="text-2xl">Notificações</h1>
        <div class="card mt-4 divide-y divide-line">
            @forelse($items as $n)
                <a href="{{ $n->data['url'] ?? '#' }}" @class(['flex gap-3 p-4 hover:bg-surface', 'bg-primary-50/40' => ! $n->read_at])>
                    <span class="text-xl">{{ $n->data['icon'] ?? '🔔' }}</span>
                    <span class="min-w-0 flex-1"><span class="block text-sm font-semibold">{{ $n->data['title'] ?? '' }}</span><span class="block text-sm text-muted">{{ $n->data['body'] ?? '' }}</span></span>
                    <span class="mono shrink-0 text-[11px] text-muted">{{ $n->created_at->diffForHumans() }}</span>
                </a>
            @empty
                <x-empty icon="bell" title="Nada por aqui" text="Avisos de aprovação, times e relatórios aparecem aqui."/>
            @endforelse
        </div>
        {{ $items->links() }}
    </div>
</x-layouts.app>
