<x-workforce.page :title="$account === null ? 'Nueva cuenta' : 'Editar cuenta'">
    <x-filament::section>
        <form method="post" action="{{ $account === null ? route('admin.accounts.store') : route('admin.accounts.update', $account) }}" class="workforce-stack">
            @csrf
            @if ($account !== null)
                @method('PUT')
            @endif

            <div class="workforce-grid">
                <x-workforce.input label="Nombre completo" name="name" :value="old('name', $account?->name)" maxlength="150" required />
                <x-workforce.input label="Usuario (correo electrónico)" name="email" type="email" :value="old('email', $account?->email)"
                    autocomplete="off" maxlength="200" required />
                <x-workforce.input :label="$account === null ? 'Contraseña' : 'Nueva contraseña (opcional)'" name="password" type="password"
                    autocomplete="new-password" maxlength="72" :required="$account === null" />
                <x-workforce.input label="Confirmar contraseña" name="password_confirmation" type="password"
                    autocomplete="new-password" maxlength="72" :required="$account === null" />
            </div>

            @if ($account === null)
                <x-workforce.select label="Rol" name="roles[]" :options="$roles" :selected="is_numeric(old('roles.0')) ? old('roles.0') : null"
                    placeholder="Seleccionar rol" required />
            @else
                <input type="hidden" name="roles_present" value="1">
                <fieldset class="workforce-checks">
                    <legend>Roles</legend>
                    @foreach ($roles as $id => $name)
                        <label><x-filament::input.checkbox name="roles[]" :value="$id" :checked="in_array($id, (array) old('roles', $assignedRoles))" /> {{ $name }}</label>
                    @endforeach
                </fieldset>
            @endif

            <div class="workforce-actions">
                <x-filament::button type="submit">{{ $account === null ? 'Crear cuenta' : 'Guardar cambios' }}</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="route('admin.accounts.index')">Cancelar</x-filament::button>
            </div>
        </form>
    </x-filament::section>
</x-workforce.page>
