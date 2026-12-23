<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('crm.profile', ['user' => $request->user()]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => 'required|current_password',
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        $user = $request->user();
        $user->update(['password' => Hash::make($data['password'])]);
        $request->session()->regenerate();

        AuditService::log('user', $user->id, 'auth.password_changed', 'user', $user->id);

        return back()->with('success', 'Password updated successfully.');
    }
}
