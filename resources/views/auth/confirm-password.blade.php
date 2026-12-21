<x-layouts.guest title="Confirmar senha">
    <span class="grid size-12 place-items-center rounded-2xl bg-accent-50 text-accent"><x-icon name="shield" class="size-6"/></span>
    <h2 class="mt-4 text-2xl">Área protegida</h2>
    <p class="mt-1 text-sm text-muted">Por segurança, confirme sua senha para continuar.</p>
    <form method="POST" action="{{ route('password.confirm') }}" class="mt-8 space-y-4">
        @csrf
        <x-field label="Senha" name="password"><input id="password" name="password" type="password" required autofocus autocomplete="current-password" class="input"></x-field>
        <button class="btn-primary btn-lg w-full">Confirmar</button>
    </form>
</x-layouts.guest>
