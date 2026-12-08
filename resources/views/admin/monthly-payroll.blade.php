<x-workforce.page title="Planillas mensuales">
    @canany(['payroll.edit', 'payroll.report', 'payroll.close'])
        <x-slot name="actions">
            <x-filament::button tag="a" color="gray" :href="route('admin.payroll.afp-formulas')">
                Fórmulas especiales de AFP
            </x-filament::button>
        </x-slot>
    @endcanany
    <x-filament::section>
        <div class="workforce-table-wrap">
            <table class="workforce-table workforce-payroll-months">
                <thead>
                    <tr>
                        <th scope="col">Mes</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Fecha de cierre</th>
                        <th scope="col"><span class="fi-sr-only">Acciones</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($months as $key => $period)
                        <tr>
                            <th scope="row">
                                {{ $period['label'] }}
                                @if ($period['current'])
                                    <div class="workforce-muted">Mes actual</div>
                                @endif
                            </th>
                            <td>
                                <x-filament::badge :color="match ($period['status']) { 'closed' => 'success', 'reopened' => 'info', 'open', 'expired' => 'warning', default => 'gray' }">
                                    {{ match ($period['status']) { 'closed' => 'Cerrado', 'reopened' => 'Reabierta', 'expired' => 'Vencido', default => 'Sin cerrar' } }}
                                </x-filament::badge>
                            </td>
                            <td>{{ $period['closed_at'] ?? '—' }}</td>
                            <td>
                                <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-arrow-top-right-on-square"
                                    :href="route('admin.payroll.month.show', $key)" :aria-label="'Abrir planilla de ' . $period['label']">
                                    Abrir planilla
                                </x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-filament::section>

    <livewire:monthly-payroll />
</x-workforce.page>
