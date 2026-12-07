@extends('layouts.app', ['title' => 'Sign In — CuraNutra CRM'])

@section('content')
<div class="min-h-[80vh] flex items-center justify-center">
    <div class="w-full max-w-md bg-white rounded-xl border border-slate-200 shadow-sm p-8">
        <h1 class="text-2xl font-semibold text-emerald-950">CuraNutra CRM</h1>
        <p class="text-sm text-slate-500 mt-1">Sign in to access your team workspace</p>

        <form method="post" action="{{ route('login') }}" class="mt-6 space-y-4">
            @csrf
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1" for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700 mb-1" for="password">Password</label>
                <input id="password" name="password" type="password" required class="w-full rounded-md border border-slate-300 px-3 py-2 text-sm focus:border-emerald-600 focus:outline-none">
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300"> Keep me signed in
            </label>
            <button type="submit" class="w-full rounded-md bg-emerald-800 hover:bg-emerald-900 text-white font-medium py-2.5 text-sm cursor-pointer">Sign In</button>
        </form>
    </div>
</div>
@endsection
