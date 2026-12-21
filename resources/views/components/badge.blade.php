@props(['color' => 'gray'])
@php
    $map = [
        'green' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/15',
        'blue' => 'bg-primary-50 text-primary ring-primary/15',
        'orange' => 'bg-accent-50 text-accent-600 ring-accent/20',
        'red' => 'bg-red-50 text-red-700 ring-red-600/15',
        'gray' => 'bg-slate-100 text-muted ring-slate-500/10',
        'deep' => 'bg-deep text-white ring-deep',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'badge ring-1 ring-inset '.($map[$color] ?? $map['gray'])]) }}>{{ $slot }}</span>
