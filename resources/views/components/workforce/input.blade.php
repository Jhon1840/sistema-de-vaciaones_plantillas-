@props(['label', 'name'])

<label class="workforce-field">
    <span>{{ $label }}</span>
    <x-filament::input.wrapper :valid="! $errors->has($name)">
        <x-filament::input :name="$name" {{ $attributes }} />
    </x-filament::input.wrapper>
</label>
