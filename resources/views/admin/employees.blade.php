<x-workforce.page title="Empleados">
    <x-slot name="actions">
        @can('employees.import')
            <x-filament::button tag="a" color="gray" :href="route('admin.employees.import')">Importar Excel</x-filament::button>
        @endcan
        @can('employees.create')
            <x-filament::button tag="a" :href="route('admin.employees.create')">Nuevo empleado</x-filament::button>
        @endcan
    </x-slot>

    <x-filament::section>
        <form method="get" class="workforce-actions">
            <x-workforce.input label="Buscar" name="q" :value="$filters['q'] ?? ''" maxlength="100" placeholder="Código o nombre" />
            <x-workforce.select label="Sucursal" name="branch" :options="$branches->pluck('name', 'id')" :selected="$filters['branch'] ?? null" placeholder="Todas" />
            <x-workforce.select label="Estado" name="state" :options="['current' => 'Vigentes', 'ACTIVE' => 'Activos', 'INACTIVE' => 'Inactivos', 'archived' => 'Archivados', 'all' => 'Todos']" :selected="$filters['state']" />
            <input type="hidden" name="per_page" value="{{ $employees->perPage() }}">
            <input type="hidden" name="sort" value="{{ $filters['sort'] }}">
            <input type="hidden" name="direction" value="{{ $filters['direction'] }}">
            <x-filament::button type="submit">Aplicar filtros</x-filament::button>
            <x-filament::button tag="a" color="gray" :href="route('admin.employees.index')">Limpiar</x-filament::button>
        </form>
    </x-filament::section>

    <livewire:employee-table :filters="$filters" :employees="$employees" />
</x-workforce.page>
