<main class="workforce-payroll-workspace" @if ($isEditable && ! $this->getMountedAction()) wire:poll.30s.visible @endif>
    <header class="workforce-payroll-toolbar">
        <div class="workforce-payroll-title">
            <x-filament::button tag="a" color="gray" size="sm" :href="route('admin.payroll.index')" icon="heroicon-o-arrow-left">
                Planillas
            </x-filament::button>
            <h1>{{ ucfirst($monthLabel) }}</h1>
            @if ($preview['status'] === 'open')
                <x-filament::badge color="warning">Sin cerrar</x-filament::badge>
            @elseif ($preview['status'] === 'closed')
                <x-filament::badge color="success">Cerrado</x-filament::badge>
            @elseif ($preview['status'] === 'reopened')
                <x-filament::badge color="info">Reabierta</x-filament::badge>
            @endif
        </div>
        <div class="workforce-actions">
            @if ($canSeeDetails)
                <x-filament::button tag="a" size="sm" color="gray" :href="route('admin.payroll.afp-formulas', ['month' => $month])">
                    Fórmulas especiales de AFP
                </x-filament::button>
                <x-filament::button tag="a" size="sm" color="gray" icon="heroicon-o-clock" :href="route('admin.payroll.month.history', $month)">
                    Historial de ediciones
                </x-filament::button>
            @endif
            @if ($hasExcludedEmployees)
                <x-filament::button type="button" size="sm" icon="heroicon-o-user-plus" wire:click="mountAction('restoreEmployee')">
                    Volver a agregar empleado
                </x-filament::button>
            @endif
            @can('payroll.report')
                @if ($preview['closed_run_id'] && config('workforce.company_code') === \App\Services\MinistryPayrollReport::COMPANY)
                    <x-filament::button tag="a" color="gray" :href="route('admin.payroll.ministry.show', $month)" icon="heroicon-o-document-text">
                        Generar informe: Ministerio de Trabajo — Planilla mensual
                    </x-filament::button>
                @endif
                @if ($preview['closed_run_id'] && $rows)
                    <x-workforce.payroll-slips :run="$preview['closed_run_id']" :rows="$rows" :filters="$filterQuery" />
                @endif
                @if ($rows)
                    <x-filament::button tag="a" color="gray" :href="route('admin.payroll.month.report', ['month' => $month] + $filterQuery)" icon="heroicon-o-arrow-down-tray">
                        Descargar Excel
                    </x-filament::button>
                @endif
            @endcan
            @can('access.manage')
                @if ($isEditable)
                    <x-filament::button type="button" icon="heroicon-o-arrow-up-tray" wire:click="mountAction('uploadCommissions')">
                        {{ $commissionHistory ? 'Subir otro documento de comisiones' : 'Subir documento de comisiones' }}
                    </x-filament::button>
                @endif
            @endcan
            @can('payroll.close')
                @if ($isEditable && $preview['rows'])
                    <x-filament::button type="button" color="warning" icon="heroicon-o-lock-closed"
                        wire:click="mountAction('closeMonth', { fingerprint: '{{ $fingerprint }}' })"
                        :disabled="$preview['pending'] > 0">
                        Cerrar mes
                    </x-filament::button>
                @endif
            @endcan
            @can('payroll.reopen')
                @if (in_array($preview['status'], ['closed', 'expired'], true))
                    <x-filament::button type="button" color="warning" icon="heroicon-o-lock-open"
                        wire:click="mountAction('reopenMonth')">
                        Reabrir planilla
                    </x-filament::button>
                @endif
            @endcan
        </div>
    </header>

    @switch($preview['status'])
        @case('open')
        @case('reopened')
            <p class="workforce-muted">{{ $preview['status'] === 'open' ? "En vivo · Cierre disponible hasta el {$deadline}." : 'En vivo · Disponible para editar y volver a cerrar.' }}</p>
            @if ($preview['pending'])
                <div class="workforce-notice workforce-payroll-pending-notice">
                    <p role="status">
                        Importes preliminares. Completa los datos pendientes de {{ $preview['pending'] }} {{ $preview['pending'] === 1 ? 'empleado' : 'empleados' }} para habilitar el cierre.
                    </p>
                    @if ($canSeeDetails)
                        <x-filament::button type="button" size="sm" color="gray" icon="heroicon-o-clipboard-document-list"
                            aria-haspopup="dialog" x-on:click="$dispatch('open-modal', { id: 'payroll-pending-employees' })">
                            Ver datos pendientes
                        </x-filament::button>
                    @endif
                </div>
            @endif
            @break
        @case('closed')
            <p class="workforce-notice" role="status">
                Planilla cerrada
                @if ($preview['closed_at'])
                    el {{ \Carbon\CarbonImmutable::parse($preview['closed_at'], 'UTC')->setTimezone(\App\Services\MonthlyPayrollPeriod::ZONE)->format('d/m/Y H:i') }}
                @endif
                @if ($preview['closed_by'])
                    por {{ $preview['closed_by'] }}
                @endif
            </p>
            @if (! $preview['rows'])
                <p>Consulta el archivo guardado en el historial de importaciones.</p>
            @endif
            @break
        @case('expired')
            <p class="workforce-notice" role="status">Vencido — pendiente de regularización. El plazo terminó el {{ $deadline }}.</p>
            @break
        @case('future')
            <p>La planilla estará disponible al comenzar este mes.</p>
            @break
        @case('setup')
            <p>Completa la carga inicial para generar las planillas.</p>
            @break
    @endswitch

    @if ($preview['reopening'])
        <div class="workforce-notice">
            <p>Última reapertura el {{ \Carbon\CarbonImmutable::parse($preview['reopening']->created_at, 'UTC')->setTimezone(\App\Services\MonthlyPayrollPeriod::ZONE)->format('d/m/Y H:i') }} por {{ $preview['reopening']->name ?? 'Usuario registrado en auditoría' }}.</p>
            <p><strong>Motivo</strong> {{ $preview['reopening']->reason }}</p>
        </div>
    @endif

    @if ($commissionHistory)
        <details class="workforce-stack">
            <summary>Historial de comisiones</summary>
            <div class="workforce-table-wrap">
                <table class="workforce-table">
                    <thead>
                        <tr><th scope="col">Archivo</th><th scope="col">Cargado por</th><th scope="col">Fecha y hora</th><th scope="col">Estado</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($commissionHistory as $upload)
                            <tr>
                                <td>{{ $upload->original_filename }}</td>
                                <td>{{ $upload->uploaded_by }}</td>
                                <td>{{ \Carbon\CarbonImmutable::parse($upload->source_uploaded_at, 'UTC')->setTimezone(\App\Services\MonthlyPayrollPeriod::ZONE)->format('d/m/Y H:i') }}</td>
                                <td>{{ $loop->first ? 'Vigente' : 'Reemplazado' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    @if ($preview['rows'] && $canSeeDetails)
        @php($canEdit = $isEditable && auth()->user()->can('payroll.edit'))
        <p class="workforce-muted">
            {{ $preview['through'] ? 'Asistencia hasta el ' . $preview['through'] : 'Sin asistencia cargada' }}
            · {{ $preview['review'] }} días por revisar · {{ $preview['missing_attendance'] }} empleados sin registros
        </p>
        <div class="workforce-actions">
            <x-workforce.select name="branch" id="payroll-branch" label="Sucursal" :options="$branches"
                :selected="$branch" placeholder="Todas las sucursales" wire:model.live="branch" />
            <x-workforce.select name="advance" id="payroll-advance" label="Anticipo" :options="$advanceOptions"
                :selected="$advance" placeholder="Todos" wire:model.live="advance" />
            @if ($filtered)
                <x-filament::button tag="a" color="gray" :href="route('admin.payroll.month.show', $month)">Limpiar filtros</x-filament::button>
                <p class="workforce-muted" role="status">{{ count($rows) }} de {{ count($preview['rows']) }} empleados</p>
            @endif
        </div>
        @if ($rows)
            <div class="workforce-payroll-viewport" tabindex="0" role="region" aria-label="Planilla de {{ $monthLabel }}">
                <table class="workforce-table workforce-payroll-grid">
                    <thead>
                        <tr>
                            @foreach ($columns as $key => $label)
                                <th scope="col" @class(['workforce-payroll-employee' => $key === 'name'])>{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="payroll-{{ $month }}-{{ $row['employee_id'] }}">
                                @foreach ($columns as $key => $label)
                                    @if ($key === 'name')
                                        <th scope="row" class="workforce-payroll-employee">
                                            @include('livewire.payroll-cell-value')
                                            @if ($row['issues'])
                                                <div class="workforce-muted">{{ implode(' · ', $row['issues']) }}</div>
                                            @endif
                                            @if ($canManageEmployees)
                                                <x-filament::icon-button type="button" icon="heroicon-o-user-minus" color="danger" size="sm"
                                                    :label="'Quitar a '.$row['cells']['name'].' de la planilla'" tooltip="Quitar de la planilla"
                                                    wire:click="mountAction('excludeEmployee', { employee: {{ $row['employee_id'] }} })" />
                                            @endif
                                        </th>
                                    @else
                                        <td title="{{ match ($key) {
                                            'absence_discount' => isset($row['cells'][$key]) ? $row['absence_days'] . ' faltas' : '',
                                            'other' => $row['late_days'] . ' días con atraso · ' . $row['late_discount_days'] . ' días de descuento por atraso',
                                            default => '',
                                        } }}">
                                            @include('livewire.payroll-cell-value')
                                        </td>
                                    @endif
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            @foreach (array_keys($columns) as $key)
                                @if ($key === 'name')
                                    <th scope="row" class="workforce-payroll-employee">{{ $filtered ? 'TOTALES FILTRADOS' : $totals[$key] }}</th>
                                @else
                                    <td>{{ isset($totals[$key]) ? number_format((float) $totals[$key], 2, '.', ',') : '' }}</td>
                                @endif
                            @endforeach
                        </tr>
                    </tfoot>
                </table>
            </div>
        @else
            <p role="status">No hay empleados que coincidan con los filtros.</p>
        @endif
    @elseif ($isEditable && $preview['rows'] === [])
        <p>El período no tiene empleados para calcular.</p>
    @endif
    @if ($isEditable && $canSeeDetails)
        <x-filament::modal id="payroll-pending-employees" heading="Empleados con datos pendientes"
            width="lg" class="workforce-payroll-pending-modal" sticky-header sticky-footer>
            @if ($preview['pending'])
                <ul class="workforce-payroll-pending-list" role="list">
                    @foreach ($preview['rows'] as $employee)
                        @continue($employee['issues'] === [])
                        <li wire:key="payroll-pending-{{ $month }}-{{ $employee['employee_id'] }}">
                            <strong>{{ $employee['cells']['name'] }}</strong>
                            <ul class="workforce-payroll-pending-issues">
                                @foreach ($employee['issues'] as $issue)
                                    <li>{{ $issue }}</li>
                                @endforeach
                            </ul>
                        </li>
                    @endforeach
                </ul>
            @else
                <p role="status">Todos los empleados tienen los datos necesarios para el cierre.</p>
            @endif
            <x-slot name="footer">
                <x-filament::button type="button" color="gray"
                    x-on:click="$dispatch('close-modal', { id: 'payroll-pending-employees' })">
                    Cerrar
                </x-filament::button>
            </x-slot>
        </x-filament::modal>
    @endif

    <x-filament-actions::modals />
</main>
