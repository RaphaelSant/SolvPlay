@props(['event', 'href' => null, 'meta' => null])
@php
    $slots = $event->availableSlots();
    $pct = min(100, round($event->occupiedSlots() / max(1, $event->max_participants) * 100));
@endphp
<a href="{{ $href ?? route('events.show', $event) }}" {{ $attributes->merge(['class' => 'card group block overflow-hidden transition hover:-translate-y-0.5 hover:shadow-(--shadow-float) animate-fade-up']) }}>
    <div class="flex items-stretch">
        <div class="flex w-20 shrink-0 flex-col items-center justify-center gap-0.5 text-white" style="background: {{ $event->sport->color }}">
            <span class="text-2xl leading-none">{{ $event->sport->emoji }}</span>
            <span class="mono mt-1 text-[11px] font-semibold uppercase">{{ $event->starts_at->translatedFormat('d M') }}</span>
            <span class="mono text-sm font-semibold">{{ $event->starts_at->format('H:i') }}</span>
        </div>
        <div class="min-w-0 flex-1 p-3.5">
            <div class="flex items-start justify-between gap-2">
                <h3 class="truncate text-[15px] group-hover:text-primary">{{ $event->title }}</h3>
                <x-badge :color="$event->status->color()" class="shrink-0">{{ $event->status->label() }}</x-badge>
            </div>
            <p class="mt-0.5 flex items-center gap-1 truncate text-xs text-muted"><x-icon name="pin" class="size-3.5 shrink-0"/>{{ $event->venue->name }}</p>
            <div class="mt-2.5 flex items-center gap-2">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-surface"><div class="h-full rounded-full {{ $slots ? 'bg-primary' : 'bg-accent' }}" style="width: {{ $pct }}%"></div></div>
                <span class="mono text-[11px] text-muted">{{ $event->occupiedSlots() }}/{{ $event->max_participants }}</span>
            </div>
            @if($meta)<div class="mt-2">{{ $meta }}</div>@endif
        </div>
    </div>
</a>
