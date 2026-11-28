<x-workforce.page title="Cuentas de usuario">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.access.index')">Roles y permisos</x-filament::button>
        <x-filament::button tag="a" icon="heroicon-o-plus" :href="route('admin.accounts.create')">Nueva cuenta</x-filament::button>
    </x-slot>

    <x-filament::section>
        <div class="workforce-table-wrap">
            <table class="workforce-table">
                <thead>
                    <tr>
                        <th scope="col">Nombre</th>
                        <th scope="col">Usuario</th>
                        <th scope="col">Roles</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($accounts as $account)
                        <tr>
                            <td>{{ $account->name }}</td>
                            <td>{{ $account->email }}</td>
                            <td>{{ $rolesByAccount->get($account->id)?->pluck('name')->join(', ') ?: 'Sin rol' }}</td>
                            <td>{{ !$account->active ? 'Inactiva' : ($account->hasVerifiedEmail() ? 'Activa' : 'Pendiente de verificación') }}</td>
                            <td>
                                <div class="workforce-actions">
                                    <x-filament::button tag="a" size="sm" color="gray" :href="route('admin.accounts.edit', $account)">Editar</x-filament::button>
                                    <form method="post" action="{{ route('admin.accounts.destroy', $account) }}" onsubmit="return confirm('¿Eliminar esta cuenta y revocar su acceso?')">
                                        @csrf
                                        @method('DELETE')
                                        <x-filament::button type="submit" size="sm" color="danger" outlined>Eliminar</x-filament::button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No hay cuentas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($accounts->hasPages())
            <div class="workforce-pagination">
                <x-workforce.pagination :paginator="$accounts" />
            </div>
        @endif
    </x-filament::section>
</x-workforce.page>
