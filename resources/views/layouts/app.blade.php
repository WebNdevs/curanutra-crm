<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'CuraNutra CRM' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex">
    @auth
    <aside class="w-64 bg-emerald-950 text-emerald-50 flex flex-col shrink-0">
        <div class="px-5 py-5 border-b border-emerald-900">
            <div class="text-lg font-semibold tracking-tight text-white">CuraNutra CRM</div>
            <div class="text-xs text-emerald-300 mt-0.5">Private Automation Platform</div>
        </div>
        <nav class="flex-1 px-3 py-4 space-y-1 text-sm">
            <a href="{{ route('crm.overview') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.overview') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Overview</a>
            <a href="{{ route('crm.leads.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.leads.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Lead Inbox</a>
            <a href="{{ route('crm.conversations.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.conversations.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Conversations</a>

            @if(auth()->user()->isSupervisorOrAdmin())
                <a href="{{ route('crm.team.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.team.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Team & Routing</a>
                <a href="{{ route('crm.rules.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.rules.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Follow-up Rules</a>
                <a href="{{ route('crm.knowledge.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.knowledge.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Knowledge Base</a>
            @endif

            @if(auth()->user()->hasRole('admin'))
                <a href="{{ route('crm.settings.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.settings.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Channel Settings & API</a>
            @endif

            @if(auth()->user()->hasRole('admin', 'supervisor', 'analyst'))
                <a href="{{ route('crm.operations.index') }}" class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.operations.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Operations Centre</a>
            @endif
        </nav>
        <div class="p-4 border-t border-emerald-900 text-xs">
            <div class="font-medium text-white">{{ auth()->user()->name }}</div>
            <div class="text-emerald-300 uppercase tracking-wide mt-0.5">{{ auth()->user()->role }} · Team {{ auth()->user()->team_id }}</div>
            <a href="{{ route('crm.profile.show') }}" class="block mt-2 text-emerald-200 hover:text-white underline">Account & Password</a>
            <form method="post" action="{{ route('logout') }}" class="mt-2">
                @csrf
                <button type="submit" class="w-full text-left px-3 py-1.5 rounded bg-emerald-900 hover:bg-emerald-800 text-emerald-100 cursor-pointer">Sign Out</button>
            </form>
        </div>
    </aside>
    @endauth

    <main class="flex-1 min-w-0 p-6 lg:p-8">
        @if(session('success'))
            <div class="mb-5 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
