<x-workforce.auth title="Restablecer contraseña">
    <form method="post" action="{{ route('password.update') }}" class="workforce-stack">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-workforce.input label="Correo electrónico" name="email" type="email" :value="old('email', $email)" autocomplete="email" required />
        <x-workforce.input label="Nueva contraseña" name="password" type="password" autocomplete="new-password" :passwordrules="$passwordRules" required />
        <x-workforce.input label="Confirmar contraseña" name="password_confirmation" type="password" autocomplete="new-password" required />
        <x-filament::button type="submit">Restablecer contraseña</x-filament::button>
    </form>
</x-workforce.auth>
