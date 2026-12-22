<div class="workforce-field" x-data>
    {{ $this->form }}
    {{-- Keep ordinary form submissions and the leave preview on ISO calendar dates. --}}
    <input type="hidden" name="{{ $name }}" value="{{ substr($data[$name] ?? '', 0, 10) }}"
        x-on:input="$wire.data.{{ $name }} = $el.value || null"
        x-effect="
            const date = ($wire.data.{{ $name }} || '').slice(0, 10)
            if ($el.value !== date) {
                $el.value = date
                $el.dispatchEvent(new Event('input', { bubbles: true }))
                $el.dispatchEvent(new Event('change', { bubbles: true }))
            }
        ">
</div>
