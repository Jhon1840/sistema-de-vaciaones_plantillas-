<x-workforce.page title="Administración de accesos">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.accounts.index')">Cuentas de usuario</x-filament::button>
    </x-slot>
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
</x-workforce.page>
