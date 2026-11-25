@props(['mode'])

@php
    [$options, $submit, $caption] = match ($mode) {
        'login' => ['passkey.login-options', 'passkey.login', 'Iniciar sesión con una passkey'],
        'confirm' => ['passkey.confirm-options', 'passkey.confirm', 'Confirmar con una passkey'],
        'register' => ['passkey.registration-options', 'passkey.store', 'Registrar passkey'],
    };
@endphp
<form class="workforce-stack" data-passkey="{{ $mode }}" data-options="{{ route($options) }}" action="{{ route($submit) }}" method="post">
    @csrf
    @if ($mode === 'register')
        <x-workforce.input label="Nombre de la passkey" name="name" maxlength="255" required />
    @endif
    <x-filament::button color="gray" type="submit">{{ $caption }}</x-filament::button>
    <p role="status" data-passkey-status></p>
</form>
@once
    <script type="module" src="{{ asset('passkeys.js') }}"></script>
@endonce
