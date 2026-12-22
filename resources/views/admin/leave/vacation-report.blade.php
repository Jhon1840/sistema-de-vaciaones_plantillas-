<x-workforce.page title="Reporte de vacaciones">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a licencias</x-filament::button>
    </x-slot>

    <x-filament::section>
        <livewire:vacation-history-filters :filters="$filters" :report="true" />
    </x-filament::section>

    @if ($filters)
        <x-filament::section :heading="$employee" :description="'Del '.date('d/m/Y', strtotime($filters['from'])).' al '.date('d/m/Y', strtotime($filters['to']))">
            <div x-data="{ search: '' }">
                <div class="workforce-actions" style="justify-content: flex-end; margin-bottom: 1rem">
                    <x-filament::button tag="a" color="gray" icon="heroicon-o-arrow-down-tray" :href="route('admin.leave.vacation-report.download', $filters)">
                        Exportar a Excel
                    </x-filament::button>
                    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                        <x-filament::input type="search" x-model.debounce.150ms="search" placeholder="Buscar en la tabla" aria-label="Buscar en la tabla" />
                    </x-filament::input.wrapper>
                </div>
                <div class="workforce-table-wrap">
                    <table class="workforce-table" style="font-variant-numeric: tabular-nums">
                        <thead>
                            <tr style="background: #036b98; color: white">
                                @foreach ($headers as $header)
                                    <th scope="col" @if (in_array($loop->index, [3, 4, 5])) style="text-align: right" @endif>{{ $header }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr x-show="$el.textContent.toLowerCase().includes(search.trim().toLowerCase())">
                                    @foreach ($row as $cell)
                                        @if (in_array($loop->index, [3, 4, 5]))
                                            <td style="text-align: right; white-space: nowrap">{{ number_format($cell, 2, '.', '') }}</td>
                                        @else
                                            <td>{{ $cell }}</td>
                                        @endif
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if (count($rows) === 1 && $rows[0][1] === 'SALDO INICIAL')
                    <p>No hay otros movimientos en el período seleccionado.</p>
                @endif
            </div>
        </x-filament::section>
    @endif
</x-workforce.page>
