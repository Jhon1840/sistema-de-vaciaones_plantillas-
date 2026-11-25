<form wire:submit="save" class="workforce-stack">
    <p>Utilice la plantilla para preparar el archivo. Tamaño máximo de 10 MB.</p>
    {{ $this->form }}
    <div><x-filament::button type="submit">Importar empleados</x-filament::button></div>
</form>
