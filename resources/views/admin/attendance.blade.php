<x-workforce.page title="Asistencia mensual">
    @can('attendance.import')
        <x-filament::section heading="Importar marcaciones">
            <form method="post" action="{{ route('admin.attendance.store') }}" enctype="multipart/form-data" class="workforce-stack">
                @csrf
                <div class="workforce-grid">
                    <x-workforce.select label="Sucursal" name="import_branch" :options="$branches" :selected="old('import_branch', $filters['branch'] ?? null)" placeholder="Selecciona la sucursal" required />
                    <x-workforce.input label="Mes de las marcaciones" name="period" type="month" :value="old('period', $period)" required />
                    <x-workforce.input label="Fecha de corte (opcional)" name="through" type="date" :value="old('through')" />
                    <x-workforce.input label="Archivo Excel" name="file" type="file" accept=".xlsx" required />
                </div>
                <p class="workforce-muted">Por defecto se calcula hasta el fin del mes o hasta ayer si el mes sigue en curso.</p>
                <label class="workforce-field">
                    <span><x-filament::input.checkbox name="confirmed" value="1" required /> El archivo cubre a todo el personal de la sucursal hasta el corte. Los días laborables sin marcas se registrarán como faltas. La carga reemplaza el ajuste de «Descuento por faltas» en la planilla para el personal cubierto. Se conservan las correcciones de las jornadas de asistencia.</span>
                </label>
                <div><x-filament::button type="submit" icon="heroicon-o-arrow-up-tray">Importar Excel</x-filament::button></div>
            </form>
        </x-filament::section>
    @endcan

    <x-filament::section heading="Resumen por empleado" class="workforce-attendance-summary">
        <form method="get" action="{{ route('admin.attendance.index') }}" class="workforce-actions">
            <x-workforce.input label="Mes" name="period" type="month" :value="$period" required />
            <x-workforce.input label="Buscar empleado" name="q" :value="$filters['q'] ?? ''" placeholder="Código o nombre" maxlength="100" />
            <x-workforce.select label="Sucursal" name="branch" :options="$branches" :selected="$filters['branch'] ?? null" placeholder="Todas" />
            <x-filament::button type="submit">Aplicar filtros</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="route('admin.attendance.index', ['period' => $period])">Limpiar</x-filament::button>
        </form>
        @if ($month)
            <p class="workforce-muted">
                Último corte al {{ $month->through_date }} · {{ number_format($month->source_rows) }} filas leídas en las cargas vigentes y {{ number_format($month->stored_events) }} marcaciones únicas de {{ number_format($employeesWithEvents) }} empleados hasta el corte.
                Cada falta y cada grupo de 3 días con tardanza suman 1 día de descuento.
            </p>
            @if ($month->identity_warnings)
                <p class="workforce-notice" role="status">Esta importación se hizo con la regla anterior. Volver a cargar el Excel original con el mismo corte recalcula las observaciones por código y conserva las correcciones manuales.</p>
            @endif
            <div class="workforce-table-wrap">
                <table class="workforce-table">
                    <thead>
                        <tr><th>Código</th><th>Empleado</th><th>Sucursal</th><th>Días tarde</th><th>Faltas</th><th>Minutos tarde</th><th>Días de descuento</th><th>Días con salida anticipada</th><th>Días por revisar</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td><code class="workforce-attendance-code">{{ $row->employee_code }}</code></td>
                                <td><a href="{{ route('admin.attendance.index', ['period' => $period, ...$filters, 'page' => $rows->currentPage() > 1 ? $rows->currentPage() : null, 'employee' => $row->id]) }}#attendance-detail">{{ $row->employee_name }}</a></td>
                                <td>{{ $row->branches ?? 'Sin asignación' }}</td>
                                <td>{{ $row->late_days }}</td><td>{{ $row->absent_days }}</td><td>{{ $row->late_minutes }}</td>
                                <td>{{ $row->discount_days }}</td><td>{{ $row->early_days }}</td><td>{{ $row->review_days }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="9">No se encontraron empleados para estos filtros.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($rows->hasPages())
                <div class="workforce-pagination"><x-workforce.pagination :paginator="$rows" /></div>
            @endif
        @else
            <p class="workforce-muted">Todavía no hay una importación para este mes.</p>
        @endif
    </x-filament::section>

    @if ($details !== null)
        <div id="attendance-detail" class="workforce-attendance-summary">
            <x-filament::section :heading="'Detalle diario · '.$employee->employee_name">
                <div class="workforce-table-wrap">
                    <table class="workforce-table">
                        <thead><tr><th>Fecha</th><th>Sucursal</th><th>Horario</th><th>Primera entrada</th><th>Última salida</th><th>Minutos tarde</th><th>Minutos de salida anticipada</th><th>Estado</th><th>Última edición</th>@can('attendance.edit')<th>Acción</th>@endcan</tr></thead>
                        <tbody>
                            @forelse ($details as $day)
                                <tr>
                                    <td>{{ $day->work_date }}</td><td>{{ $day->branch ?? '—' }}</td>
                                    <td>{{ $day->expected_start ? substr($day->expected_start, 0, 5).' a '.substr($day->expected_end, 0, 5) : '—' }}</td>
                                    <td>{{ $day->actual_first_in ? substr($day->actual_first_in, 11, 5) : '—' }}</td>
                                    <td>{{ $day->actual_last_out ? substr($day->actual_last_out, 11, 5) : '—' }}</td>
                                    <td>{{ $day->late_minutes }}</td><td>{{ $day->early_minutes }}</td><td>{{ $statuses[$day->status] ?? $day->status }}</td>
                                    <td>
                                        @if ($day->edited_at)
                                            {{ $day->editor ?? 'Usuario eliminado' }}<br>
                                            <span class="workforce-muted">{{ \Carbon\CarbonImmutable::parse($day->edited_at, 'UTC')->setTimezone('America/La_Paz')->format('d/m/Y H:i') }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @can('attendance.edit')
                                        <td><x-filament::button tag="a" color="gray" size="sm" :href="route('admin.attendance.days.edit', $day->id)" :aria-label="'Editar asistencia del '.$day->work_date">Editar</x-filament::button></td>
                                    @endcan
                                </tr>
                            @empty
                                <tr><td colspan="{{ auth()->user()->can('attendance.edit') ? 10 : 9 }}">Este empleado no tiene días calculados en el mes.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        </div>
    @endif
</x-workforce.page>
