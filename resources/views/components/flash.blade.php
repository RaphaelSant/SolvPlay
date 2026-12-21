@php
    $messages = array_filter([
        'success' => session('success'),
        'error' => session('error'),
        'warning' => session('warning'),
    ]);
    $styles = ['success' => 'bg-deep text-white', 'error' => 'bg-red-600 text-white', 'warning' => 'bg-accent text-white'];
    $icons = ['success' => 'check', 'error' => 'alert', 'warning' => 'info'];
@endphp
@if($messages)
    <div class="fixed inset-x-0 top-3 z-[2000] flex flex-col items-center gap-2 px-3 pointer-events-none">
        @foreach($messages as $type => $msg)
            <div x-data="{ show: true }" x-init="setTimeout(() => show = false, 5000)" x-show="show" x-transition.opacity.duration.300ms
                 class="pointer-events-auto flex max-w-md items-start gap-2.5 rounded-xl px-4 py-3 text-sm font-medium shadow-lg animate-pop {{ $styles[$type] }}" role="status">
                <x-icon :name="$icons[$type]" class="mt-0.5 size-4 shrink-0"/>
                <span>{{ $msg }}</span>
                <button type="button" @click="show = false" class="-mr-1 ml-2 opacity-70 hover:opacity-100" aria-label="Fechar"><x-icon name="x" class="size-4"/></button>
            </div>
        @endforeach
    </div>
@endif
