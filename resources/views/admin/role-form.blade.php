<form method="post" action="{{ $role ? route('admin.access.roles.update', $role['id']) : route('admin.access.roles.store') }}" class="workforce-stack">
    @csrf
    @if ($role)
        @method('PUT')
    @endif
    <input type="hidden" name="permissions_present" value="1">
    <x-workforce.input label="Nombre del rol" name="name" :value="$role['name'] ?? ''" maxlength="100" required />
    <fieldset class="workforce-checks">
        <legend>Permisos</legend>
        @foreach ($permissions as $key => $label)
            <label><x-filament::input.checkbox name="permissions[]" :value="$key" :checked="$role && $role['permissions']->contains($key)" /> {{ $label }}</label>
        @endforeach
    </fieldset>
    <div><x-filament::button type="submit">Guardar rol</x-filament::button></div>
</form>
