<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'CuraNutra CRM' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen md:flex overflow-x-hidden">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[60] focus:rounded focus:bg-emerald-900 focus:px-3 focus:py-2 focus:text-sm focus:text-white">Skip to main content</a>

    @auth
    <div class="flex flex-col md:flex-row min-h-screen w-full min-w-0">
        <header class="md:hidden sticky top-0 z-30 flex items-center justify-between bg-emerald-950 text-white px-4 py-3 border-b border-emerald-900">
            <button type="button" id="sidebarToggleBtn" aria-expanded="false" aria-controls="crmSidebar" aria-label="Open navigation menu" class="inline-flex items-center justify-center rounded-md p-2 text-emerald-100 hover:bg-emerald-900 cursor-pointer">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <div class="font-semibold tracking-tight text-sm">CuraNutra CRM</div>
            <span class="text-[11px] uppercase tracking-wide px-2 py-0.5 rounded bg-emerald-900 text-emerald-200">{{ auth()->user()->role }}</span>
        </header>

        <div id="crmSidebarBackdrop" class="fixed inset-0 bg-slate-900/50 z-40 hidden md:hidden" aria-hidden="true"></div>

        <aside id="crmSidebar" aria-label="Primary navigation" class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full md:translate-x-0 md:static bg-emerald-950 text-emerald-50 flex flex-col shrink-0 transition-transform duration-200 ease-out">
            <div class="px-5 py-5 border-b border-emerald-900 flex items-center justify-between">
                <div>
                    <div class="text-lg font-semibold tracking-tight text-white">CuraNutra CRM</div>
                    <div class="text-xs text-emerald-300 mt-0.5">Private Automation Platform</div>
                </div>
                <button type="button" id="sidebarCloseBtn" aria-label="Close navigation menu" class="md:hidden rounded p-1.5 text-emerald-200 hover:bg-emerald-900 cursor-pointer">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <nav class="flex-1 px-3 py-4 space-y-1 text-sm overflow-y-auto">
                <a href="{{ route('crm.overview') }}" @if(request()->routeIs('crm.overview')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.overview') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Overview</a>
                <a href="{{ route('crm.leads.index') }}" @if(request()->routeIs('crm.leads.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.leads.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Lead Inbox</a>
                <a href="{{ route('crm.conversations.index') }}" @if(request()->routeIs('crm.conversations.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.conversations.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Conversations</a>

                @if(auth()->user()->isSupervisorOrAdmin())
                    <a href="{{ route('crm.team.index') }}" @if(request()->routeIs('crm.team.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.team.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Team & Routing</a>
                    <a href="{{ route('crm.rules.index') }}" @if(request()->routeIs('crm.rules.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.rules.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Follow-up Rules</a>
                    <a href="{{ route('crm.knowledge.index') }}" @if(request()->routeIs('crm.knowledge.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.knowledge.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Knowledge Base</a>
                @endif

                @if(auth()->user()->hasRole('admin'))
                    <a href="{{ route('crm.settings.index') }}" @if(request()->routeIs('crm.settings.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.settings.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Channel Settings & API</a>
                @endif

                @if(auth()->user()->hasRole('admin', 'supervisor', 'analyst'))
                    <a href="{{ route('crm.operations.index') }}" @if(request()->routeIs('crm.operations.*')) aria-current="page" @endif class="block px-3 py-2 rounded-md {{ request()->routeIs('crm.operations.*') ? 'bg-emerald-800 text-white font-medium' : 'text-emerald-100 hover:bg-emerald-900' }}">Operations Centre</a>
                @endif
            </nav>
            <div class="p-4 border-t border-emerald-900 text-xs">
                <div class="font-medium text-white truncate">{{ auth()->user()->name }}</div>
                <div class="text-emerald-300 uppercase tracking-wide mt-0.5">{{ auth()->user()->role }} · Team {{ auth()->user()->team_id }}</div>
                <a href="{{ route('crm.profile.show') }}" class="block mt-2 text-emerald-200 hover:text-white underline">Account & Password</a>
                <form method="post" action="{{ route('logout') }}" class="mt-2">
                    @csrf
                    <button type="submit" class="w-full text-left px-3 py-1.5 rounded bg-emerald-900 hover:bg-emerald-800 text-emerald-100 cursor-pointer">Sign Out</button>
                </form>
            </div>
        </aside>
    @endauth

        <main id="main-content" class="flex-1 min-w-0 p-4 sm:p-6 lg:p-8 {{ auth()->check() ? '' : 'w-full' }}">
            @if(session('success'))
                <div role="status" class="mb-5 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div role="alert" class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">{{ session('error') }}</div>
            @endif
            @if($errors->any())
                <div role="alert" class="mb-5 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
                    <ul class="list-disc pl-5 space-y-1">
                        @foreach($errors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    @auth
    </div>
    @endauth

    <div id="crmConfirmModal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-900/60 p-4" role="dialog" aria-modal="true" aria-labelledby="crmConfirmTitle">
        <div class="w-full max-w-sm rounded-xl bg-white border border-slate-200 shadow-xl p-5">
            <h2 id="crmConfirmTitle" class="text-base font-semibold text-slate-900">Confirm Action</h2>
            <p id="crmConfirmMessage" class="mt-2 text-sm text-slate-600"></p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" id="crmConfirmCancel" class="rounded-md border border-slate-300 bg-white px-3.5 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">Cancel</button>
                <button type="button" id="crmConfirmOk" class="rounded-md bg-red-700 hover:bg-red-800 px-3.5 py-1.5 text-sm font-medium text-white cursor-pointer">Confirm</button>
            </div>
        </div>
    </div>
</body>
</html>
