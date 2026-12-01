<x-workforce.page title="Roles y permisos">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.accounts.index')">Asignar roles a cuentas</x-filament::button>
    </x-slot>

    @php
        $submittedRole = old('role_form');
    @endphp
    <x-filament::section>
        <details class="workforce-role" {{ $submittedRole === 'new' ? 'open' : '' }}>
            <summary>Crear rol</summary>
            @include('admin.role-form', ['role' => null])
        </details>
    </x-filament::section>

    <x-filament::section heading="Roles disponibles">
        <div class="workforce-role-list">
            @foreach ($roles as $role)
                @php
                    $isSuperadmin = $role['key'] === App\Services\AdminAccess::ADMIN;
                    $isSystemRole = $isSuperadmin || $role['key'] === App\Services\AdminAccess::TALENT_HUMAN;
                @endphp
                <details class="workforce-role" {{ (string) $role['id'] === $submittedRole ? 'open' : '' }}>
                    <summary>
                        {{ $role['name'] }}
                        <span class="workforce-muted">
                            {{ $isSuperadmin ? 'Acceso completo' : $role['permissions']->count().' permisos' }}
                            {{ $isSystemRole ? '· Rol del sistema' : '' }}
                        </span>
                    </summary>
                    @if ($isSystemRole)
                        @if ($isSuperadmin)
                            <p class="workforce-muted">Incluye todos los permisos actuales y futuros, incluida la administración de cuentas y roles.</p>
                        @endif
                        <div class="workforce-permission-grid">
                            @foreach ($permissionGroups as $module => $permissions)
                                @php
                                    $granted = $isSuperadmin ? $permissions : $permissions->only($role['permissions']->all());
                                @endphp
                                @if ($granted->isNotEmpty())
                                    <section class="workforce-permission-group">
                                        <h3>{{ $moduleLabels[$module] ?? $module }}</h3>
                                        <ul>
                                            @foreach ($granted as $label)
                                                <li>{{ $label }}</li>
                                            @endforeach
                                        </ul>
                                    </section>
                                @endif
                            @endforeach
                        </div>
                    @else
                        @include('admin.role-form', ['role' => $role])
                    @endif
                </details>
            @endforeach
        </div>
    </x-filament::section>
</x-workforce.page>
