@php $u = auth()->user(); @endphp
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
    <button type="button" @click="open = !open" class="flex items-center gap-2 rounded-full p-0.5 pr-2 hover:bg-ink/5" aria-haspopup="menu" :aria-expanded="open">
        <x-avatar :user="$u" size="size-8"/>
        <x-icon name="chevron-down" class="hidden size-4 text-muted sm:block"/>
    </button>
    <div x-cloak x-show="open" x-transition.origin.top.right class="absolute right-0 z-[1100] mt-2 w-60 overflow-hidden rounded-2xl border border-line bg-white py-1.5 shadow-(--shadow-float)" role="menu">
        <div class="border-b border-line px-4 pb-2.5 pt-1.5">
            <p class="truncate text-sm font-semibold">{{ $u->name }}</p>
            <p class="flex items-center gap-1.5 text-xs text-muted">{{ $u->role->label() }} · <span class="font-semibold text-primary">{{ $currentPlan?->name }}</span></p>
        </div>
        <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-surface"><x-icon name="home" class="size-4 text-muted"/>Meu painel</a>
        @if($u->isOrganizer())
            <a href="{{ route('organizer.dashboard') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-surface"><x-icon name="flag" class="size-4 text-muted"/>Painel do organizador</a>
        @endif
        <a href="{{ route('profile.edit') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-surface"><x-icon name="user" class="size-4 text-muted"/>Perfil</a>
        <a href="{{ route('billing.index') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm hover:bg-surface"><x-icon name="card" class="size-4 text-muted"/>Assinatura</a>
        <button type="button" x-cloak x-show="$store.pwa.canShow" @click="open = false; $store.pwa.install()" class="flex w-full items-center gap-2.5 px-4 py-2 text-left text-sm font-semibold text-primary hover:bg-surface"><x-icon name="download" class="size-4"/>Instalar app</button>
        @if($u->isSuperadmin())
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2.5 px-4 py-2 text-sm font-semibold text-accent-600 hover:bg-surface"><x-icon name="shield" class="size-4"/>Administração</a>
        @endif
        <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-line pt-1">
            @csrf
            <button class="flex w-full items-center gap-2.5 px-4 py-2 text-left text-sm text-red-600 hover:bg-red-50"><x-icon name="logout" class="size-4"/>Sair</button>
        </form>
    </div>
</div>
