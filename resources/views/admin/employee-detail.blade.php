<x-workforce.page :title="$employee['full_name']">
    <x-slot name="actions">
        @can('employees.update')
            @if (!$employee['archived_at'])
                <x-filament::button tag="a" :href="route('admin.employees.edit', $employee['id'])">Editar ficha</x-filament::button>
                @php($active = $employee['status'] === 'ACTIVE')
                <form method="post" action="{{ route('admin.employees.status', $employee['id']) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $active ? 'INACTIVE' : 'ACTIVE' }}">
                    <x-filament::button type="submit" :color="$active ? 'warning' : 'success'">
                        {{ $active ? 'Inactivar empleado' : 'Activar empleado' }}
                    </x-filament::button>
                </form>
            @endif
        @endcan
        <x-filament::button tag="a" color="gray" :href="route('admin.employees.index')">Volver a empleados</x-filament::button>
    </x-slot>

    <x-filament::section heading="Ficha del empleado">
        <dl class="workforce-grid workforce-description">
            @foreach (['employee_code' => 'Código', 'company' => 'Empresa', 'branch' => 'Sucursal', 'position' => 'Cargo', 'sex' => 'Sexo', 'status' => 'Estado', 'date_of_birth' => 'Nacimiento', 'hire_date' => 'Ingreso', 'seniority_date' => 'Antigüedad', 'termination_date' => 'Retiro', 'identity_document' => 'C.I.', 'identity_complement' => 'Complemento', 'phone' => 'Teléfono', 'email' => 'Correo', 'address' => 'Dirección', 'reported_salary' => 'Salario reportado'] as $field => $label)
                @if (array_key_exists($field, $employee))
                    @php($value = match ($field) {
                        'status' => $employee['archived_at'] ? 'Archivado' : (['ACTIVE' => 'Activo', 'INACTIVE' => 'Inactivo'][$employee[$field]] ?? $employee[$field]),
                        'seniority_date' => $seniority,
                        default => $employee[$field],
                    })
                    <div><dt>{{ $label }}</dt><dd>{{ filled($value) ? $value : '—' }}</dd></div>
                @endif
            @endforeach
        </dl>
    </x-filament::section>

    @if (array_key_exists('advance_flag', $employee))
        <x-filament::section heading="Anticipo">
            <dl class="workforce-grid workforce-description">
                <div><dt>Tipo de anticipo</dt><dd>{{ $employee['advance_flag'] ?? '—' }}</dd></div>
                <div><dt>Importe habitual del anticipo</dt><dd>{{ $employee['default_advance'] ?? '—' }}</dd></div>
            </dl>
        </x-filament::section>
    @endif

    @if ($vacation !== null)
        <x-filament::section heading="Vacaciones">
            <div class="workforce-stack">
                <p>Saldo actual <strong>{{ $vacation['balance'] ?? 'Sin movimientos' }}</strong> días</p>
                <div class="workforce-table-wrap">
                    <table class="workforce-table">
                        <thead><tr><th>Fecha</th><th>Tipo</th><th>Días</th><th>Motivo</th></tr></thead>
                        <tbody>
                            @forelse ($vacation['movements'] as $movement)
                                <tr>
                                    <td>{{ $movement->entry_date }}</td>
                                    <td>{{ in_array($movement->entry_type, ['ANNIVERSARY_GRANT', 'Vacacion anual'], true) ? 'Vacaciones ganadas por aniversario' : $movement->entry_type }}</td>
                                    <td>{{ $movement->delta_days > 0 ? '+' : '' }}{{ $movement->delta_days }}</td>
                                    <td>{{ $movement->note ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4">Sin movimientos de vacaciones.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if ($vacation['movements']->hasPages())
                    <x-workforce.pagination :paginator="$vacation['movements']" />
                @endif
            </div>
        </x-filament::section>
    @endif

    @can('vacations.adjust')
        @if (!$employee['archived_at'])
            <x-filament::section heading="Ajustar saldo de vacaciones">
                <form method="post" action="{{ route('admin.employees.vacations.adjust', $employee['id']) }}" class="workforce-stack">
                    @csrf
                    <x-workforce.input label="Nuevo saldo" name="balance" type="number" min="-99999999.99" max="99999999.99" step="0.01" :value="old('balance', $vacation['balance'] ?? '')" required />
                    <x-workforce.textarea label="Motivo del ajuste" name="reason" maxlength="500" required />
                    <div><x-filament::button type="submit">Actualizar saldo</x-filament::button></div>
                </form>
            </x-filament::section>
        @endif
    @endcan

    @if ($history !== null)
        <x-filament::section heading="Historial de cambios">
            <div class="workforce-table-wrap">
                <table class="workforce-table">
                    <thead><tr><th>Fecha</th><th>Usuario</th><th>Acción</th><th>Antes</th><th>Después</th></tr></thead>
                    <tbody>
                        @forelse ($history as $change)
                            <tr>
                                <td>{{ $change['created_at'] }}</td><td>{{ $change['actor'] ?? '—' }}</td><td>{{ $change['action'] }}</td>
                                @foreach (['before', 'after'] as $side)
                                    <td>
                                        @forelse ($change[$side] ?? [] as $field => $value)
                                            <div>{{ __("workforce.fields.$field") }} {{ $value ?? '—' }}</div>
                                        @empty
                                            —
                                        @endforelse
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="5">Sin cambios registrados.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($history->hasPages())
                <div class="workforce-pagination"><x-workforce.pagination :paginator="$history" /></div>
            @endif
        </x-filament::section>
    @endif

    @can('employees.archive')
        @if (!$employee['archived_at'])
            <x-filament::section heading="Archivar ficha">
                <form method="post" action="{{ route('admin.employees.archive', $employee['id']) }}" onsubmit="return confirm('¿Archivar esta ficha?')">
                    @csrf
                    @method('DELETE')
                    <x-filament::button type="submit" color="danger">Archivar empleado</x-filament::button>
                </form>
            </x-filament::section>
        @endif
    @endcan
</x-workforce.page>
