<x-workforce.page :title="$request['request_no']">
    <x-slot name="actions">
        <x-workforce.leave-status :state="$request['state']" />
        @if (in_array($request['state'], \App\Http\Controllers\Admin\LeaveRequestController::EDITABLE_STATES, true))
            @can('leave.create')
                <x-filament::button tag="a" :href="route('admin.leave.edit', $request['id'])">Editar solicitud</x-filament::button>
            @endcan
        @endif
        @if ($request['state'] === 'approved' && $request['type_code'] === 'vacation')
            <x-workforce.vacation-slip-button :request-id="$request['id']">Imprimir boleta</x-workforce.vacation-slip-button>
        @endif
        @if ($canCancel)
            <form method="post" action="{{ route('admin.leave.cancel', $request['id']) }}" onsubmit="return confirm('¿Cancelar esta solicitud?')">
                @csrf
                <x-filament::button type="submit" color="danger">Cancelar solicitud</x-filament::button>
            </form>
        @endif
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a solicitudes</x-filament::button>
    </x-slot>
    <x-filament::section heading="Detalle de la solicitud">
        <dl class="workforce-grid workforce-description">
            @foreach (['employee_name' => 'Empleado', 'position_name' => 'Cargo', 'area_name' => 'Área', 'branch_name' => 'Sucursal', 'type_name' => 'Tipo', 'reason_name' => 'Motivo', 'approver_name' => 'Autorizador', 'submitted_at' => 'Registrada', 'start_date' => 'Desde', 'end_date' => 'Hasta', 'start_time' => 'Hora inicial', 'end_time' => 'Hora final', 'requested_days' => 'Días solicitados', 'applicant_comment' => 'Comentario de solicitud'] as $field => $label)
                <div><dt>{{ $label }}</dt><dd>{{ $request[$field] ?? '—' }}</dd></div>
            @endforeach
            @if ($lastEdit)
                <div><dt>Última edición por</dt><dd>{{ $lastEdit->name ?? '—' }}</dd></div>
                <div><dt>Fecha y hora de última edición</dt><dd>{{ $lastEditedAt }}</dd></div>
            @endif
        </dl>
    </x-filament::section>
    <x-filament::section heading="Resumen guardado">
        @if ($request['missing_years'])
            <p class="workforce-notice" role="status">El calendario de feriados no estaba cargado para {{ implode(', ', $request['missing_years']) }}.</p>
        @endif
        <div class="workforce-table-wrap">
            <table class="workforce-table">
                <thead><tr><th>Fecha</th><th>Cómputo</th><th>Días</th><th>Motivo</th></tr></thead>
                <tbody>
                    @foreach ($request['days'] as $day)
                        <tr><td>{{ $day['date'] }}</td><td>{{ __('workforce.portions')[$day['portion']] ?? $day['portion'] }}</td><td>{{ $day['charge'] }}</td><td>{{ $day['reason'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>
    @if ($canDecide)
        <x-filament::section heading="Resolver solicitud">
            <div class="workforce-stack">
                <form method="post" action="{{ route('admin.leave.decide', $request['id']) }}" class="workforce-stack" onsubmit="return confirm('¿Aprobar esta solicitud?')">
                    @csrf
                    <input type="hidden" name="state" value="approved">
                    <x-workforce.textarea label="Comentario de aprobación" name="approver_comment" maxlength="2000" />
                    <div><x-filament::button type="submit" color="success">Aprobar</x-filament::button></div>
                </form>
                <form method="post" action="{{ route('admin.leave.decide', $request['id']) }}" onsubmit="return confirm('¿Denegar esta solicitud?')">
                    @csrf
                    <input type="hidden" name="state" value="denied">
                    <x-filament::button type="submit" color="danger">Denegar</x-filament::button>
                </form>
            </div>
        </x-filament::section>
    @endif
</x-workforce.page>
