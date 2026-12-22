<x-workforce.page title="Reporte de licencias">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Solicitudes de licencia</x-filament::button>
        @if ($rows->total() > 0)
            <x-filament::button tag="a" icon="heroicon-o-arrow-down-tray" :href="route('admin.leave.report.download', $filters)">
                Exportar a Excel
            </x-filament::button>
        @endif
    </x-slot>

    <x-filament::section>
        <form method="get" action="{{ route('admin.leave.report') }}" class="workforce-actions" x-data="{ branch: @js((string) ($filters['branch'] ?? '')) }">
            <x-workforce.input label="Fecha de ausencia desde" name="from" type="date" :value="$filters['from']" required />
            <x-workforce.input label="Fecha de ausencia hasta" name="to" type="date" :value="$filters['to']" required />
            <x-workforce.select label="Sucursal" name="branch" :options="$branches" :selected="$filters['branch'] ?? null"
                placeholder="Todas" x-model="branch" x-on:change="$refs.area.value = ''" />
            <div class="workforce-field">
                <label for="leave-report-area">Área</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="leave-report-area" name="area" x-ref="area">
                        <option value="">Todas</option>
                        @foreach ($areas as $area => $locations)
                            @php($branchIds = $locations->pluck('branch_id')->filter()->map(fn ($id) => (string) $id)->values()->all())
                            <option value="{{ $area }}" @selected(($filters['area'] ?? null) === (string) $area)
                                x-bind:hidden="branch !== '' && ! @js($branchIds).includes(branch)"
                                x-bind:disabled="branch !== '' && ! @js($branchIds).includes(branch)">{{ $area }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <x-workforce.select label="Tipo de licencia" name="type" :options="$types" :selected="$filters['type'] ?? null" placeholder="Todos" />
            <x-workforce.select label="Estado" name="state" :options="['all' => 'Todos', ...__('workforce.leave_states')]" :selected="$filters['state']" />
            <x-workforce.input label="Buscar" name="q" :value="$filters['q'] ?? ''" maxlength="100" placeholder="Empleado o número de solicitud" />
            <x-filament::button type="submit">Buscar</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.report')">Limpiar</x-filament::button>
        </form>
    </x-filament::section>

    <x-filament::section>
        @forelse ($groups as $branch)
            <details open class="mb-3">
                <summary class="cursor-pointer font-semibold">Sucursal · {{ $branch['name'] }}</summary>
                @foreach ($branch['areas'] as $area => $employees)
                    <details open class="ms-4 mt-2">
                        <summary class="cursor-pointer font-semibold">Área · {{ $area }}</summary>
                        @foreach ($employees as $records)
                            <details open class="ms-4 mt-2">
                                <summary class="cursor-pointer font-medium">Empleado · {{ $records->first()->employee_name }}</summary>
                                <div class="workforce-table-wrap">
                                    <table class="workforce-table">
                                        <thead>
                                            <tr>
                                                <th scope="col">N.º de solicitud</th>
                                                <th scope="col">Fecha de solicitud</th>
                                                <th scope="col">Concepto</th>
                                                <th scope="col">Fecha de ausencia</th>
                                                <th scope="col">Tiempo</th>
                                                <th scope="col">Observaciones</th>
                                                <th scope="col">Estado</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($records as $record)
                                                <tr>
                                                    <td>
                                                        @if ($record->has_detail)
                                                            <a class="underline" href="{{ route('admin.leave.show', $record->id) }}">{{ $record->request_no }}</a>
                                                        @else
                                                            {{ $record->request_no }}
                                                        @endif
                                                    </td>
                                                    <td>{{ $record->submitted_date ?? '—' }}</td>
                                                    <td>{{ $record->type_name }}</td>
                                                    <td>{{ $record->absence_date }}</td>
                                                    <td>{{ $record->duration }}</td>
                                                    <td>{{ $record->applicant_comment ?? '—' }}</td>
                                                    <td><x-workforce.leave-status :state="$record->state" /></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </details>
                        @endforeach
                    </details>
                @endforeach
            </details>
        @empty
            <p>No se encontraron licencias con los filtros seleccionados.</p>
        @endforelse

        {{ $rows->links() }}
    </x-filament::section>
</x-workforce.page>
