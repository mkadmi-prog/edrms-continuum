@extends('layouts.app')
@section('title', __('Classification assistant'))
@section('content')
@php($years = fn ($r) => ($r['active'] ?? '?').' + '.($r['semi_active'] ?? 0))
@php($disposition = fn ($code) => config("edrms.dispositions.$code.".app()->getLocale()) ?? config("edrms.dispositions.$code.en") ?? $code)
@php($confidence = ['high' => __('High'), 'medium' => __('Medium'), 'low' => __('Low')])
<div class="page-head">
    <div class="titles">
        <div class="breadcrumb"><a href="{{ route('assistant.index') }}">{{ __('Classification assistant') }}</a></div>
        <h1 dir="auto">{{ $row->title }}</h1>
        <span class="badge {{ $row->isDecided() ? 'badge-open' : 'badge-draft' }}">{{ $row->decisionLabel() }}</span>
        @if ($row->document) <a class="mono" href="{{ route('documents.show', $row->document) }}">{{ $row->document->identifier }}</a>@endif
    </div>
</div>

<div class="grid grid-side">
<div>
@if ($canDecide)<form method="post" action="{{ route('assistant.decide', $row) }}">@csrf @endif
    <div class="card stack">
        <h2>{{ __('Suggestions of the machine') }} <x-norm key="assistant" /></h2>
        @if (! $reveal)
            <p class="muted">{{ __('Hidden: you chose to decide alone. They will be shown after your decision.') }}</p>
        @elseif (! $row->suggestions)
            <p class="muted">{{ __('The assistant found nothing close enough in the classification scheme.') }}</p>
        @else
            @if (! preg_match('/\p{Arabic}{3}/u', $row->title.' '.$row->input_text))<div class="alert alert-warn">{{ __('This text is not in Arabic. The national scheme is written in Arabic: the suggestions are not reliable for this text.') }}</div>@endif
            @foreach ($row->suggestions as $i => $s)
                <label class="card" style="display:flex;gap:.8rem;align-items:flex-start;margin:0 0 .7rem;{{ $row->final_code === $s['code'] ? 'border-color:var(--ok);background:var(--ok-soft)' : '' }}">
                    @if ($canDecide)<input type="radio" name="choice" value="{{ $s['code'] }}" style="width:auto;margin-top:.3rem" @checked(old('choice') === $s['code'])>@endif
                    <span style="flex:1">
                        <strong class="mono" dir="ltr">{{ $s['code'] }}</strong> <strong dir="auto">{{ $s['title'] }}</strong>
                        <span class="badge badge-level">{{ __('Confidence') }}: {{ $confidence[$s['confidence']] ?? $s['confidence'] }}</span><br>
                        <span class="muted" style="font-size:.85rem" dir="auto">{{ $s['above'] }}</span><br>
                        <span style="font-size:.88rem">{{ __('Retention rule') }}: @if ($s['rule']){{ __(':n years, then', ['n' => $years($s['rule'])]) }} {{ $disposition($s['rule']['disposition']) }}@else {{ __('No retention rule') }}@endif</span><br>
                        <span class="muted" style="font-size:.82rem">{{ __('Why?') }} @if ($s['terms']){{ __('Words recognised:') }} <span dir="rtl">{{ implode('، ', $s['terms']) }}</span>.@endif @if ($s['examples']){{ __('Close to :n earlier decision(s) of archivists.', ['n' => $s['examples']]) }}@endif</span>
                    </span>
                </label>
            @endforeach
            <p class="muted" style="font-size:.82rem">{{ __('The confidence compares the suggestions with each other; it is not a probability. The retention rule comes from the retention schedule, not from the machine.') }}</p>
        @endif
    </div>

    @if ($canDecide)
        <div class="card stack">
            <h2>{{ __('Your decision') }}</h2>
            <label class="check"><input type="radio" name="choice" value="other" id="choice-other" @checked(old('choice', $reveal && $row->suggestions ? '' : 'other') === 'other')> {{ $reveal ? __('Another code:') : __('My code:') }}</label>
            <div class="field"><input type="search" id="other_code" name="other_code" list="nominal-list" autocomplete="off" dir="auto" value="{{ old('other_code') }}" placeholder="{{ __('Type a word or a code, e.g. leave, 2413') }}">
                <datalist id="nominal-list">@foreach ($catalogue as $n)<option value="{{ $n['code'] }} · {{ $n['title'] }}"></option>@endforeach</datalist></div>
            <label class="check"><input type="radio" name="choice" value="none" @checked(old('choice') === 'none')> {{ __('No code is suitable') }}</label>
            <div class="field"><label for="rationale" @class(['req' => $row->mode === 'assisted'])>{{ __('Reason for your decision') }}</label><textarea id="rationale" name="rationale" rows="3" maxlength="2000" dir="auto" @required($row->mode === 'assisted')>{{ old('rationale') }}</textarea>
                <div class="hint">{{ __('One sentence is enough. It is kept with the decision and cannot be changed afterwards.') }}</div></div>
            @if ($row->document && $row->document->isDraft())
                <label class="check"><input type="checkbox" name="apply" value="1" checked> {{ __('Give this name to the document') }}</label>
            @endif
            <div><button class="btn btn-primary">{{ __('Record my decision') }}</button></div>
        </div>
        <script>document.getElementById('other_code').addEventListener('input', function () { document.getElementById('choice-other').checked = true; });</script>
</form>
    @elseif ($row->isDecided())
        <div class="card">
            <h2>{{ __('Human decision') }}</h2>
            <dl class="meta">
                <dt>{{ __('Decision') }}</dt><dd>{{ $row->decisionLabel() }}@if ($row->chosen_rank) ({{ __('suggestion no. :n', ['n' => $row->chosen_rank]) }})@endif</dd>
                <dt>{{ __('Final code') }}</dt><dd><span class="mono" dir="ltr">{{ $row->final_code ?? '—' }}</span> <span dir="auto">{{ $row->final_title }}</span></dd>
                <dt>{{ __('Reason') }}</dt><dd dir="auto">{{ $row->rationale ?: '—' }}</dd>
                <dt>{{ __('Decided by') }}</dt><dd>{{ $row->user_name }} ({{ $row->user_roles }})</dd>
                <dt>{{ __('Date') }}</dt><dd>{{ $row->decided_at->format('Y-m-d H:i:s') }} ({{ $row->duration_seconds }} s)</dd>
            </dl>
            @php($node = $row->final_code ? collect($catalogue)->firstWhere('code', $row->final_code) : null)
            <div class="actions">
                @if ($node && ! $row->document_id && auth()->user()->can('documents.create'))<a class="btn btn-primary" href="{{ route('documents.create', ['name' => $node['id']]) }}">{{ __('Capture a document with this name') }}</a>@endif
                <a class="btn" href="{{ route('assistant.index') }}">{{ __('Another text') }}</a>
            </div>
        </div>
    @endif
</div>
<div>
    <div class="card"><h3>{{ __('Text read by the assistant') }}</h3><div dir="auto" style="white-space:pre-wrap;max-height:22rem;overflow:auto;font-size:.9rem">{{ $row->input_text ?: '—' }}</div></div>
    <div class="card">
        <h3>{{ __('Evidence') }}</h3>
        <dl class="meta" style="font-size:.85rem">
            <dt>{{ __('Engine') }}</dt><dd class="mono">{{ $row->engine }} {{ $row->engine_version }}</dd>
            <dt>{{ __('Mode') }}</dt><dd>{{ $row->mode === 'alone' ? __('Alone') : __('With the suggestions') }}</dd>
            <dt>{{ __('Examples used') }}</dt><dd>{{ $row->examples_used }}</dd>
            <dt>{{ __('Suggested on') }}</dt><dd>{{ $row->suggested_at->format('Y-m-d H:i:s') }}</dd>
            <dt>{{ __('Fingerprint of the text') }}</dt><dd><span class="hash" title="{{ $row->input_sha256 }}">{{ substr($row->input_sha256, 0, 16) }}…</span></dd>
            <dt>{{ __('Fingerprint of the scheme') }}</dt><dd><span class="hash" title="{{ $row->scheme_sha256 }}">{{ substr($row->scheme_sha256, 0, 16) }}…</span></dd>
            @if ($row->audit_hash)<dt>{{ __('Audit event') }}</dt><dd><span class="hash" title="{{ $row->audit_hash }}">{{ substr($row->audit_hash, 0, 16) }}…</span></dd>@endif
        </dl>
    </div>
</div>
</div>
@endsection
