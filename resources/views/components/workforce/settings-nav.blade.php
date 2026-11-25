<div class="workforce-actions">
    <x-filament::button tag="a" :color="request()->routeIs('profile.edit') ? 'primary' : 'gray'" :href="route('profile.edit')">Perfil</x-filament::button>
    @if (auth()->user()->hasVerifiedEmail())
        <x-filament::button tag="a" :color="request()->routeIs('security.edit') ? 'primary' : 'gray'" :href="route('security.edit')">Seguridad</x-filament::button>
        <x-filament::button tag="a" :color="request()->routeIs('appearance.edit') ? 'primary' : 'gray'" :href="route('appearance.edit')">Apariencia</x-filament::button>
    @endif
</div>
