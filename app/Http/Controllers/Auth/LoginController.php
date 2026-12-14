<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditTrail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LoginController extends Controller
{
    private const MAX_ATTEMPTS = 5;

    private const LOCK_MINUTES = 15;

    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, AuditTrail $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user?->isLocked()) {
            return back()->withErrors(['email' => __('Too many failed attempts. Try again in :minutes minutes.', ['minutes' => self::LOCK_MINUTES])])->onlyInput('email');
        }

        if (! Auth::attempt($credentials + ['is_active' => true], $request->boolean('remember'))) {
            if ($user) {
                $user->failed_logins++;
                if ($user->failed_logins >= self::MAX_ATTEMPTS) {
                    $user->locked_until = now()->addMinutes(self::LOCK_MINUTES);
                    $user->failed_logins = 0;
                }
                $user->save();
                $audit->record('auth.login_failed', $user, ['locked' => $user->locked_until !== null]);
            }

            return back()->withErrors(['email' => __('These credentials do not match our records.')])->onlyInput('email');
        }

        $request->session()->regenerate();
        $user = Auth::user();
        $user->forceFill(['failed_logins' => 0, 'locked_until' => null, 'last_login_at' => now()])->save();
        $request->session()->put('locale', $user->locale);
        $audit->record('auth.login', $user);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request, AuditTrail $audit): RedirectResponse
    {
        $audit->record('auth.logout', Auth::user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
