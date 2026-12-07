<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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

        if (!Auth::attempt([
            'email' => strtolower($credentials['email']),
            'password' => $credentials['password'],
            'is_active' => true,
        ], (bool) $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Invalid credentials or inactive account.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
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
