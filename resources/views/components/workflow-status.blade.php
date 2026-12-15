@props(['instance'])
<span class="badge wf-{{ $instance->status }}">{{ __(match ($instance->status) {
    'running' => 'In the circuit',
    'approved' => 'Approved',
    'rejected' => 'Returned',
    'cancelled' => 'Cancelled',
    default => $instance->status,
}) }}</span>
