@props(['label' => null, 'name', 'hint' => null])
<div {{ $attributes->only('class') }}>
    @if($label)<label for="{{ $name }}" class="label">{{ $label }}</label>@endif
    {{ $slot }}
    @if($hint && ! $errors->has($name))<p class="hint">{{ $hint }}</p>@endif
    @error($name)<p class="error">{{ $message }}</p>@enderror
</div>
