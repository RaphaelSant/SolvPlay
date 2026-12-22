<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<meta name="theme-color" content="#0B2D47">
<meta name="app-base" content="{{ rtrim(route('home'), '/') }}/">
<link rel="manifest" href="{{ route('manifest') }}">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="SolvPlay">
<title>{{ isset($title) ? $title.' · ' : '' }}SolvPlay — partidas perto de você</title>
<meta name="description" content="{{ $description ?? 'Encontre partidas de futebol, futsal, vôlei e basquete perto de você. Organize, monte times e acompanhe estatísticas.' }}">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='11' fill='%2312649E'/%3E%3Cpath d='M20 8.5c-5.2 0-9.3 4-9.3 9.1 0 6.4 7.6 13.1 8.5 13.9.5.4 1.1.4 1.6 0 .9-.8 8.5-7.5 8.5-13.9 0-5.1-4.1-9.1-9.3-9.1Z' fill='%23fff'/%3E%3Ccircle cx='20' cy='17.6' r='4.2' fill='%23F17A1C'/%3E%3C/svg%3E">
{{ $meta ?? '' }}
@vite(['resources/css/app.css', 'resources/js/app.js'])
