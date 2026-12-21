@props(['title' => null])
<!DOCTYPE html>
<html lang="pt-BR">
<head>@include('partials.head', ['title' => $title])</head>
<body class="min-h-dvh">
    <x-flash/>
    <div class="grid min-h-dvh lg:grid-cols-2">
        <div class="relative hidden overflow-hidden bg-deep lg:block">
            <div class="absolute inset-0 opacity-[0.07]" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 22px 22px"></div>
            <div class="absolute -left-24 top-1/3 size-96 rounded-full bg-primary/40 blur-3xl"></div>
            <div class="absolute -right-20 bottom-10 size-72 rounded-full bg-accent/30 blur-3xl"></div>
            <div class="relative flex h-full flex-col justify-between p-12">
                <a href="{{ route('home') }}"><x-logo dark/></a>
                <div>
                    <p class="mono text-xs uppercase tracking-[0.2em] text-accent">Partidas perto de você</p>
                    <h1 class="mt-3 max-w-md text-4xl font-semibold leading-tight text-white">Encontre o jogo, monte o time e veja quem foi o craque do dia.</h1>
                    <div class="mt-10 grid max-w-md grid-cols-3 gap-3">
                        @foreach([['⚽', 'Futebol'], ['🏐', 'Vôlei'], ['🏀', 'Basquete']] as [$e, $n])
                            <div class="rounded-2xl border border-white/10 bg-white/5 p-4 text-center backdrop-blur"><span class="text-3xl">{{ $e }}</span><p class="mt-2 text-xs font-medium text-white/70">{{ $n }}</p></div>
                        @endforeach
                    </div>
                </div>
                <p class="text-xs text-white/40">© {{ date('Y') }} SolvPlay · TechSolv</p>
            </div>
        </div>
        <div class="flex flex-col justify-center px-5 py-10 sm:px-10">
            <div class="mx-auto w-full max-w-md">
                <a href="{{ route('home') }}" class="mb-8 inline-block lg:hidden"><x-logo/></a>
                {{ $slot }}
            </div>
        </div>
    </div>
</body>
</html>
