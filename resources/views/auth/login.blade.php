<x-layouts.guest title="Entrar">
    <h2 class="text-2xl">Bem-vindo de volta 👋</h2>
    <p class="mt-1 text-sm text-muted">Entre para ver suas partidas e estatísticas.</p>

    <form method="POST" action="{{ route('login') }}" class="mt-8 space-y-4">
        @csrf
        <x-field label="E-mail" name="email">
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="email" class="input @error('email') input-error @enderror">
        </x-field>
        <x-field name="password">
            <div class="mb-1.5 flex items-center justify-between"><label for="password" class="label mb-0">Senha</label><a href="{{ route('password.request') }}" class="text-xs font-semibold text-primary">Esqueci a senha</a></div>
            <input id="password" name="password" type="password" required autocomplete="current-password" class="input">
        </x-field>
        <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="remember" class="checkbox"> Manter conectado</label>
        <button class="btn-primary btn-lg w-full">Entrar</button>
    </form>
    <p class="mt-6 text-center text-sm text-muted">Ainda não tem conta? <a href="{{ route('register') }}" class="font-semibold text-primary">Cadastre-se grátis</a></p>
</x-layouts.guest>
