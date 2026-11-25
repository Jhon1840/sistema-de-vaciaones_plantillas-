<x-workforce.auth title="Recuperar contraseña">
    <p>Te enviaremos un enlace para restablecer tu contraseña.</p>
    <form method="post" action="{{ route('password.email') }}" class="workforce-stack">
        @csrf
        <x-workforce.input label="Correo electrónico" name="email" type="email" :value="old('email')" autocomplete="email" autofocus required />
        <x-filament::button type="submit">Enviar enlace</x-filament::button>
    </form>
    <a class="workforce-link" href="{{ route('login') }}">Volver a iniciar sesión</a>
</x-workforce.auth>
