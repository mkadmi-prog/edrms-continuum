@if (auth()->check())
@include('errors.403-app')
@else
<!DOCTYPE html><html><head><meta charset="utf-8"><title>403</title></head><body style="font-family:sans-serif;padding:3rem"><h1>403</h1><p>{{ __('Access refused') }}</p></body></html>
@endif
