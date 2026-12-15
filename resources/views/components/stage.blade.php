@props(['folder'])
@php($stage = $folder->stage())
<span class="stage stage-{{ $stage }}">{{ __(match ($stage) {
    'active' => 'Current',
    'semi_active' => 'Semi-active',
    'due' => 'Due for disposition',
    'awaiting_event' => 'Awaiting event',
    'unscheduled' => 'No rule',
    'destroyed' => 'Destroyed',
    'transferred' => 'Transferred',
    default => $stage,
}) }}@if ($folder->disposition_action && ! $folder->disposition_status) · {{ \App\Models\RetentionRule::dispositionAbbr($folder->disposition_action) }}@endif</span>
@if ($folder->relationLoaded('holds') ? $folder->holds->whereNull('released_at')->isNotEmpty() : false)<span class="stage stage-hold">{{ __('Legal hold') }}</span>@endif
