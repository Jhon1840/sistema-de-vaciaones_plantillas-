@props(['run', 'rows', 'filters' => []])

@php
    $modalId = 'payroll-slips-'.$run;
    $formId = $modalId.'-form';
    $labels = collect($rows)->mapWithKeys(fn (array $row): array => [$row['employee_id'] => implode(' · ', array_filter([
        $row['cells']['name'] ?? 'Empleado '.$row['employee_id'],
        $row['cells']['code'] ?? null,
        $row['cells']['document'] ?? null,
    ]))]);
    $selected = array_values(array_intersect(array_map('strval', array_filter((array) old('employees', []), 'is_scalar')), $labels->keys()->all()));
@endphp

<div wire:key="{{ $modalId }}-{{ md5(json_encode($filters)) }}" x-data="{
        search: '',
        selected: @js($selected),
        labels: @js($labels->values()->all()),
        matches(label) {
            const normalize = value => value.toLocaleLowerCase().normalize('NFD').replace(/\p{M}/gu, '');
            return normalize(label).includes(normalize(this.search.trim()));
        }
    }"
    @if ($errors->payroll_slips->any())
        x-init="$nextTick(() => $dispatch('open-modal', { id: @js($modalId) }))"
    @endif>
    <x-filament::modal :id="$modalId" heading="Generar boletas PDF" width="lg"
        class="workforce-payroll-slips" sticky-footer :close-by-clicking-away="false">
        <x-slot name="trigger">
            <x-filament::button type="button" size="sm" icon="heroicon-o-document-text"
                aria-haspopup="dialog" :aria-controls="$modalId">
                Generar boletas PDF
            </x-filament::button>
        </x-slot>

        <form id="{{ $formId }}" method="post" action="{{ route('admin.payroll.slips', $run) }}" class="workforce-payroll-slip-form">
        @csrf
        @foreach ($filters as $field => $value)
            <input type="hidden" name="{{ $field }}" value="{{ $value }}">
        @endforeach
        @if ($errors->payroll_slips->any())
            <ul role="alert" class="workforce-notice">
                @foreach ($errors->payroll_slips->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif

        <x-workforce.input label="Buscar por nombre, código o CI" name="slip_search" type="search" x-model="search" autocomplete="off" autofocus />
        <fieldset class="workforce-checks workforce-payroll-slip-employees">
            <legend>Empleados del cierre</legend>
            @foreach ($labels as $employee => $label)
                <label x-show="matches(@js($label))">
                    <x-filament::input.checkbox name="employees[]" :value="$employee" x-model="selected" />
                    {{ $label }}
                </label>
            @endforeach
            <p x-cloak x-show="!labels.some(label => matches(label))" class="workforce-muted" role="status">
                No hay empleados que coincidan con la búsqueda.
            </p>
        </fieldset>
        <p class="workforce-muted" role="status" x-text="selected.length + ' de {{ count($rows) }} seleccionados'"></p>
        </form>

        <x-slot name="footerActions">
            <x-filament::button type="submit" :form-id="$formId" name="scope" value="selected"
                x-bind:disabled="selected.length === 0">
                Generar selección
            </x-filament::button>
            <x-filament::button type="submit" :form-id="$formId" name="scope" value="all" color="gray">
                Generar todas ({{ count($rows) }})
            </x-filament::button>
        </x-slot>
    </x-filament::modal>
</div>
