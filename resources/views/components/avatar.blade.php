@props(['user' => null, 'name' => null, 'size' => 'size-9'])
@php
    $label = $name ?? $user?->name ?? '?';
    $parts = preg_split('/\s+/', trim($label));
    $ini = mb_strtoupper(mb_substr($parts[0] ?? '?', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    $hue = crc32($label) % 360;
@endphp
@if($user?->avatar_url)
    <img src="{{ $user->avatar_url }}" alt="" {{ $attributes->merge(['class' => "$size rounded-full object-cover ring-2 ring-white"]) }}>
@else
    <span {{ $attributes->merge(['class' => "$size inline-grid shrink-0 place-items-center rounded-full text-xs font-semibold text-white ring-2 ring-white"]) }} style="background: hsl({{ $hue }} 55% 42%)">{{ $ini }}</span>
@endif
