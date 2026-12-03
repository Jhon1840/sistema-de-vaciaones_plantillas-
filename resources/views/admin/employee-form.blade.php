@php
    $editing = $employee !== null;
    $recordId = $employee['id'] ?? null;
    $status = $employee['status'] ?? 'ACTIVE';
    $statuses = ['ACTIVE' => 'Activo', 'INACTIVE' => 'Inactivo'];
    $statuses[$status] ??= $status;
@endphp
<x-workforce.page :title="$editing ? 'Editar empleado' : 'Nuevo empleado'">
    <x-filament::section>
        <form method="post" action="{{ $editing ? route('admin.employees.update', $recordId) : route('admin.employees.store') }}" class="workforce-stack">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif
            <div class="workforce-grid">
                @if ($editing)
                    <x-workforce.input label="Código" name="display_code" :value="$employee['employee_code']" disabled />
                @else
                    <x-workforce.input label="Código" name="employee_code" :value="old('employee_code')" maxlength="40" required />
                @endif
                <x-workforce.input label="Apellidos y nombres" name="full_name" :value="old('full_name', $employee['full_name'] ?? '')" maxlength="200" required />
                <x-workforce.select label="Estado" name="status" :options="$statuses" :selected="old('status', $status)" required />
                <x-workforce.select label="Sexo" name="sex" :options="['M' => 'M', 'F' => 'F']" :selected="old('sex', $employee['sex'] ?? null)" placeholder="Seleccionar" />
                <x-workforce.select label="Sucursal" name="branch_id" :options="$branches->pluck('name', 'id')" :selected="old('branch_id', $employee['branch_id'] ?? null)" placeholder="Sin asignar" />
                <x-workforce.select label="Cargo" name="position_id" :options="$positions->pluck('name', 'id')" :selected="old('position_id', $employee['position_id'] ?? null)" placeholder="Sin asignar" />
                @foreach (['date_of_birth' => 'Nacimiento', 'hire_date' => 'Ingreso', 'seniority_date' => 'Fecha base de antigüedad', 'termination_date' => 'Retiro'] as $field => $label)
                    @if ($field === 'seniority_date')
                        <div class="workforce-field">
                            <x-workforce.input :label="$label" name="display_seniority_date" type="date" :value="old('hire_date', $employee['hire_date'] ?? '')" readonly />
                            @if ($editing)
                                <p>Antigüedad calculada <strong>{{ $seniority ?? '—' }}</strong></p>
                            @endif
                        </div>
                    @else
                        <x-workforce.input :label="$label" :name="$field" type="date" :value="old($field, $employee[$field] ?? '')" />
                    @endif
                @endforeach
            </div>
            @can('employees.sensitive.update')
                <fieldset class="workforce-grid">
                    <legend>Datos sensibles</legend>
                    @foreach (['identity_document' => 'C.I.', 'identity_complement' => 'Complemento', 'phone' => 'Teléfono', 'email' => 'Correo', 'address' => 'Dirección', 'reported_salary' => 'Salario reportado', 'advance_flag' => 'Tipo de anticipo', 'default_advance' => 'Importe habitual del anticipo'] as $field => $label)
                        @php
                            $visible = !$editing || array_key_exists($field, $employee);
                        @endphp
                        @if ($field === 'advance_flag')
                            @php
                                $selectedAdvance = old($field, \App\Services\GeneratedPayrollWorkbook::advanceOption(
                                    $employee[$field] ?? $openingAdvanceFlag,
                                ));
                            @endphp
                            <fieldset class="workforce-field">
                                <legend>{{ $label }}</legend>
                                <div class="workforce-advance-options">
                                    @foreach ($advanceOptions as $value => $caption)
                                        <label>
                                            <input type="radio" name="{{ $field }}" value="{{ $value }}"
                                                @checked($selectedAdvance === $value) @disabled(!$visible) data-sensitive-field data-field="{{ $field }}">
                                            {{ $caption }}
                                        </label>
                                    @endforeach
                                </div>
                                @unless ($visible)
                                    <label><input type="checkbox" data-enable-sensitive> Cambiar este campo</label>
                                @endunless
                            </fieldset>
                        @elseif ($visible)
                            <x-workforce.input :label="$label" :name="$field" :value="old($field, $employee[$field] ?? '')" />
                        @else
                            <label class="workforce-field">
                                <span>{{ $label }}</span>
                                <x-filament::input.wrapper>
                                    <x-filament::input disabled data-sensitive-field :data-field="$field" />
                                </x-filament::input.wrapper>
                                <span><input type="checkbox" data-enable-sensitive> Cambiar este campo</span>
                            </label>
                        @endif
                    @endforeach
                </fieldset>
            @endcan
            <div class="workforce-actions">
                <x-filament::button type="submit">Guardar ficha</x-filament::button>
                @can('employees.view')
                    <x-filament::button tag="a" color="gray" :href="$editing ? route('admin.employees.show', $recordId) : route('admin.employees.index')">Cancelar</x-filament::button>
                @endcan
            </div>
        </form>
    </x-filament::section>
    <script>
        const hireDate = document.querySelector('input[name="hire_date"]');
        const seniorityDate = document.querySelector('input[name="display_seniority_date"]');
        hireDate.addEventListener('input', () => {
            seniorityDate.value = hireDate.value;
        });

        for (const checkbox of document.querySelectorAll('[data-enable-sensitive]')) {
            checkbox.addEventListener('change', () => {
                const inputs = checkbox.closest('.workforce-field').querySelectorAll('[data-sensitive-field]');
                for (const input of inputs) {
                    input.disabled = !checkbox.checked;
                    input.name = checkbox.checked ? input.dataset.field : '';
                }
                if (checkbox.checked) inputs[0]?.focus();
            });
        }
    </script>
</x-workforce.page>
