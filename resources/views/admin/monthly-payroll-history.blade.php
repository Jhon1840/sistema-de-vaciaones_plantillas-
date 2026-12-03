<x-workforce.page :title="'Historial de ediciones · '.$monthLabel">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.payroll.month.show', $month)" icon="heroicon-o-arrow-left">
            Volver a la planilla
        </x-filament::button>
    </x-slot>
    <x-filament::section>
        @if ($history->isEmpty())
            <p>No hay ediciones manuales registradas para este mes.</p>
        @else
            <div class="workforce-table-wrap">
                <table class="workforce-table">
                    <thead>
                        <tr><th>Fecha y hora</th><th>Editado por</th><th>Empleado</th><th>Celda o ajuste</th><th>Antes</th><th>Después</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($history as $event)
                            @foreach ($event['changes'] as $change)
                                <tr>
                                    <td>{{ $event['at'] }}</td>
                                    <td>{{ $event['actor'] ?? '—' }}</td>
                                    <td>{{ $event['employee'] ?? '—' }} @if ($event['code']) ({{ $event['code'] }}) @endif</td>
                                    <th scope="row">{{ $change['column'] }}</th>
                                    <td>{{ $change['before'] }}</td>
                                    <td>{{ $change['after'] }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($history->hasPages())
                <x-workforce.pagination :paginator="$history" />
            @endif
        @endif
    </x-filament::section>
</x-workforce.page>
