<!DOCTYPE html>
<html lang="pt-BR">
<head>@include('partials.head', ['title' => 'Calma, craque!'])</head>
<body class="grid min-h-dvh place-items-center p-6">
    <div class="text-center">
        <p class="text-6xl">🧊</p>
        <p class="mono mt-4 text-sm font-semibold text-accent">429</p>
        <h1 class="mt-1 text-2xl">Calma, craque!</h1>
        <p class="mt-2 text-muted">{{ $exception?->getMessage() && 429 === 403 ? $exception->getMessage() : 'Muitas tentativas em pouco tempo. Aguarde um instante.' }}</p>
        <a href="{{ url('/') }}" class="btn-primary mt-6">Voltar ao mapa</a>
    </div>
</body>
</html>
