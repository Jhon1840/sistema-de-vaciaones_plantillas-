<x-workforce.auth title="Verifica tu correo electrónico">
    <p>Abre el enlace que enviamos a tu correo electrónico para entrar al panel.</p>
    <form method="post" action="{{ route('verification.send') }}">
        @csrf
        <x-filament::button type="submit">Reenviar enlace de verificación</x-filament::button>
    </form>
    <form method="post" action="{{ route('logout') }}">
        @csrf
        <x-filament::button type="submit" color="gray">Cerrar sesión</x-filament::button>
    </form>
</x-workforce.auth>
