@props(['label', 'value', 'icon' => null, 'hint' => null, 'tone' => 'primary'])
@php
    $tones = ['primary' => 'bg-primary-50 text-primary', 'accent' => 'bg-accent-50 text-accent', 'deep' => 'bg-deep/5 text-deep', 'green' => 'bg-emerald-50 text-emerald-600', 'red' => 'bg-red-50 text-red-600'];
@endphp
<div {{ $attributes->merge(['class' => 'card card-pad animate-fade-up']) }}>
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="kpi-label">{{ $label }}</p>
            <p class="kpi-value mt-1.5 truncate">{{ $value }}</p>
            @if($hint)<p class="mt-1 text-xs text-muted">{{ $hint }}</p>@endif
        </div>
        @if($icon)
            <span class="grid size-10 shrink-0 place-items-center rounded-xl {{ $tones[$tone] ?? $tones['primary'] }}"><x-icon :name="$icon" class="size-5"/></span>
        @endif
    </div>
</div>
