<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(array_key_exists($locale, config('edrms.locales')), 404);

        $request->session()->put('locale', $locale);
        Auth::user()?->forceFill(['locale' => $locale])->save();

        return back();
    }
}
