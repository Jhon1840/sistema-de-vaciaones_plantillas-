<form method="post" action="{{ $role ? route('admin.access.roles.update', $role['id']) : route('admin.access.roles.store') }}" class="workforce-stack">
    @csrf
    @if ($role)
        @method('PUT')
    @endif
    @php
        $formId = (string) ($role['id'] ?? 'new');
        $retry = old('role_form') === $formId;
        $selected = $retry ? (array) old('permissions', []) : ($role['permissions'] ?? collect())->all();
    @endphp
    <input type="hidden" name="role_form" value="{{ $formId }}">
    <input type="hidden" name="permissions_present" value="1">
    <x-workforce.input label="Nombre del rol" name="name" :value="$retry ? old('name') : ($role['name'] ?? '')" maxlength="100" required />
    <div class="workforce-permission-grid">
        @foreach ($permissionGroups->except('access') as $module => $permissions)
            <fieldset class="workforce-checks workforce-permission-group">
                <legend>{{ $moduleLabels[$module] ?? $module }}</legend>
                @foreach ($permissions as $key => $label)
                    <label><x-filament::input.checkbox name="permissions[]" :value="$key" :checked="in_array($key, $selected, true)" /> {{ $label }}</label>
                @endforeach
            </fieldset>
        @endforeach
    </div>
    <div><x-filament::button type="submit">Guardar rol</x-filament::button></div>
</form>
