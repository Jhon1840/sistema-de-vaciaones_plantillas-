<x-workforce.page title="Solicitudes de licencia">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" icon="heroicon-o-table-cells" :href="route('admin.leave.vacation-report')">Reporte de vacaciones</x-filament::button>
        <x-filament::button tag="a" color="gray" icon="heroicon-o-calendar-days" :href="route('admin.leave.calendar')">Calendario</x-filament::button>
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.vacation-history')">Historial de vacaciones</x-filament::button>
        @if ($canCreate)
            <x-filament::button tag="a" :href="route('admin.leave.create')">Nueva solicitud</x-filament::button>
        @endif
    </x-slot>

    <x-filament::section>
        <form method="get" class="workforce-actions">
            <x-workforce.input label="Buscar" name="q" :value="$filters['q'] ?? ''" maxlength="100" placeholder="Nombre, código o solicitud" />
            <x-workforce.select label="Sucursal" name="branch" :options="$branches->pluck('name', 'id')" :selected="$filters['branch'] ?? null" placeholder="Todas" />
            <x-workforce.select label="Tipo" name="type" :options="collect($types)->pluck('name', 'id')" :selected="$filters['type'] ?? null" placeholder="Todos" />
            <x-workforce.select label="Estado" name="state" :options="__('workforce.leave_states')" :selected="$filters['state'] ?? null" placeholder="Todos" />
            <x-filament::button type="submit">Aplicar filtros</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Limpiar</x-filament::button>
        </form>
    </x-filament::section>
    <x-filament::section class="workforce-leave-list">
        <div class="workforce-table-wrap">
            <table class="workforce-table workforce-leave-table">
                <thead><tr><th>Solicitud</th><th>Empleado</th><th>Sucursal</th><th>Tipo y motivo</th><th>Fecha de registro</th><th>Días</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($requests as $record)
                        <tr>
                            <td class="workforce-leave-reference">
                                @php($requestNumber = str($record->request_no))
                                <a href="{{ route('admin.leave.show', $record->id) }}" title="{{ $requestNumber }}" aria-label="Solicitud {{ $requestNumber }}">
                                    {{ $requestNumber->length() > 11 ? $requestNumber->substr(0, 4).'…'.$requestNumber->substr(-6) : $requestNumber }}
                                </a>
                            </td>
                            <td>{{ $record->employee_name }}</td><td>{{ $record->branch_name }}</td>
                            <td>{{ $record->type_name }} · {{ $record->reason_name }}</td><td>{{ $record->submitted_at }}</td>
                            <td>{{ $record->requested_days }}</td>
                            <td class="workforce-leave-state"><x-workforce.leave-status :state="$record->state" /></td>
                            <td class="workforce-leave-print">
                                @if ($canCreate && in_array($record->state, \App\Http\Controllers\Admin\LeaveRequestController::EDITABLE_STATES, true))
                                    <x-filament::button tag="a" size="sm" color="gray" :href="route('admin.leave.edit', $record->id)">Editar</x-filament::button>
                                @endif
                                @if ($record->state === 'approved' && $record->type_code === 'vacation')
                                    <x-workforce.vacation-slip-button :request-id="$record->id" size="sm" icon="heroicon-o-printer" aria-label="Imprimir boleta de {{ $record->request_no }}">
                                        Imprimir
                                    </x-workforce.vacation-slip-button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No se encontraron solicitudes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($requests->hasPages())
            <div class="workforce-pagination"><x-workforce.pagination :paginator="$requests" /></div>
        @endif
    </x-filament::section>
</x-workforce.page>
