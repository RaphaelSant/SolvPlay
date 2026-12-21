<x-layouts.guest title="Criar conta">
    <h2 class="text-2xl">Crie sua conta</h2>
    <p class="mt-1 text-sm text-muted">Leva menos de um minuto. Bora jogar!</p>

    <form method="POST" action="{{ route('register') }}" class="mt-8 space-y-4" x-data="{ role: @js(old('role', 'player')) }">
        @csrf
        <div class="grid grid-cols-2 gap-2">
            @foreach(['player' => ['🏃', 'Quero jogar', 'Encontrar partidas'], 'organizer' => ['📋', 'Quero organizar', 'Criar e gerenciar']] as $val => [$emoji, $t, $d])
                <label class="cursor-pointer rounded-2xl border-2 p-3.5 transition" :class="role === '{{ $val }}' ? 'border-primary bg-primary-50' : 'border-line bg-white hover:border-primary/40'">
                    <input type="radio" name="role" value="{{ $val }}" x-model="role" class="sr-only">
                    <span class="text-2xl">{{ $emoji }}</span>
                    <span class="mt-1 block text-sm font-semibold">{{ $t }}</span>
                    <span class="block text-xs text-muted">{{ $d }}</span>
                </label>
            @endforeach
        </div>
        <x-field label="Nome completo" name="name">
            <input id="name" name="name" value="{{ old('name') }}" required autocomplete="name" class="input @error('name') input-error @enderror">
        </x-field>
        <x-field label="E-mail" name="email">
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autocomplete="email" class="input @error('email') input-error @enderror">
        </x-field>
        <div class="grid grid-cols-2 gap-3">
            <x-field label="Celular" name="phone"><input id="phone" name="phone" value="{{ old('phone') }}" inputmode="tel" placeholder="(11) 99999-9999" class="input"></x-field>
            <x-field label="Cidade" name="city"><input id="city" name="city" value="{{ old('city') }}" class="input"></x-field>
        </div>
        <div>
            <p class="label">Esportes que você curte</p>
            <div class="flex flex-wrap gap-2">
                @foreach($sports as $s)
                    <label class="chip has-checked:chip-on"><input type="checkbox" name="preferred_sports[]" value="{{ $s->id }}" class="sr-only" @checked(in_array($s->id, old('preferred_sports', [])))>{{ $s->emoji }} {{ $s->name }}</label>
                @endforeach
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <x-field label="Senha" name="password" hint="Mín. 8, letras e números"><input id="password" name="password" type="password" required autocomplete="new-password" class="input @error('password') input-error @enderror"></x-field>
            <x-field label="Confirmar senha" name="password_confirmation"><input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password" class="input"></x-field>
        </div>
        <div class="space-y-2 rounded-2xl bg-white p-4 ring-1 ring-line">
            <label class="flex items-start gap-2.5 text-sm"><input type="checkbox" name="lgpd" value="1" class="checkbox mt-0.5" required @checked(old('lgpd'))>
                <span>Li e aceito os <a href="{{ route('terms') }}" target="_blank" class="font-semibold text-primary">Termos de Uso</a> e a <a href="{{ route('privacy') }}" target="_blank" class="font-semibold text-primary">Política de Privacidade</a>, incluindo o uso da minha localização para encontrar partidas.</span></label>
            @error('lgpd')<p class="error">{{ $message }}</p>@enderror
            <label class="flex items-start gap-2.5 text-sm text-muted"><input type="checkbox" name="marketing_opt_in" value="1" class="checkbox mt-0.5" @checked(old('marketing_opt_in'))> Quero receber novidades e partidas recomendadas (opcional).</label>
        </div>
        <button class="btn-primary btn-lg w-full">Criar conta</button>
    </form>
    <p class="mt-6 text-center text-sm text-muted">Já tem conta? <a href="{{ route('login') }}" class="font-semibold text-primary">Entrar</a></p>
</x-layouts.guest>
