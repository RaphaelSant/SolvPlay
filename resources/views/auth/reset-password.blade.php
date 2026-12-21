<x-layouts.guest title="Nova senha">
    <h2 class="text-2xl">Crie uma nova senha</h2>
    <form method="POST" action="{{ route('password.update') }}" class="mt-8 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-field label="E-mail" name="email"><input id="email" name="email" type="email" value="{{ old('email', $email) }}" required class="input"></x-field>
        <x-field label="Nova senha" name="password" hint="Mín. 8, letras e números"><input id="password" name="password" type="password" required autocomplete="new-password" class="input"></x-field>
        <x-field label="Confirmar senha" name="password_confirmation"><input id="password_confirmation" name="password_confirmation" type="password" required class="input"></x-field>
        <button class="btn-primary btn-lg w-full">Salvar senha</button>
    </form>
</x-layouts.guest>
