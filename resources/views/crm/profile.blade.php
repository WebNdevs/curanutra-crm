@extends('layouts.app', ['title' => 'My Profile — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">My Account & Security</h1>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5 text-sm space-y-2">
        <h2 class="text-base font-semibold mb-3">Staff Identity</h2>
        <div><span class="text-slate-500">Name:</span> <strong>{{ $user->name }}</strong></div>
        <div><span class="text-slate-500">Email:</span> {{ $user->email }}</div>
        <div><span class="text-slate-500">Role:</span> <span class="uppercase font-semibold">{{ $user->role }}</span></div>
        <div><span class="text-slate-500">Team:</span> #{{ $user->team_id }}</div>
    </div>

    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Change Password</h2>
        <form method="post" action="{{ route('crm.profile.password') }}" class="space-y-3 text-sm">
            @csrf
            <div>
                <label class="block text-slate-600 mb-1" for="current_password">Current Password</label>
                <input id="current_password" type="password" name="current_password" required class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <div>
                <label class="block text-slate-600 mb-1" for="password">New Password (min 12 chars)</label>
                <input id="password" type="password" name="password" required minlength="12" class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <div>
                <label class="block text-slate-600 mb-1" for="password_confirmation">Confirm New Password</label>
                <input id="password_confirmation" type="password" name="password_confirmation" required minlength="12" class="w-full rounded border border-slate-300 px-3 py-1.5">
            </div>
            <button type="submit" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-2 font-medium cursor-pointer">Update Password</button>
        </form>
    </div>
</div>
@endsection
