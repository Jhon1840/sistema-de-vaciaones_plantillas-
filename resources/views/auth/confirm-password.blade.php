<x-workforce.auth title="Confirma tu contraseña">
    <p>Confirma tu identidad para continuar.</p>
    <form method="post" action="{{ route('password.confirm.store') }}" class="workforce-stack">
        @csrf
        <x-workforce.input label="Contraseña" name="password" type="password" autocomplete="current-password" autofocus required />
        <x-filament::button type="submit">Confirmar contraseña</x-filament::button>
    </form>
    @if (Route::has('passkey.confirm'))
        <x-workforce.passkey-button mode="confirm" />
    @endif
</x-workforce.auth>
