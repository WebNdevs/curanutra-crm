<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditService;
use App\Services\LeadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $email = strtolower(trim($credentials['email']));
        $throttleKey = 'login:' . sha1($email . '|' . $request->ip());
        if (RateLimiter::tooManyAttempts($throttleKey, 10)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()
                ->withErrors(['email' => "Too many login attempts. Please try again in {$seconds} seconds."])
                ->onlyInput('email');
        }

        if (!Auth::attempt([
            'email' => $email,
            'password' => $credentials['password'],
            'is_active' => true,
        ], (bool) $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, 60);
            AuditService::log('guest', null, 'auth.login_failed', 'user', null, [
                'email_masked' => LeadService::maskEmail($email),
                'ip' => $request->ip(),
            ]);

            return back()
                ->withErrors(['email' => 'Invalid credentials or inactive account.'])
                ->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();
        $now = now();
        User::query()->whereKey(Auth::id())->update([
            'last_login_at' => $now,
            'last_active_at' => $now,
        ]);
        AuditService::log('user', Auth::id(), 'auth.login', 'user', Auth::id());

        return redirect()->intended(route('crm.overview'));
    }

    public function logout(Request $request): RedirectResponse
    {
        $uid = Auth::id();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        AuditService::log('user', $uid, 'auth.logout', 'user', $uid);

        return redirect()->route('login');
    }
}
