<x-workforce.page title="Nueva solicitud">
    <x-slot name="actions">
        @can('leave.view')
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a solicitudes</x-filament::button>
        @endcan
    </x-slot>

    <x-filament::section>
        <form method="post" action="{{ route('admin.leave.store') }}" class="workforce-stack" id="leave-form"
            data-employees="{{ route('admin.leave.employees') }}" data-preview="{{ route('admin.leave.preview') }}">
            @csrf
            <div class="workforce-stack">
                <x-workforce.input label="Buscar empleado" name="employee_search" :value="old('employee_search')" maxlength="100" placeholder="Ingresa al menos dos caracteres" autocomplete="off" />
                <input type="hidden" name="employee_id" value="{{ old('employee_id') }}">
                <p id="leave-employee-selected" role="status">{{ old('employee_id') ? old('employee_search') : '' }}</p>
                <div id="leave-employee-results" class="workforce-actions"></div>
            </div>
            <div class="workforce-grid">
                <x-workforce.select label="Tipo" name="request_type_id" :options="collect($types)->pluck('name', 'id')" :selected="old('request_type_id')" placeholder="Seleccionar" required />
                <x-workforce.select label="Motivo" name="reason_id" :options="[]" placeholder="Seleccionar" required />
                <x-workforce.select label="Autorizador de Talento Humano" name="approver_user_id" :options="$approvers->pluck('name', 'id')" :selected="old('approver_user_id')" placeholder="Seleccionar" required />
                <x-workforce.input label="Fecha inicial" name="start_date" type="date" :value="old('start_date', $today)" required />
                <x-workforce.input label="Fecha final" name="end_date" type="date" :value="old('end_date', $today)" required />
                <x-workforce.input label="Hora inicial" name="start_time" type="time" :value="old('start_time')" />
                <x-workforce.input label="Hora final" name="end_time" type="time" :value="old('end_time')" />
            </div>
            <x-workforce.textarea label="Comentario" name="applicant_comment" maxlength="2000" />
            <div class="workforce-stack">
                <p id="leave-preview-status" role="status">Selecciona un empleado y las fechas para calcular los días.</p>
                <div class="workforce-table-wrap">
                    <table class="workforce-table" id="leave-preview-table" hidden>
                        <thead><tr><th>Fecha</th><th>Cómputo</th><th>Días</th><th>Medio día</th></tr></thead>
                        <tbody id="leave-preview-days"></tbody>
                    </table>
                </div>
            </div>
            @foreach (old('half_days', []) as $day)
                <input type="hidden" name="half_days[]" value="{{ $day }}" data-initial-half-day>
            @endforeach
            <div><x-filament::button type="submit" id="leave-submit" disabled>Registrar solicitud</x-filament::button></div>
        </form>
    </x-filament::section>
    <script>
        window.leaveFormData = {{ Illuminate\Support\Js::from(['types' => $types, 'reason' => old('reason_id')]) }};
    </script>
    <script src="{{ asset('leave-form.js') }}" defer></script>
</x-workforce.page>
