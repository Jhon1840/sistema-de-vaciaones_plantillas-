<x-workforce.page title="Seguridad">
    <x-workforce.settings-nav />
    <x-filament::section heading="Cambiar contraseña">
        <form action="{{ route('user-password.update') }}" method="post" class="workforce-stack">
            @csrf
            @method('PUT')
            <x-workforce.input label="Contraseña actual" name="current_password" type="password" autocomplete="current-password" required />
            <x-workforce.input label="Nueva contraseña" name="password" type="password" autocomplete="new-password" :passwordrules="$passwordRules" required />
            <x-workforce.input label="Confirmar contraseña" name="password_confirmation" type="password" autocomplete="new-password" required />
            <div><x-filament::button type="submit">Actualizar contraseña</x-filament::button></div>
        </form>
    </x-filament::section>
    @if ($canManageTwoFactor)
        <x-filament::section heading="Autenticación de dos factores">
            <div class="workforce-stack">
                <p>{{ $twoFactorEnabled ? 'Activada' : 'Desactivada' }}</p>
                @if (! $twoFactorEnabled && $requiresConfirmation && auth()->user()->two_factor_secret)
                    <p>Escanea el código QR con tu aplicación de autenticación e ingresa el código que genera.</p>
                    <img width="180" height="180" alt="Código QR de autenticación" src="data:image/svg+xml;base64,{{ base64_encode(auth()->user()->twoFactorQrCodeSvg()) }}">
                    <details>
                        <summary>Ver clave de configuración manual</summary>
                        <code>{{ decrypt(auth()->user()->two_factor_secret) }}</code>
                    </details>
                    <form action="{{ route('two-factor.confirm') }}" method="post" class="workforce-stack">
                        @csrf
                        <x-workforce.input label="Código de verificación" name="code" inputmode="numeric" pattern="[0-9]{6}" autocomplete="one-time-code" required />
                        <div><x-filament::button type="submit">Confirmar activación</x-filament::button></div>
                    </form>
                @elseif (!$twoFactorEnabled)
                    <form action="{{ route('two-factor.enable') }}" method="post">
                        @csrf
                        <x-filament::button type="submit">Activar segundo factor</x-filament::button>
                    </form>
                @endif
                @if ($twoFactorEnabled)
                    <details>
                        <summary>Ver códigos de recuperación</summary>
                        <ul>
                            @foreach (auth()->user()->recoveryCodes() as $code)
                                <li><code>{{ $code }}</code></li>
                            @endforeach
                        </ul>
                    </details>
                    <form action="{{ route('two-factor.regenerate-recovery-codes') }}" method="post" onsubmit="return confirm('¿Reemplazar todos los códigos de recuperación?')">
                        @csrf
                        <x-filament::button type="submit" color="gray">Generar nuevos códigos</x-filament::button>
                    </form>
                @endif
                @if (auth()->user()->two_factor_secret)
                    <form action="{{ route('two-factor.disable') }}" method="post">
                        @csrf
                        @method('DELETE')
                        <x-filament::button type="submit" color="danger">{{ $twoFactorEnabled ? 'Desactivar segundo factor' : 'Cancelar configuración' }}</x-filament::button>
                    </form>
                @endif
            </div>
        </x-filament::section>
    @endif
    @if ($canManagePasskeys)
        <x-filament::section heading="Passkeys">
            <div class="workforce-stack">
                @forelse ($passkeys as $passkey)
                    <form class="workforce-actions" action="{{ route('passkey.destroy', $passkey['id']) }}" method="post" onsubmit="return confirm('¿Eliminar esta passkey?')">
                        @csrf
                        @method('DELETE')
                        <div>
                            <strong>{{ $passkey['name'] }}</strong>
                            <p class="workforce-muted">{{ $passkey['authenticator'] }} · Creada {{ $passkey['created_at_diff'] }} · {{ $passkey['last_used_at_diff'] ? 'Último uso ' . $passkey['last_used_at_diff'] : 'Sin usar' }}</p>
                        </div>
                        <x-filament::button type="submit" color="danger">Eliminar</x-filament::button>
                    </form>
                @empty
                    <p>No hay passkeys registradas.</p>
                @endforelse
                <x-workforce.passkey-button mode="register" />
            </div>
        </x-filament::section>
    @endif
</x-workforce.page>
