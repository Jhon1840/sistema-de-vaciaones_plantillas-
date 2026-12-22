<form wire:submit="apply" class="workforce-vacation-filters">
    {{ $this->form }}

    <div class="workforce-actions">
        <x-filament::button type="submit">{{ $report ? 'Generar reporte' : 'Aplicar filtros' }}</x-filament::button>
        <x-filament::button tag="a" color="gray" :href="route($report ? 'admin.leave.vacation-report' : 'admin.leave.vacation-history')">Limpiar</x-filament::button>
    </div>
</form>
