<!DOCTYPE html>
<html lang="pt-BR">
<head>@include('partials.head', ['title' => 'Em manutenção'])</head>
<body class="grid min-h-dvh place-items-center p-6">
    <div class="text-center">
        <p class="text-6xl">🛠️</p>
        <p class="mono mt-4 text-sm font-semibold text-accent">503</p>
        <h1 class="mt-1 text-2xl">Em manutenção</h1>
        <p class="mt-2 text-muted">{{ $exception?->getMessage() && 503 === 403 ? $exception->getMessage() : 'Voltamos em instantes.' }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">Voltar ao mapa</a>
    </div>
</body>
</html>
