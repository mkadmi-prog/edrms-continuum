<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locales = array_keys(config('edrms.locales'));
        $locale = $request->session()->get('locale') ?? Auth::user()?->locale ?? config('app.locale');

        app()->setLocale(in_array($locale, $locales, true) ? $locale : 'en');

        return $next($request);
    }
}
