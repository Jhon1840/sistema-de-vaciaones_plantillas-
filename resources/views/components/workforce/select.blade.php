@props(['name', 'label', 'options', 'selected' => null, 'placeholder' => null, 'id' => null])

@php($fieldId = $id ?? 'field-' . Illuminate\Support\Str::uuid())

<div class="workforce-field">
    <label for="{{ $fieldId }}">{{ $label }}</label>
    <x-filament::input.wrapper :valid="! $errors->has($name)">
        <x-filament::input.select :id="$fieldId" :name="$name" {{ $attributes }}>
            @if ($placeholder !== null)
                <option value="">{{ $placeholder }}</option>
            @endif
            @foreach ($options as $value => $caption)
                <option value="{{ $value }}" @selected((string) $selected === (string) $value)>{{ $caption }}</option>
            @endforeach
        </x-filament::input.select>
    </x-filament::input.wrapper>
</div>
