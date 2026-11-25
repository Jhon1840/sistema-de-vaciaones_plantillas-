<x-workforce.auth title="Iniciar sesión">
    <form method="post" action="{{ route('login.store') }}" class="workforce-stack">
        @csrf
        <x-workforce.input label="Correo electrónico" name="email" type="email" :value="old('email')" autocomplete="username" autofocus required />
        <x-workforce.input label="Contraseña" name="password" type="password" autocomplete="current-password" required />
        <label><x-filament::input.checkbox name="remember" value="1" /> Recordar mi sesión</label>
        <x-filament::button type="submit">Iniciar sesión</x-filament::button>
    </form>
    @if (Route::has('passkey.login'))
        <x-workforce.passkey-button mode="login" />
    @endif
    @if ($canResetPassword)
        <a class="workforce-link" href="{{ route('password.request') }}">Olvidé mi contraseña</a>
    @endif
</x-workforce.auth>
