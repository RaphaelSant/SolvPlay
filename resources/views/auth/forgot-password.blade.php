<x-layouts.guest title="Recuperar senha">
    <h2 class="text-2xl">Esqueceu a senha?</h2>
    <p class="mt-1 text-sm text-muted">Informe seu e-mail e enviaremos um link para criar uma nova.</p>
    <form method="POST" action="{{ route('password.email') }}" class="mt-8 space-y-4">
        @csrf
        <x-field label="E-mail" name="email"><input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="input"></x-field>
        <button class="btn-primary btn-lg w-full">Enviar link</button>
    </form>
    <p class="mt-6 text-center text-sm"><a href="{{ route('login') }}" class="font-semibold text-primary">Voltar para o login</a></p>
</x-layouts.guest>
