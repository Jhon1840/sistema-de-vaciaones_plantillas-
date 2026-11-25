@props(['title'])

<x-filament-panels::layout.index>
    <div class="workforce-page workforce-stack">
        <header class="workforce-page-heading">
            <h1>{{ $title }}</h1>
            @isset($actions)
                <div class="workforce-actions">{{ $actions }}</div>
            @endisset
        </header>

        @if (session('success'))
            <p class="workforce-notice" role="status">{{ session('success') }}</p>
        @endif

        @if ($errors->any())
            <ul class="workforce-notice workforce-error" role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        {{ $slot }}
    </div>
</x-filament-panels::layout.index>
