@props(['icon' => 'info', 'title', 'text' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center justify-center text-center px-6 py-10']) }}>
    <span class="grid size-14 place-items-center rounded-2xl bg-primary-50 text-primary"><x-icon :name="$icon" class="size-7"/></span>
    <h3 class="mt-4 text-base">{{ $title }}</h3>
    @if($text)<p class="mt-1 max-w-sm text-sm text-muted">{{ $text }}</p>@endif
    @if(trim($slot))<div class="mt-5">{{ $slot }}</div>@endif
</div>
