@props(['name', 'label', 'value' => null])

<label class="workforce-field">
    <span>{{ $label }}</span>
    <textarea class="workforce-textarea" name="{{ $name }}" {{ $attributes }}>{{ old($name, $value) }}</textarea>
</label>
