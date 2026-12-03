@php($editing = $editing ?? null)
<x-workforce.page :title="$editing ? 'Editar solicitud' : 'Nueva solicitud'">
    <x-slot name="actions">
        @if ($editing)
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.show', $editing->id)">Volver a la solicitud</x-filament::button>
        @elseif (auth()->user()->can('leave.view'))
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a solicitudes</x-filament::button>
        @endif
    </x-slot>

    <x-filament::section>
        <form method="post" action="{{ $editing ? route('admin.leave.update', $editing->id) : route('admin.leave.store') }}" class="workforce-stack" id="leave-form"
            data-employees="{{ route('admin.leave.employees') }}"
            data-preview="{{ $editing ? route('admin.leave.preview-edit', $editing->id) : route('admin.leave.preview') }}"
            data-confirm="{{ $editing ? '¿Guardar los cambios de la solicitud?' : '¿Registrar la solicitud con estos datos?' }}">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <div class="workforce-stack">
                <x-workforce.input label="Buscar empleado" name="employee_search" :value="old('employee_search', $editing->employee_name ?? null)" maxlength="100" placeholder="Ingresa al menos dos caracteres" autocomplete="off" />
                <input type="hidden" name="employee_id" value="{{ old('employee_id', $editing->employee_id ?? null) }}">
                <p id="leave-employee-selected" role="status">{{ old('employee_id', $editing->employee_id ?? null) ? old('employee_search', $editing->employee_name ?? null) : '' }}</p>
                <div id="leave-employee-results" class="workforce-actions"></div>
            </div>
            <div class="workforce-grid">
                <x-workforce.select label="Tipo" name="request_type_id" :options="collect($types)->pluck('name', 'id')" :selected="old('request_type_id', $editing->request_type_id ?? null)" placeholder="Seleccionar" required />
                <x-workforce.select label="Motivo" name="reason_id" :options="[]" placeholder="Seleccionar" required />
                <x-workforce.input label="Autorizador" name="approver_name" :value="$approverName" disabled />
                <x-workforce.input label="Fecha inicial" name="start_date" type="date" :value="old('start_date', $editing->start_date ?? $today)" required />
                <x-workforce.input label="Fecha final" name="end_date" type="date" :value="old('end_date', $editing->end_date ?? $today)" required />
                <x-workforce.input label="Hora inicial" name="start_time" type="time" :value="old('start_time', substr($editing->start_time ?? '', 0, 5))" />
                <x-workforce.input label="Hora final" name="end_time" type="time" :value="old('end_time', substr($editing->end_time ?? '', 0, 5))" />
            </div>
            <x-workforce.textarea label="Comentario de solicitud" name="applicant_comment" :value="$editing->applicant_comment ?? null" maxlength="2000" />
            <div class="workforce-stack">
                <p id="leave-preview-status" role="status">Selecciona un empleado y las fechas para calcular los días.</p>
                <div class="workforce-table-wrap">
                    <table class="workforce-table" id="leave-preview-table" hidden>
                        <thead><tr><th>Fecha</th><th>Cómputo</th><th>Días</th><th>Medio día</th></tr></thead>
                        <tbody id="leave-preview-days"></tbody>
                    </table>
                </div>
            </div>
            @foreach (old('half_days', old('employee_id') ? [] : ($initialHalfDays ?? [])) as $day)
                <input type="hidden" name="half_days[]" value="{{ $day }}" data-initial-half-day>
            @endforeach
            <div><x-filament::button type="submit" id="leave-submit" disabled>{{ $editing ? 'Guardar cambios' : 'Registrar y aprobar' }}</x-filament::button></div>
        </form>
    </x-filament::section>
    <script>
        window.leaveFormData = {{ Illuminate\Support\Js::from(['types' => $types, 'reason' => old('reason_id', $editing->reason_id ?? null)]) }};
    </script>
    <script src="{{ asset('leave-form.js') }}?v=2" defer></script>
</x-workforce.page>
