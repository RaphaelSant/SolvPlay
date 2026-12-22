@props(['title' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    @include('partials.head', ['title' => ($title ? $title.' · ' : '').'Admin'])
    <meta name="robots" content="noindex, nofollow">
</head>
<body class="min-h-dvh" x-data="{ nav: false }">
    <x-flash/>
    @php
        $items = [
            ['admin.dashboard', 'chart', 'Visão geral', 'admin.dashboard'],
            ['admin.finance.index', 'dollar', 'Financeiro', 'admin.finance.index'],
            ['admin.finance.transactions', 'receipt', 'Transações', 'admin.finance.transactions,admin.finance.show'],
            ['admin.finance.subscriptions', 'refresh', 'Assinaturas', 'admin.finance.subscriptions'],
            ['admin.finance.webhooks', 'zap', 'Webhooks', 'admin.finance.webhooks'],
            ['admin.users.index', 'users', 'Usuários', 'admin.users.*'],
            ['admin.events.index', 'calendar', 'Partidas', 'admin.events.*'],
            ['admin.feedback.index', 'heart', 'Feedback', 'admin.feedback.*'],
            ['admin.plans.index', 'star', 'Planos', 'admin.plans.*'],
            ['admin.features.index', 'settings', 'Funcionalidades', 'admin.features.*'],
            ['admin.settings.asaas', 'card', 'Integração Asaas', 'admin.settings.*'],
            ['admin.audit.index', 'history', 'Auditoria', 'admin.audit.*'],
        ];
    @endphp
    <div x-cloak x-show="nav" @click="nav = false" class="fixed inset-0 z-[1090] bg-deep/40 lg:hidden"></div>
    <aside class="fixed inset-y-0 left-0 z-[1100] flex w-64 flex-col bg-deep text-white transition-transform lg:translate-x-0" :class="nav ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex h-16 items-center gap-2 px-5">
            <x-logo dark/>
            <span class="mono ml-auto rounded-md bg-accent px-1.5 py-0.5 text-[10px] font-semibold uppercase">Admin</span>
        </div>
        <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-2">
            @foreach($items as [$route, $icon, $label, $match])
                @php $active = request()->routeIs(...explode(',', $match)); @endphp
                <a href="{{ route($route) }}" @class(['flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition', 'bg-white/10 text-white' => $active, 'text-white/65 hover:bg-white/5 hover:text-white' => ! $active])>
                    <x-icon :name="$icon" class="size-[18px]"/>{{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="border-t border-white/10 p-3">
            <a href="{{ route('home') }}" class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm text-white/65 hover:bg-white/5 hover:text-white"><x-icon name="map" class="size-[18px]"/>Voltar ao app</a>
            <form method="POST" action="{{ route('logout') }}">@csrf<button class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm text-white/65 hover:bg-white/5 hover:text-white"><x-icon name="logout" class="size-[18px]"/>Sair</button></form>
        </div>
    </aside>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-[1000] flex h-16 items-center gap-3 border-b border-line bg-white/85 px-4 backdrop-blur-md sm:px-6">
            <button type="button" @click="nav = true" class="btn-ghost btn-icon lg:hidden" aria-label="Menu"><x-icon name="menu"/></button>
            <h1 class="truncate text-lg">{{ $title }}</h1>
            <div class="ml-auto flex items-center gap-2">
                <span class="hidden text-xs text-muted sm:block">{{ auth()->user()->email }}</span>
                <x-avatar :user="auth()->user()" size="size-8"/>
            </div>
        </header>
        <main class="mx-auto max-w-7xl space-y-5 p-4 sm:p-6">{{ $slot }}</main>
    </div>
</body>
</html>
