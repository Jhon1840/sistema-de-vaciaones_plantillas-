<x-workforce.page title="Fórmulas especiales de AFP">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="$back" icon="heroicon-o-arrow-left">Volver</x-filament::button>
    </x-slot>

    <x-filament::section>
        <div class="workforce-stack">
            @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
            @foreach ($errors->all() as $error) <p role="alert">{{ $error }}</p> @endforeach
            <p>En las planillas abiertas, la fórmula general es {{ $defaultFormula }}.</p>
            @if ($employees->isEmpty())
                <p>No hay empleados con código de planilla.</p>
            @else
                <div class="workforce-table-wrap">
                    <table class="workforce-table">
                        <thead><tr><th>Código</th><th>Empleado</th><th>Régimen y fórmula</th><th>Vigencia y respaldo</th></tr></thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                <tr>
                                    <td>{{ $employee->employee_code }}</td>
                                    <th scope="row">
                                        {{ $employee->name }}
                                        <div>{{ $employee->branch }} @if ($employee->age !== null) · {{ $employee->age }} años @endif</div>
                                    </th>
                                    <td>
                                        {{ $employee->pension['retired'] ? ($employee->pension['contributes'] ? 'Jubilado que cotiza' : 'Jubilado con suspensión') : 'Dependiente' }}
                                        <div>{{ $employee->formula }}</div>
                                    </td>
                                    <td>
                                        {{ $employee->pension['effective_month'] ?? 'Régimen general' }}
                                        @if ($employee->pension['pending']) <p>Suspensión pendiente de respaldo</p> @endif
                                        @if ($employee->evidence) <p>{{ $employee->evidence }}</p> @endif
                                        @if ($employee->regimeHistory->isNotEmpty())
                                            <details>
                                                <summary>Historial de vigencias</summary>
                                                <ul>
                                                    @foreach ($employee->regimeHistory as $entry)
                                                        <li>{{ $entry->effective_month }} · {{ $entry->retired ? ($entry->contributes ? 'Jubilado que cotiza' : 'Jubilado con suspensión') : 'Dependiente' }} @if ($entry->evidence) · {{ $entry->evidence }} @endif</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                        @can('payroll.edit')
                                            <details>
                                                <summary>Registrar vigencia</summary>
                                                <form method="POST" action="{{ route('admin.payroll.afp-formulas.store', $employee->id) }}" class="workforce-stack">
                                                    @csrf
                                                    <label>Mes de vigencia <input type="month" name="month" value="{{ $month }}" required></label>
                                                    <label>Régimen
                                                        <select name="regime" required>
                                                            <option value="ordinary" @selected(! $employee->pension['retired'])>Dependiente</option>
                                                            <option value="retired_contributes" @selected($employee->pension['retired'] && $employee->pension['contributes'])>Jubilado que cotiza</option>
                                                            <option value="retired_suspended" @selected(! $employee->pension['contributes'])>Jubilado con suspensión</option>
                                                        </select>
                                                    </label>
                                                    <label>Referencia del respaldo <input name="evidence" maxlength="255" value="{{ $employee->evidence }}"></label>
                                                    <x-filament::button type="submit" size="sm">Guardar régimen</x-filament::button>
                                                </form>
                                            </details>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-workforce.page>
