@props(['title' => null, 'full' => false, 'bare' => false, 'description' => null, 'meta' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    @include('partials.head', ['title' => $title, 'description' => $description, 'meta' => $meta])
</head>
<body class="flex min-h-dvh flex-col">
    <x-flash/>

    @unless($bare)
    <header class="sticky top-0 z-[1000] border-b border-line/80 bg-white/85 backdrop-blur-md">
        <div class="mx-auto flex h-14 max-w-7xl items-center gap-3 px-3 sm:h-16 sm:px-6">
            <a href="{{ route('home') }}" aria-label="SolvPlay — início"><x-logo/></a>
            <nav class="ml-6 hidden items-center gap-1 md:flex">
                <a href="{{ route('home') }}" @class(['btn-ghost btn-sm', 'text-primary bg-primary-50' => request()->routeIs('home')])><x-icon name="map" class="size-4"/>Mapa</a>
                @auth
                    <a href="{{ route('dashboard') }}" @class(['btn-ghost btn-sm', 'text-primary bg-primary-50' => request()->routeIs('dashboard')])><x-icon name="home" class="size-4"/>Meu painel</a>
                    @if(auth()->user()->isOrganizer())
                        <a href="{{ route('organizer.dashboard') }}" @class(['btn-ghost btn-sm', 'text-primary bg-primary-50' => request()->routeIs('organizer.*')])><x-icon name="flag" class="size-4"/>Organizar</a>
                    @endif
                @endauth
                <a href="{{ route('plans') }}" @class(['btn-ghost btn-sm', 'text-primary bg-primary-50' => request()->routeIs('plans')])><x-icon name="star" class="size-4"/>Planos</a>
            </nav>
            <div class="ml-auto flex items-center gap-1.5">
                @auth
                    @if(auth()->user()->isOrganizer())
                        <a href="{{ route('organizer.events.create') }}" class="btn-accent btn-sm hidden sm:inline-flex"><x-icon name="plus" class="size-4"/>Criar partida</a>
                    @endif
                    @include('partials.bell')
                    @include('partials.user-menu')
                @else
                    <a href="{{ route('login') }}" class="btn-ghost btn-sm">Entrar</a>
                    <a href="{{ route('register') }}" class="btn-primary btn-sm">Criar conta</a>
                @endauth
            </div>
        </div>
    </header>
    @endunless

    <main @class(['w-full flex-1', 'pb-24 md:pb-10' => ! $full && ! $bare, 'mx-auto max-w-7xl px-3 py-5 sm:px-6 sm:py-8' => ! $full])>
        {{ $slot }}
    </main>

    @unless($full || $bare)
        <footer class="hidden border-t border-line bg-white py-6 md:block">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-6 text-xs text-muted">
                <x-logo compact/>
                <span>© {{ date('Y') }} SolvPlay · uma solução TechSolv</span>
                <span class="flex gap-4"><a href="{{ route('terms') }}" class="hover:text-primary">Termos</a><a href="{{ route('privacy') }}" class="hover:text-primary">Privacidade</a></span>
            </div>
        </footer>
    @endunless

    {{-- Navegação inferior (mobile) --}}
    @unless($bare)
    <nav class="safe-bottom fixed inset-x-0 bottom-0 z-[1010] border-t border-line bg-white/95 backdrop-blur-md md:hidden" aria-label="Navegação principal">
        <div class="mx-auto grid max-w-md grid-cols-4 px-2 pt-1.5">
            @php
                $nav = [
                    ['home', 'map', 'Mapa', request()->routeIs('home')],
                    [auth()->check() ? 'dashboard' : 'login', 'home', 'Painel', request()->routeIs('dashboard')],
                    [auth()->user()?->isOrganizer() ? 'organizer.events.create' : 'plans', auth()->user()?->isOrganizer() ? 'plus' : 'star', auth()->user()?->isOrganizer() ? 'Criar' : 'Planos', request()->routeIs('organizer.events.create', 'plans')],
                    [auth()->check() ? 'profile.edit' : 'register', 'user', 'Perfil', request()->routeIs('profile.*')],
                ];
            @endphp
            @foreach($nav as [$route, $icon, $label, $active])
                <a href="{{ route($route) }}" @class(['flex flex-col items-center gap-0.5 rounded-xl py-1.5 text-[11px] font-semibold transition', 'text-primary' => $active, 'text-muted' => ! $active])>
                    @if($icon === 'plus')
                        <span class="-mt-5 grid size-12 place-items-center rounded-2xl bg-accent text-white shadow-lg shadow-accent/30"><x-icon name="plus" class="size-6"/></span>
                    @else
                        <x-icon :name="$icon" class="size-5"/>
                    @endif
                    {{ $label }}
                </a>
            @endforeach
        </div>
    </nav>
    @endunless
</body>
</html>
