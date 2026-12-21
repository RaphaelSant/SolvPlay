@props(['label', 'value', 'icon' => null, 'hint' => null, 'tone' => 'primary'])
@php
    $tones = ['primary' => 'bg-primary-50 text-primary', 'accent' => 'bg-accent-50 text-accent', 'deep' => 'bg-deep/5 text-deep', 'green' => 'bg-emerald-50 text-emerald-600', 'red' => 'bg-red-50 text-red-600'];
@endphp
<div {{ $attributes->merge(['class' => 'card card-pad relative animate-fade-up']) }}>
    @if($icon)
        {{-- Ícone no canto: não disputa largura com o valor nos cards estreitos do mobile --}}
        <span class="absolute right-3 top-3 grid size-8 place-items-center rounded-lg sm:right-4 sm:top-4 sm:size-10 sm:rounded-xl {{ $tones[$tone] ?? $tones['primary'] }}"><x-icon :name="$icon" class="size-4 sm:size-5"/></span>
    @endif
    <p @class(['kpi-label leading-snug', 'pr-11 sm:pr-14' => $icon])>{{ $label }}</p>
    <p class="mono mt-1.5 break-words text-xl leading-tight font-semibold tabular-nums text-ink sm:text-2xl xl:text-3xl">{{ $value }}</p>
    @if($hint)<p class="mt-1 text-xs text-muted">{{ $hint }}</p>@endif
</div>
