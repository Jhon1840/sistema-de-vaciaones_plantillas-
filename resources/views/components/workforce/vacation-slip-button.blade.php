@props(['requestId'])

<x-filament::button
    tag="a"
    :href="route('admin.leave.vacation-slip', $requestId)"
    target="_blank"
    rel="noopener"
    data-vacation-slip-window
    {{ $attributes }}
>
    {{ $slot }}
</x-filament::button>

@once
    <script type="module" src="{{ asset('vacation-slip-window.js') }}"></script>
@endonce
