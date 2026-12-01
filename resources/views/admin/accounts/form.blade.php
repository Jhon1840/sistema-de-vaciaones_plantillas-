<x-workforce.page :title="$account === null ? 'Nueva cuenta' : 'Editar cuenta'">
    <x-filament::section>
        <form id="account-form" method="post" action="{{ $account === null ? route('admin.accounts.store') : route('admin.accounts.update', $account) }}" class="workforce-stack">
            @csrf
            @if ($account !== null)
                @method('PUT')
            @endif

            <div class="workforce-grid">
                <x-workforce.input label="Nombre completo" name="name" :value="old('name', $account?->name)" maxlength="150" required />
                <x-workforce.input label="Usuario (correo electrónico)" name="email" type="email" :value="old('email', $account?->email)"
                    autocomplete="off" maxlength="200" required />
                <x-workforce.password-input :label="$account === null ? 'Contraseña' : 'Nueva contraseña (opcional)'" name="password"
                    toggle-label="Mostrar contraseña" :maxlength="$maxPasswordBytes" :required="$account === null" aria-describedby="account-password-rules">
                    <ul id="account-password-rules" class="workforce-password-rules" role="list" aria-live="polite"
                        data-min-length="{{ $passwordRules['min'] }}" data-max-bytes="{{ $maxPasswordBytes }}">
                        @foreach (array_filter([
                            'minLength' => 'Al menos '.$passwordRules['min'].' caracteres',
                            'mixedCase' => $passwordRules['mixedCase'] ? 'Una mayúscula y una minúscula' : null,
                            'letters' => $passwordRules['letters'] && ! $passwordRules['mixedCase'] ? 'Al menos una letra' : null,
                            'numbers' => $passwordRules['numbers'] ? 'Al menos un número' : null,
                            'symbols' => $passwordRules['symbols'] ? 'Al menos un símbolo' : null,
                            'maxBytes' => 'Hasta '.$maxPasswordBytes.' bytes',
                        ]) as $rule => $description)
                            <li data-password-rule="{{ $rule }}">
                                <span data-password-marker aria-hidden="true">○</span>
                                {{ $description }}
                                <span class="fi-sr-only" data-password-status></span>
                            </li>
                        @endforeach
                    </ul>
                </x-workforce.password-input>
                <x-workforce.password-input label="Confirmar contraseña" name="password_confirmation" toggle-label="Mostrar confirmación de contraseña"
                    :maxlength="$maxPasswordBytes" :required="$account === null" />
            </div>

            @if ($account === null)
                <x-workforce.select label="Rol" name="roles[]" :options="$roles" :selected="is_numeric(old('roles.0')) ? old('roles.0') : null"
                    placeholder="Seleccionar rol" required />
                <p class="workforce-muted">Superadministrador da acceso a todos los módulos y permite gestionar cuentas y roles.</p>
            @else
                <input type="hidden" name="roles_present" value="1">
                <fieldset class="workforce-checks">
                    <legend>Roles</legend>
                    @foreach ($roles as $id => $name)
                        <label><x-filament::input.checkbox name="roles[]" :value="$id" :checked="in_array($id, (array) old('roles', $assignedRoles))" /> {{ $name }}</label>
                    @endforeach
                </fieldset>
                <p class="workforce-muted">Los permisos de los roles seleccionados se combinan. Superadministrador da acceso completo.</p>
            @endif

            <div class="workforce-actions">
                <x-filament::button type="submit">{{ $account === null ? 'Crear cuenta' : 'Guardar cambios' }}</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="route('admin.accounts.index')">Cancelar</x-filament::button>
            </div>
        </form>
    </x-filament::section>
    <script type="module" src="{{ asset('account-password.js') }}"></script>
</x-workforce.page>
