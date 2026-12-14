<x-workforce.payroll-screen>
    <main class="workforce-payroll-workspace">
        <header class="workforce-payroll-toolbar">
            <div class="workforce-payroll-title">
                <x-filament::button tag="a" color="gray" :href="route('admin.payroll.index')" icon="heroicon-o-arrow-left">
                    Planillas
                </x-filament::button>
                <h1>{{ $period }} · Versión {{ $record->run_version }}</h1>
            </div>
            <div class="workforce-actions">
                @can('payroll.reopen')
                    @if ($record->period_status === 'CLOSED')
                        <x-filament::button tag="a" color="gray" :href="route('admin.payroll.month.show', ['month' => sprintf('%04d-%02d', $record->year, $record->month), 'gestionar' => 1])">
                            Gestionar reapertura
                        </x-filament::button>
                    @endif
                @endcan
                @if ($slipRows)
                    <x-workforce.payroll-slips :run="$run" :rows="$slipRows" :filters="$filterQuery" />
                @endif
                @if ($record->period_status === 'CLOSED' && $record->status === 'CLOSED' && config('workforce.company_code') === \App\Services\MinistryPayrollReport::COMPANY)
                    <x-filament::button tag="a" color="gray" :href="route('admin.payroll.ministry.show', sprintf('%04d-%02d', $record->year, $record->month))" icon="heroicon-o-document-text">
                        Generar informe: Ministerio de Trabajo — Planilla mensual
                    </x-filament::button>
                @endif
                <x-filament::button tag="a" color="gray" :href="route('admin.payroll.report', $run)">
                    Descargar original
                </x-filament::button>
                @if (! $filterQuery || $rows->total())
                    <x-filament::button tag="a" :href="route('admin.payroll.report', ['run' => $run, 'vista' => 'inicio', 'sheet' => $sheet] + $filterQuery)" icon="heroicon-o-arrow-down-tray">
                        Descargar Excel
                    </x-filament::button>
                @endif
            </div>
        </header>

        <div class="workforce-page-heading">
            <div>
                <p>{{ $record->original_filename }}</p>
                <p class="workforce-muted">{{ $sheet }} · {{ $rows->total() }} {{ $rows->total() === 1 ? 'fila' : 'filas' }} · {{ count($columns) }} columnas</p>
            </div>
            <div class="workforce-actions">
                @if (count($sheets) > 1)
                    <form method="get" action="{{ route('admin.payroll.show', $run) }}" class="workforce-actions">
                        <x-workforce.select name="sheet" label="Hoja de Excel" :options="array_combine($sheets, $sheets)" :selected="$sheet" />
                        <x-filament::button type="submit" color="gray">Ver hoja</x-filament::button>
                    </form>
                @endif
                @if ($branches || $advanceOptions)
                    <form method="get" action="{{ route('admin.payroll.show', $run) }}" class="workforce-actions">
                        <input type="hidden" name="sheet" value="{{ $sheet }}">
                        @if ($branches)
                            <x-workforce.select name="branch" label="Sucursal" :options="$branches" :selected="$branch" placeholder="Todas las sucursales" />
                        @endif
                        @if ($advanceOptions)
                            <x-workforce.select name="advance" label="Anticipo" :options="$advanceOptions" :selected="$advance" placeholder="Todos" />
                        @endif
                        <x-filament::button type="submit" color="gray">Aplicar filtros</x-filament::button>
                    </form>
                @endif
            </div>
        </div>

        @if ($rows->count())
            <div class="workforce-payroll-viewport" tabindex="0" role="region" aria-label="Tabla de la hoja {{ $sheet }}">
                <table class="workforce-table workforce-payroll-grid">
                    <caption class="fi-sr-only">{{ $sheet }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="workforce-payroll-row-number">Fila</th>
                            @foreach ($columns as $column)
                                <th scope="col">{{ $column }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $number => $values)
                            <tr>
                                <th scope="row" class="workforce-payroll-row-number">{{ $number }}</th>
                                @foreach ($columns as $index => $column)
                                    <td>{{ $values[$index] ?? '' }}</td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="workforce-muted">
                @if ($rows->total())
                    Esta página no tiene filas.
                @elseif ($advance !== null)
                    No hay filas que coincidan con los filtros.
                @elseif ($branch !== null)
                    No hay filas para la sucursal elegida.
                @else
                    La hoja está vacía.
                @endif
            </p>
        @endif

        @if ($rows->hasPages())
            <x-workforce.pagination :paginator="$rows" />
        @endif
    </main>
</x-workforce.payroll-screen>
