@props(['state'])

<x-filament::badge :color="match ($state) { 'approved' => 'success', 'denied' => 'danger', default => 'warning' }">
    {{ __('workforce.leave_states')[$state] ?? $state }}
</x-filament::badge>
