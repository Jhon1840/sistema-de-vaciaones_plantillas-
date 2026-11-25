@props(['paginator'])

<nav class="workforce-actions workforce-pagination" aria-label="Paginación">
    @if ($paginator->previousPageUrl())
        <x-filament::button tag="a" color="gray" rel="prev" :href="$paginator->previousPageUrl()">Anterior</x-filament::button>
    @endif
    <span>Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
    @if ($paginator->nextPageUrl())
        <x-filament::button tag="a" color="gray" rel="next" :href="$paginator->nextPageUrl()">Siguiente</x-filament::button>
    @endif
</nav>
