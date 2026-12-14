@props(['document'])
@if ($document->isRecord())
    <span class="badge badge-record">{{ __('Record') }}</span>
@else
    <span class="badge badge-draft">{{ __('Draft') }}</span>
@endif
