<x-workforce.page title="Fórmulas especiales de AFP">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="$back" icon="heroicon-o-arrow-left">Volver</x-filament::button>
    </x-slot>

    <x-filament::section>
        <div class="workforce-stack">
            <p>En las planillas abiertas, los demás empleados usan Total ganado × {{ $defaultRate }} %.</p>
            @if ($employees->isEmpty())
                <p>No hay empleados con fórmulas especiales de AFP.</p>
            @else
                <div class="workforce-table-wrap">
                    <table class="workforce-table">
                        <thead><tr><th>Código</th><th>Empleado</th><th>Fórmula aplicada</th></tr></thead>
                        <tbody>
                            @foreach ($employees as $employee)
                                <tr>
                                    <td>{{ $employee->employee_code }}</td>
                                    <th scope="row">{{ $employee->name }}</th>
                                    <td>{{ $formulas[$employee->employee_code] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </x-filament::section>
</x-workforce.page>
