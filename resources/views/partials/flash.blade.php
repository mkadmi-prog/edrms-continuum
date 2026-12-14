@if (session('status'))
    <div class="alert alert-ok"><span>{{ session('status') }}</span>@if (session('norm'))<x-norm :key="session('norm')" />@endif</div>
@endif
@if (session('warning'))
    <div class="alert alert-warn"><span>{{ session('warning') }}</span><x-norm key="formats" /></div>
@endif
@if (session('error'))
    <div class="alert alert-error"><span>{{ session('error') }}</span>@if (session('norm'))<x-norm :key="session('norm')" />@endif</div>
@endif
@if (session('import_errors'))
    <div class="alert alert-warn"><div><strong>{{ __('Lines not imported') }}</strong><ul>@foreach (session('import_errors') as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
@endif
@if ($errors->any())
    <div class="alert alert-error"><div><strong>{{ __('Please correct the form.') }}</strong><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
@endif
