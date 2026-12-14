<x-workforce.payroll-screen>
    <main class="workforce-payroll-workspace">
        <header class="workforce-payroll-toolbar">
            <div class="workforce-payroll-title">
                <x-filament::button tag="a" color="gray" size="sm" :href="route('admin.payroll.month.show', $month)" icon="heroicon-o-arrow-left">
                    Planilla mensual
                </x-filament::button>
                <h1>Ministerio de Trabajo — Planilla mensual</h1>
                <span>{{ $month }} · {{ count($rows) }} trabajadores</span>
            </div>
            <div class="workforce-actions">
                <x-filament::button tag="a" :href="route('admin.payroll.ministry.download', [$month, 'xlsx', 'version' => $revision])" icon="heroicon-o-arrow-down-tray">
                    Descargar Excel
                </x-filament::button>
            </div>
        </header>

        @if ($pensionSummary)
            <p class="workforce-notice">
                AFP Bs {{ $pensionSummary['afp'] }} · {{ $pensionSummary['ans'] }} con Aporte Nacional Solidario
                · {{ $pensionSummary['reduced'] }} con tasa base inferior al 12,71 %
                @if ($month === '2026-10')
                    · Diferencia del líquido histórico Bs {{ $pensionSummary['net_difference'] }}
                @endif
            </p>
        @endif

        <div class="workforce-payroll-viewport" tabindex="0" role="region" aria-label="Vista previa del informe mensual">
            <table class="workforce-payroll-grid">
                <thead>
                    <tr>
                        @foreach ($columns as $key => $label)
                            <th scope="col" @class(['workforce-payroll-row-number' => $loop->first])>{{ $label }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr>
                            @foreach ($columns as $key => $label)
                                <td @class(['workforce-payroll-row-number' => $loop->first])>{{ $row['cells'][$key] ?? '' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </main>
</x-workforce.payroll-screen>
