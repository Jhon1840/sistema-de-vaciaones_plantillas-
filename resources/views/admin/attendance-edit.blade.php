<x-workforce.page title="Editar asistencia">
    @php($back = route('admin.attendance.index', ['period' => substr($day->month_start, 0, 7), 'employee' => $day->employee_id]).'#attendance-detail')
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="$back">Volver al detalle</x-filament::button>
    </x-slot>
    <x-filament::section :heading="$day->employee_name" :description="$day->employee_code.' · '.$day->work_date">
        <form method="post" action="{{ route('admin.attendance.days.update', $day->id) }}" class="workforce-stack">
            @csrf
            @method('PUT')
            <div class="workforce-grid">
                <x-workforce.select label="Estado" name="status" :options="$statuses" :selected="old('status', $day->status)" required />
                <x-workforce.input label="Primera entrada" name="first_in" type="time" step="1" :value="old('first_in', $day->actual_first_in ? substr($day->actual_first_in, 11, 8) : null)" />
                <x-workforce.input label="Última salida" name="last_out" type="time" step="1" :value="old('last_out', $day->actual_last_out ? substr($day->actual_last_out, 11, 8) : null)" />
                <x-workforce.input label="Minutos de tardanza" name="late_minutes" type="number" min="0" max="1440" :value="old('late_minutes', $day->late_minutes)" required />
                <x-workforce.input label="Minutos de salida anticipada" name="early_minutes" type="number" min="0" max="1440" :value="old('early_minutes', $day->early_minutes)" required />
            </div>
            <p class="workforce-muted">Indica los minutos totales del día. Si cambias el estado a falta, licencia o día no laborable, se borrarán las horas y los minutos del detalle diario.</p>
            <div class="workforce-actions">
                <x-filament::button type="submit">Guardar cambios</x-filament::button>
                <x-filament::button tag="a" color="gray" :href="$back">Cancelar</x-filament::button>
            </div>
        </form>
    </x-filament::section>
</x-workforce.page>
