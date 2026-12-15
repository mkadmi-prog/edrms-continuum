<dl class="meta">
    @if ($inherited ?? false)<dt>{{ __('Inherited from') }}</dt><dd><a href="{{ route('classification.show', $rule->heading) }}" class="mono">{{ $rule->heading->code }}</a></dd>@endif
    <dt>{{ __('Rule') }}</dt><dd class="mono">{{ $rule->rule_number ?? '—' }} @if ($rule->origin === 'common')<span class="badge badge-common">{{ __('common') }}</span>@endif</dd>
    <dt>{{ __('Active period') }}</dt><dd>{{ $rule->active_years !== null ? trans_choice(':n year|:n years', $rule->active_years, ['n' => $rule->active_years]) : '—' }} · {{ $rule->isEventBased() ? __('from the event') : __('from the closure of the folder') }}@if ($rule->active_event)<div class="muted" dir="auto">{{ $rule->active_event }}</div>@endif</dd>
    <dt>{{ __('Semi-active period') }}</dt><dd>{{ $rule->semi_active_years !== null ? trans_choice(':n year|:n years', $rule->semi_active_years, ['n' => $rule->semi_active_years]) : '—' }}@if ($rule->semi_active_event)<div class="muted" dir="auto">{{ $rule->semi_active_event }}</div>@endif</dd>
    <dt>{{ __('Final disposition') }}</dt><dd><span class="badge disp-{{ $rule->final_disposition }}">{{ $rule->dispositionLabel() }}</span></dd>
    <dt>{{ __('Copy') }}</dt><dd>{{ $rule->primary_copy ? __('Primary copy (ن.أ)') : '' }} {{ $rule->secondary_copy ? __('Secondary copy (ن.ث)') : '' }}</dd>
    <dt>{{ __('Responsible') }}</dt><dd dir="auto">{{ $rule->orgUnit?->label() ?? $rule->responsible_unit ?? '—' }}</dd>
    @if ($rule->notes)<dt>{{ __('Notes') }}</dt><dd dir="rtl">{{ $rule->notes }}</dd>@endif
    @if ($rule->source)<dt>{{ __('Source') }}</dt><dd class="muted">{{ $rule->source }}</dd>@endif
</dl>
