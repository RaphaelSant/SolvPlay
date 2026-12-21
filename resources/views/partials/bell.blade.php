<div class="relative" x-data="notifBell({ unread: {{ (int) $unreadCount }}, url: @js(route('notifications.count')), readUrl: @js(route('notifications.read')) })" @click.outside="open = false">
    <button type="button" @click="toggle()" class="btn-ghost btn-icon relative" aria-label="Notificações">
        <x-icon name="bell"/>
        <span x-cloak x-show="unread > 0" x-text="unread > 9 ? '9+' : unread" class="mono absolute -right-0.5 -top-0.5 grid min-w-[18px] place-items-center rounded-full bg-accent px-1 text-[10px] font-semibold leading-[18px] text-white ring-2 ring-white"></span>
    </button>
    <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 z-[1100] mt-2 w-80 max-w-[calc(100vw-1.5rem)] overflow-hidden rounded-2xl border border-line bg-white shadow-(--shadow-float)">
        <div class="flex items-center justify-between border-b border-line px-4 py-3">
            <p class="text-sm font-semibold">Notificações</p>
            <button x-show="unread" @click="markAll()" class="text-xs font-semibold text-primary">Marcar como lidas</button>
        </div>
        <template x-if="!latest.length"><p class="px-4 py-8 text-center text-sm text-muted">Tudo em dia por aqui. ✨</p></template>
        <template x-for="n in latest" :key="n.id">
            <a :href="n.url" class="flex gap-3 border-b border-line/60 px-4 py-3 hover:bg-surface">
                <span class="text-lg leading-none" x-text="n.icon"></span>
                <span class="min-w-0"><span class="block text-sm font-semibold" x-text="n.title"></span><span class="block text-xs text-muted" x-text="n.body"></span><span class="mono mt-0.5 block text-[10px] text-muted/70" x-text="n.ago"></span></span>
            </a>
        </template>
        <a href="{{ route('notifications.index') }}" class="block py-2.5 text-center text-xs font-semibold text-primary hover:bg-surface">Ver todas</a>
    </div>
</div>
