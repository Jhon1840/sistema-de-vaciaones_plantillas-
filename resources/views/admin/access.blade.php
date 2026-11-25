<x-workforce.page title="Administración de accesos">
    <x-filament::section heading="Nuevo rol">
        @include('admin.role-form', ['role' => null])
    </x-filament::section>
    <x-filament::section heading="Roles y permisos">
        <div class="workforce-stack">
            @foreach ($roles as $role)
                <details>
                    <summary>{{ $role['name'] }}</summary>
                    @if (in_array($role['key'], [App\Services\AdminAccess::ADMIN, App\Services\AdminAccess::TALENT_HUMAN], true))
                        <p class="workforce-muted">Rol del sistema</p>
                        <ul>
                            @foreach ($role['key'] === App\Services\AdminAccess::ADMIN ? array_values(App\Services\AdminAccess::LABELS) : $role['permissions']->map(fn ($key) => $permissions[$key] ?? $key) as $permission)
                                <li>{{ $permission }}</li>
                            @endforeach
                        </ul>
                    @else
                        @include('admin.role-form', ['role' => $role])
                    @endif
                </details>
            @endforeach
        </div>
    </x-filament::section>
    <x-filament::section heading="Asignar roles a usuarios">
        <div class="workforce-stack">
            @forelse ($users as $user)
                <details>
                    <summary>{{ $user['name'] }} · {{ $user['email'] }}</summary>
                    <form method="post" action="{{ route('admin.access.users.update', $user['id']) }}" class="workforce-stack">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="roles_present" value="1">
                        <p>{{ $user['active'] ? 'Activo' : 'Inactivo' }} · {{ $user['email_verified_at'] ? 'Verificado' : 'Pendiente de verificación' }}</p>
                        <fieldset class="workforce-checks">
                            <legend>Roles</legend>
                            @foreach ($roles as $option)
                                <label><x-filament::input.checkbox name="roles[]" :value="$option['id']" :checked="$user['roles']->contains($option['id'])" /> {{ $option['name'] }}</label>
                            @endforeach
                        </fieldset>
                        <div><x-filament::button type="submit">Actualizar accesos</x-filament::button></div>
                    </form>
                </details>
            @empty
                <p>No hay usuarios.</p>
            @endforelse
            @if ($users->hasPages())
                <x-workforce.pagination :paginator="$users" />
            @endif
        </div>
    </x-filament::section>
</x-workforce.page>
