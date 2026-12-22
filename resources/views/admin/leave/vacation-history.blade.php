<x-workforce.page title="Historial de vacaciones">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a licencias</x-filament::button>
    </x-slot>

    <x-filament::section>
        <livewire:vacation-history-filters :filters="$filters" />
        @if ($balance !== null)
            <p>Saldo actual del empleado (todos los movimientos) <strong>{{ number_format((float) $balance, 2, ',', '.') }} días</strong></p>
        @endif
    </x-filament::section>

    <x-filament::section heading="Solicitudes de vacaciones" description="Incluye las solicitudes que coinciden total o parcialmente con el rango de fechas.">
        <div class="workforce-table-wrap">
            <table class="workforce-table">
                <thead><tr><th>Solicitud</th><th>Empleado</th><th>Sucursal</th><th>Desde</th><th>Hasta</th><th>Días</th><th>Estado</th><th>Fecha de decisión</th></tr></thead>
                <tbody>
                    @forelse ($requests as $record)
                        <tr>
                            <td>
                                @if ($record->has_detail)
                                    <a href="{{ route('admin.leave.show', $record->id) }}">{{ $record->request_no }}</a>
                                @else
                                    {{ $record->request_no }}
                                @endif
                            </td>
                            <td>{{ $record->employee_name }}</td><td>{{ $record->branch_name ?? 'Sin sucursal' }}</td>
                            <td>{{ $record->start_date }}</td><td>{{ $record->end_date }}</td><td>{{ $record->requested_days }}</td>
                            <td><x-workforce.leave-status :state="$record->state" /></td><td>{{ $record->decided_at ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No se encontraron solicitudes de vacaciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($requests->hasPages())
            <div class="workforce-pagination"><x-workforce.pagination :paginator="$requests" /></div>
        @endif
    </x-filament::section>

    <x-filament::section heading="Movimientos del saldo" description="El rango se aplica a la fecha del movimiento.">
        <div class="workforce-table-wrap">
            <table class="workforce-table">
                <thead><tr><th>Fecha</th><th>Empleado</th><th>Sucursal</th><th>Movimiento</th><th>Días</th><th>Usuario</th><th>Solicitud</th><th>Nota</th></tr></thead>
                <tbody>
                    @forelse ($movements as $movement)
                        <tr>
                            <td>{{ $movement->entry_date }}</td><td>{{ $movement->employee_name }}</td><td>{{ $movement->branch_name ?? 'Sin sucursal' }}</td>
                            <td>{{ match (strtolower($movement->entry_type)) {
                                'opening_balance' => 'Saldo inicial',
                                'anniversary_grant', 'vacacion anual' => 'Vacaciones ganadas por aniversario',
                                'manual_adjustment', 'adjustment' => 'Ajuste',
                                'leave_approved' => 'Vacaciones aprobadas',
                                'leave_cancelled' => 'Devolución por cancelación',
                                'leave_edited' => 'Devolución por edición',
                                default => $movement->entry_type,
                            } }}</td>
                            <td>{{ $movement->delta_days > 0 ? '+' : '' }}{{ $movement->delta_days }}</td>
                            <td>{{ $movement->actor_name }}</td>
                            <td style="overflow-wrap: anywhere">{{ $movement->request_no ?? '—' }}</td><td>{{ $movement->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8">No se encontraron movimientos de vacaciones.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($movements->hasPages())
            <div class="workforce-pagination"><x-workforce.pagination :paginator="$movements" /></div>
        @endif
    </x-filament::section>
</x-workforce.page>
