@extends('layouts.app', ['title' => 'Sign In — CuraNutra CRM'])

@section('content')
<div class="min-h-[85vh] flex items-center justify-center px-2">
    <div class="w-full max-w-md bg-white rounded-2xl border border-emerald-200 shadow-lg shadow-emerald-950/10 overflow-hidden">
        <div class="h-1.5 bg-gradient-to-r from-emerald-950 via-emerald-600 to-emerald-400"></div>
        <div class="p-8">
            <div class="flex items-center gap-3 mb-4">
                <div class="h-11 w-11 rounded-xl bg-gradient-to-br from-emerald-950 to-emerald-800 ring-1 ring-emerald-400/50 flex items-center justify-center text-white shadow-sm">
                    <svg class="h-6 w-6 text-emerald-200" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21c4.5-3.2 7-7.1 7-11.5C19 5.9 15.9 3 12 3S5 5.9 5 9.5C5 13.9 7.5 17.8 12 21z" />
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v8m0-4l3-2m-3 3l-3-2" />
                    </svg>
                </div>
                <div>
                    <h1 class="text-2xl font-semibold text-emerald-950 leading-tight">CuraNutra CRM</h1>
                    <p class="text-xs font-medium text-emerald-600">Herbal Wellness Customer Operations</p>
                </div>
            </div>
            <p class="text-sm text-slate-600">Sign in to access your team workspace</p>

            <form method="post" action="{{ route('login') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="email">Work Email</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus placeholder="you@curanutra.in" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-slate-700 mb-1" for="password">Password</label>
                    <input id="password" name="password" type="password" required placeholder="••••••••••••" class="w-full rounded-lg border border-slate-300 px-3.5 py-2.5 text-sm">
                </div>
                <label class="flex items-center gap-2 text-sm text-slate-600 cursor-pointer">
                    <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-emerald-800"> Keep me signed in
                </label>
                <button type="submit" class="w-full rounded-lg bg-gradient-to-r from-emerald-950 to-emerald-800 hover:from-emerald-900 hover:to-emerald-700 text-white font-medium py-2.5 text-sm cursor-pointer shadow-sm transition-all">Sign In</button>
            </form>
        </div>
    </div>
</div>
@endsection
