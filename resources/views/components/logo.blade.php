@props(['dark' => false, 'compact' => false])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-2']) }}>
    <svg class="size-8 shrink-0" viewBox="0 0 40 40" aria-hidden="true">
        <rect width="40" height="40" rx="11" fill="{{ $dark ? '#ffffff' : '#12649E' }}"/>
        <path d="M20 8.5c-5.2 0-9.3 4-9.3 9.1 0 6.4 7.6 13.1 8.5 13.9.5.4 1.1.4 1.6 0 .9-.8 8.5-7.5 8.5-13.9 0-5.1-4.1-9.1-9.3-9.1Z" fill="{{ $dark ? '#12649E' : '#ffffff' }}"/>
        <circle cx="20" cy="17.6" r="4.2" fill="#F17A1C"/>
    </svg>
    @unless($compact)
        <span class="text-lg font-semibold tracking-tight {{ $dark ? 'text-white' : 'text-deep' }}">Solv<span class="text-accent">Play</span></span>
    @endunless
</span>
