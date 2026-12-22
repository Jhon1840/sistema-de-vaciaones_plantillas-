@props(['label', 'name'])

@if ($attributes->get('type') === 'date' && ! $attributes->has('readonly'))
    <livewire:workforce-date-field :name="$name" :label="$label" :value="$attributes->get('value')" :required="$attributes->has('required')" :key="'date-'.$name" />
@else
<label class="workforce-field">
    <span>{{ $label }}</span>
    <x-filament::input.wrapper :valid="! $errors->has($name)">
        <x-filament::input :name="$name" {{ $attributes }} />
    </x-filament::input.wrapper>
</label>
@endif
