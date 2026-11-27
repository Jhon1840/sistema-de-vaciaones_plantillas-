@php($tag = $event->has_detail ? 'a' : 'div')
<{{ $tag }} @class([
    'workforce-calendar-event',
    'workforce-calendar-event-vacation' => $event->type_code === 'vacation',
]) @if ($event->has_detail) href="{{ route('admin.leave.show', $event->id) }}" @endif>
    <strong>{{ $event->employee_name }}</strong>
    <span>{{ $event->type_name }}@if ($event->reason_name) · {{ $event->reason_name }}@endif</span>
</{{ $tag }}>
