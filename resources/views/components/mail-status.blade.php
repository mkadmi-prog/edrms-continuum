@props(['mail'])
<span class="badge mail-{{ $mail->status }}">{{ __(match ($mail->status) {
    'registered' => 'Registered',
    'assigned' => 'Assigned',
    'in_progress' => 'In progress',
    'answered' => 'Answered',
    'closed' => 'Closed',
    'pending' => 'To dispatch',
    'sent' => 'Sent',
    'cancelled' => 'Cancelled',
    default => $mail->status,
}) }}</span>@if ($mail->isOverdue()) <span class="badge mail-overdue">{{ __('Overdue') }}</span>@endif
@if ($mail->priority !== 'normal') <span class="badge prio-{{ $mail->priority }}">{{ $mail->priority === 'urgent' ? __('Urgent') : __('Very urgent') }}</span>@endif
