<x-workforce.page title="Mi perfil">
    <x-workforce.settings-nav />
    <x-filament::section heading="Información de la cuenta">
        <form method="post" action="{{ route('profile.update') }}" class="workforce-stack">
            @csrf
            @method('PATCH')
            <x-workforce.input label="Nombre" name="name" autocomplete="name" :value="old('name', auth()->user()->name)" required />
            <x-workforce.input label="Correo electrónico" name="email" type="email" autocomplete="email" :value="old('email', auth()->user()->email)" required />
            <div><x-filament::button type="submit">Guardar perfil</x-filament::button></div>
        </form>
        @if ($mustVerifyEmail && !auth()->user()->hasVerifiedEmail())
            <form method="post" action="{{ route('verification.send') }}" class="workforce-stack workforce-pagination">
                @csrf
                <p>Tu correo electrónico está pendiente de verificación.</p>
                @if ($status === 'verification-link-sent')
                    <p role="status">Se envió un nuevo enlace.</p>
                @else
                    <div><x-filament::button color="gray" type="submit">Reenviar enlace de verificación</x-filament::button></div>
                @endif
            </form>
        @endif
    </x-filament::section>
    @if (auth()->user()->hasVerifiedEmail())
        <x-filament::section heading="Eliminar cuenta">
            <form method="post" action="{{ route('profile.destroy') }}" class="workforce-stack" onsubmit="return confirm('¿Eliminar permanentemente tu cuenta?')">
                @csrf
                @method('DELETE')
                <x-workforce.input label="Contraseña actual" name="password" type="password" autocomplete="current-password" required />
                <div><x-filament::button type="submit" color="danger">Eliminar cuenta</x-filament::button></div>
            </form>
        </x-filament::section>
    @endif
</x-workforce.page>
