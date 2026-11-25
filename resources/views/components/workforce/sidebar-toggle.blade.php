<div class="workforce-sidebar-toggle" x-data="{}" x-cloak x-show="! $store.sidebar.isMobile">
    <x-filament::button
        type="button"
        color="gray"
        size="sm"
        icon="heroicon-o-bars-3"
        aria-controls="fi-main-sidebar"
        x-bind:aria-expanded="$store.sidebar.isOpen"
        x-on:click="$store.sidebar.isOpen ? $store.sidebar.close() : $store.sidebar.open($el)"
    >
        <span x-text="$store.sidebar.isOpen ? 'Encoger menú' : 'Desplegar menú'">Encoger menú</span>
    </x-filament::button>
</div>
