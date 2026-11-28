<x-workforce.page title="Calendario de licencias">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.leave.index')">Volver a solicitudes</x-filament::button>
    </x-slot>

    <x-filament::section class="workforce-calendar-filters">
        <form method="get" action="{{ route('admin.leave.calendar') }}" class="workforce-actions">
            <input type="hidden" name="month" value="{{ $month->format('Y-m') }}">
            <x-workforce.select label="Área" name="area" :options="$areas" :selected="$filters['area'] ?? null" placeholder="Todas" />
            <x-workforce.select label="Sucursal" name="branch" :options="$branches" :selected="$filters['branch'] ?? null" placeholder="Todas" />
            <x-workforce.select label="Tipo" name="type" :options="$types" :selected="$filters['type']" />
            <x-workforce.select label="Motivo" name="reason" :options="$reasons" :selected="$filters['reason'] ?? null" placeholder="Todos" />
            <x-filament::button type="submit">Aplicar filtros</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="route('admin.leave.calendar', ['month' => $month->format('Y-m')])">Restablecer</x-filament::button>
        </form>
    </x-filament::section>

    <section class="workforce-calendar" aria-labelledby="leave-calendar-month">
        <div class="workforce-calendar-toolbar">
            <div>
                <h2 id="leave-calendar-month">{{ Illuminate\Support\Str::ucfirst($month->isoFormat('MMMM YYYY')) }}</h2>
                <p>Solicitudes aprobadas y feriados</p>
            </div>
            <nav class="workforce-actions" aria-label="Cambiar mes">
                <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-chevron-left" :href="route('admin.leave.calendar', [...$filters, 'month' => $month->subMonth()->format('Y-m')])">Anterior</x-filament::button>
                <x-filament::button tag="a" color="gray" size="sm" :href="route('admin.leave.calendar', [...$filters, 'month' => $today->format('Y-m')])">Hoy</x-filament::button>
                <x-filament::button tag="a" color="gray" size="sm" icon="heroicon-o-chevron-right" icon-position="after" :href="route('admin.leave.calendar', [...$filters, 'month' => $month->addMonth()->format('Y-m')])">Siguiente</x-filament::button>
            </nav>
        </div>

        @if ($events === [])
            <p class="workforce-calendar-empty">No hay solicitudes aprobadas para las fechas y los filtros seleccionados.</p>
        @endif

        <div class="workforce-calendar-scroll" role="region" aria-label="Días, solicitudes aprobadas y feriados" tabindex="0">
            <table class="workforce-calendar-grid" aria-labelledby="leave-calendar-month">
                <thead>
                    <tr>
                        @foreach (['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'] as $weekday)
                            <th scope="col">{{ $weekday }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($weeks as $week)
                        <tr>
                            @foreach ($week as $day)
                                @php($entries = $events[$day->toDateString()] ?? [])
                                <td @class([
                                    'workforce-calendar-outside' => $day->month !== $month->month,
                                    'workforce-calendar-weekend' => $day->isWeekend(),
                                ])>
                                    <div class="workforce-calendar-day">
                                        <time datetime="{{ $day->toDateString() }}" aria-label="{{ $day->isoFormat('dddd D [de] MMMM [de] YYYY') }}" @if ($day->isSameDay($today)) aria-current="date" @endif>{{ $day->day }}</time>
                                        @foreach ($holidays[$day->toDateString()] ?? [] as $holiday)
                                            <div class="workforce-calendar-event workforce-calendar-event-holiday">
                                                <strong>{{ $holiday['label'] }}</strong>
                                                <span>Feriado @if ($holiday['branches']) · {{ $holiday['branches'] }} @endif</span>
                                            </div>
                                        @endforeach
                                        @foreach (array_slice($entries, 0, 3) as $event)
                                            @include('admin.leave.calendar-event', ['event' => $event])
                                        @endforeach
                                        @if (count($entries) > 3)
                                            <details class="workforce-calendar-more">
                                                <summary>{{ count($entries) - 3 }} más</summary>
                                                @foreach (array_slice($entries, 3) as $event)
                                                    @include('admin.leave.calendar-event', ['event' => $event])
                                                @endforeach
                                            </details>
                                        @endif
                                    </div>
                                </td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
</x-workforce.page>
