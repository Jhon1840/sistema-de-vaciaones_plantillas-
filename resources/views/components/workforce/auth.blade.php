@props(['title'])

<x-filament-panels::layout.base>
    <main class="workforce-auth-main">
        <div class="workforce-auth-card">
            <div class="workforce-auth-brand">
                <x-filament-panels::logo />
            </div>
            <x-filament::section :heading="$title">
                <div class="workforce-stack">
                    @if (session('status'))
                        <p role="status" class="workforce-notice">{{ __('workforce.auth_status.' . session('status')) === 'workforce.auth_status.' . session('status') ? session('status') : __('workforce.auth_status.' . session('status')) }}</p>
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
            </x-filament::section>
        </div>
    </main>
</x-filament-panels::layout.base>
