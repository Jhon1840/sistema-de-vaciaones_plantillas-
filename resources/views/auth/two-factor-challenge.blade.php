<x-workforce.auth title="Autenticación de dos factores">
    <form method="post" action="{{ route('two-factor.login.store') }}" class="workforce-stack">
        @csrf
        <x-workforce.input label="Código de la aplicación" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" autofocus required />
        <x-filament::button type="submit">Verificar código</x-filament::button>
    </form>
    <details @if ($errors->has('recovery_code')) open @endif>
        <summary>Usar un código de recuperación</summary>
        <form method="post" action="{{ route('two-factor.login.store') }}" class="workforce-stack">
            @csrf
            <x-workforce.input label="Código de recuperación" name="recovery_code" autocomplete="off" required />
            <x-filament::button type="submit">Verificar código de recuperación</x-filament::button>
        </form>
    </details>
</x-workforce.auth>
