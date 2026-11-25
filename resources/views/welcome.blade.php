<x-workforce.auth title="Gestión de Personal">
    <p>Consulta empleados, vacaciones, licencias y planillas desde tu cuenta.</p>
    @auth
        <x-filament::button tag="a" :href="route('dashboard')">Abrir el panel</x-filament::button>
    @else
        <x-filament::button tag="a" :href="route('login')">Iniciar sesión</x-filament::button>
    @endauth
</x-workforce.auth>
