<x-workforce.page :title="$period . ' · Versión ' . $record->run_version">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.payroll.index')" icon="heroicon-o-arrow-left">
            Volver a planillas
        </x-filament::button>
        <x-filament::button tag="a" color="gray" :href="route('admin.payroll.report', $run)">
            Descargar original
        </x-filament::button>
        <x-filament::button tag="a" :href="route('admin.payroll.report', ['run' => $run, 'vista' => 'inicio'])" icon="heroicon-o-arrow-down-tray">
            Descargar Excel
        </x-filament::button>
    </x-slot>

    <x-filament::section class="workforce-payroll-workbook">
        <div class="workforce-stack">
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
                    @if ($branches)
                        <form method="get" action="{{ route('admin.payroll.show', $run) }}" class="workforce-actions">
                            <input type="hidden" name="sheet" value="{{ $sheet }}">
                            <x-workforce.select name="branch" label="Sucursal" :options="$branches" :selected="$branch" placeholder="Todas las sucursales" />
                            <x-filament::button type="submit" color="gray">Aplicar filtro</x-filament::button>
                        </form>
                    @endif
                </div>
            </div>

            @if ($rows->count())
                <div class="workforce-table-wrap workforce-payroll-scroll" tabindex="0" role="region" aria-label="Tabla de la hoja {{ $sheet }}">
                    <table class="workforce-table workforce-payroll-table">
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
        </div>
    </x-filament::section>
</x-workforce.page>
