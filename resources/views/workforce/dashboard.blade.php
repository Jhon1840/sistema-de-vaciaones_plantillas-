<x-filament-panels::page>
    <x-filament::section class="workforce-dashboard-welcome">
        <x-slot name="heading">Bienvenido, {{ auth()->user()->name }}</x-slot>
        <p>Accede a los módulos de personal y a los datos de tu cuenta.</p>
    </x-filament::section>
    <div class="workforce-grid">
        @foreach ([
            ['employees.view', 'Empleados', 'admin.employees.index'],
            ['leave.view', 'Licencias', 'admin.leave.index'],
            ['payroll.view', 'Planillas', 'admin.payroll.index'],
            ['access.manage', 'Cuentas', 'admin.accounts.index'],
            ['access.manage', 'Accesos', 'admin.access.index'],
        ] as [$permission, $label, $route])
            @can($permission)
                <x-filament::section class="workforce-dashboard-module">
                    <x-filament::button tag="a" :href="route($route)">{{ $label }}</x-filament::button>
                </x-filament::section>
            @endcan
        @endforeach
    </div>
</x-filament-panels::page>
