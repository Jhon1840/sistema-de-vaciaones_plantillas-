@props(['label', 'name', 'toggleLabel'])

<div class="workforce-field">
    <label for="account-{{ $name }}">{{ $label }}</label>
    <x-filament::input.wrapper :valid="! $errors->has($name)" inline-suffix>
        <x-filament::input id="account-{{ $name }}" :name="$name" type="password" autocomplete="new-password" {{ $attributes }} />

        <x-slot name="suffix">
            <span class="fi-input-wrp-actions">
                <button type="button" class="workforce-password-toggle" data-password-toggle aria-controls="account-{{ $name }}"
                    aria-label="{{ $toggleLabel }}" aria-pressed="false" hidden>
                    <x-filament::icon icon="heroicon-o-eye" :size="\Filament\Support\Enums\IconSize::Medium" data-password-show />
                    <x-filament::icon icon="heroicon-o-eye-slash" :size="\Filament\Support\Enums\IconSize::Medium" data-password-hide />
                </button>
            </span>
        </x-slot>
    </x-filament::input.wrapper>
    {{ $slot }}
</div>
