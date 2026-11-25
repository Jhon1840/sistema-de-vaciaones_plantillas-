<x-workforce.page title="Importar empleados">
    <x-slot name="actions">
        <x-filament::button tag="a" color="gray" :href="route('admin.employees.import.template')">Descargar plantilla XLSX</x-filament::button>
    </x-slot>
    <x-filament::section heading="Cargar archivo de empleados">
        <livewire:employee-import />
    </x-filament::section>
</x-workforce.page>
