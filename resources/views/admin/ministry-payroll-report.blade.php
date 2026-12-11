<x-workforce.payroll-screen>
    <main class="workforce-payroll-workspace">
        <header class="workforce-payroll-toolbar">
            <div class="workforce-payroll-title">
                <x-filament::button tag="a" color="gray" size="sm" :href="route('admin.payroll.month.show', $month)" icon="heroicon-o-arrow-left">
                    Planilla mensual
                </x-filament::button>
                <h1>Ministerio de Trabajo — Planilla mensual</h1>
                <span>{{ $month }} · {{ count($rows) }} trabajadores</span>
                @if ($validation)
                    <x-filament::badge color="success">Validado</x-filament::badge>
                @else
                    <x-filament::badge color="warning">Borrador</x-filament::badge>
                @endif
            </div>
            <div class="workforce-actions">
                <x-filament::button tag="a" :href="route('admin.payroll.ministry.download', [$month, 'xlsx', 'version' => $revision])" icon="heroicon-o-arrow-down-tray">
                    {{ $validation ? 'Exportar Excel' : 'Descargar borrador Excel' }}
                </x-filament::button>
                @if ($validation)
                    <x-filament::button tag="a" color="gray" :href="route('admin.payroll.ministry.download', [$month, 'csv', 'version' => $revision])">
                        Descargar CSV para OVT
                    </x-filament::button>
                @endif
            </div>
        </header>

        @if (session('status'))
            <p class="workforce-notice" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <ul class="workforce-notice" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif
        @if ($validation)
            <p class="workforce-muted">
                Validado por {{ $validation->validator_name ?? 'usuario registrado' }}
                el {{ \Illuminate\Support\Carbon::parse($validation->validated_at, 'UTC')->setTimezone(\App\Services\MonthlyPayrollPeriod::ZONE)->format('d/m/Y H:i') }}.
            </p>
        @else
            <p class="workforce-muted" role="status">Para habilitar el Excel final y el CSV, valida los datos con los respaldos del mes y carga la plantilla del OVT de LATCO.</p>
        @endif

        @can('payroll.edit')
            <details class="workforce-stack" @if ($errors->any()) open @endif>
                <summary>{{ $validation ? 'Actualizar validación' : 'Validar informe' }}</summary>
                <form method="POST" action="{{ route('admin.payroll.ministry.store', $month) }}" enctype="multipart/form-data" class="workforce-stack">
                    @csrf
                    <input type="hidden" name="version" value="{{ $revision }}">
                    <p>
                        <a class="workforce-link" href="{{ route('admin.payroll.ministry.download', [$month, 'revision', 'version' => $revision]) }}">
                            Descargar hoja de validación
                        </a>
                        Completa los datos confirmados y conserva los encabezados, la versión y los documentos.
                    </p>
                    <label>Plantilla oficial del OVT (.xlsx) <input type="file" name="template" accept=".xlsx" required></label>
                    <label>Hoja de validación completada (.xlsx) <input type="file" name="review" accept=".xlsx" required></label>
                    <label>Referencia del registro de horas <input name="hours_reference" type="text" value="{{ old('hours_reference') }}" maxlength="250" required></label>
                    <label>Referencia de planillas de la caja y de la Gestora <input name="contributions_reference" type="text" value="{{ old('contributions_reference') }}" maxlength="250" required></label>
                    <label>Referencia de la conciliación de descuentos <input name="discounts_reference" type="text" value="{{ old('discounts_reference') }}" maxlength="250" required></label>
                    <label><input name="confirmed" type="checkbox" value="1" required> Confirmo que revisé los datos y los códigos con los respaldos de este mes.</label>
                    <div><x-filament::button type="submit" size="sm">Guardar validación</x-filament::button></div>
                </form>
            </details>
        @endcan

        <div class="workforce-payroll-viewport" tabindex="0" role="region" aria-label="Vista previa del informe mensual">
            <table class="workforce-payroll-grid">
                <thead>
                    <tr>
                        @foreach ($columns as $key => $label)
                            <th scope="col" @class(['workforce-payroll-row-number' => $loop->first])>{{ $label }}</th>
                        @endforeach
                        @unless ($validation)
                            <th scope="col">Pendientes</th>
                            <th scope="col">Sucursal en nómina</th>
                            <th scope="col">Anticipo en nómina</th>
                            <th scope="col">Faltas en nómina</th>
                            <th scope="col">Otros descuentos en nómina</th>
                        @endunless
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $key => $label)
                                <td @class(['workforce-payroll-row-number' => $loop->first])>{{ $row['cells'][$key] }}</td>
                            @endforeach
                            @unless ($validation)
                                <td>{{ implode(' · ', $row['pending']) }}</td>
                                <td>{{ $row['branch_in_payroll'] }}</td>
                                <td>{{ $row['advance'] }}</td>
                                <td>{{ $row['absence'] }}</td>
                                <td>{{ $row['other_in_payroll'] }}</td>
                            @endunless
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </main>
</x-workforce.payroll-screen>
