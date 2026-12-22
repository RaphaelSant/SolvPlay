<x-layouts.app title="Conectar TV" :bare="true" :full="true">
    <div x-data="tvPair({ statusUrl: @js(route('tv.status')) })" class="flex min-h-dvh flex-col items-center justify-center gap-8 bg-deep p-8 text-center text-white">
        <x-logo dark/>
        <div class="grid items-center gap-10 md:grid-cols-[auto_1fr] md:text-left">
            <div x-data="qrCode(@js($pairUrl))" class="mx-auto size-64 rounded-3xl bg-white p-3 lg:size-80"></div>
            <div class="max-w-md">
                <h1 class="text-3xl font-semibold lg:text-4xl">Conectar o telão</h1>
                <ol class="mt-5 space-y-2 text-lg text-white/80">
                    <li>1. Aponte a câmera do celular do organizador para o QR code.</li>
                    <li>2. Escolha a partida.</li>
                    <li>3. O placar abre aqui sozinho.</li>
                </ol>
                <p class="mt-8 text-sm uppercase tracking-[0.2em] text-white/50">ou digite no painel da partida</p>
                <p class="mono mt-2 text-6xl font-semibold tracking-[0.25em] text-accent">{{ $pairing->code }}</p>
                <p class="mt-4 text-sm text-white/50">O código vale {{ \App\Models\TvPairing::TTL_MINUTES }} minutos e é renovado sozinho.</p>
            </div>
        </div>
        <p class="flex items-center gap-2 text-sm text-white/60"><span class="live-dot"></span> Aguardando o organizador…</p>
    </div>
</x-layouts.app>
