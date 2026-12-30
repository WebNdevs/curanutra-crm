<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'CuraNutra CRM' }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-emerald-50 text-slate-900 min-h-screen lg:flex overflow-x-clip antialiased">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-[60] focus:rounded focus:bg-emerald-900 focus:px-3 focus:py-2 focus:text-sm focus:text-white">Skip to main content</a>

    @auth
    @php
        $initials = collect(explode(' ', trim((string) auth()->user()->name)))
            ->filter()
            ->take(2)
            ->map(fn (string $part) => strtoupper(mb_substr($part, 0, 1)))
            ->implode('') ?: 'CN';
    @endphp
    <div class="flex flex-col lg:flex-row min-h-screen w-full min-w-0">
        <header class="lg:hidden sticky top-0 z-30 flex items-center justify-between bg-emerald-950 text-white px-4 py-3 border-b border-emerald-900 shadow-sm">
            <button type="button" id="sidebarToggleBtn" aria-expanded="false" aria-controls="crmSidebar" aria-label="Open navigation menu" class="inline-flex items-center justify-center rounded-lg p-2 text-emerald-100 hover:bg-emerald-900 cursor-pointer">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                </svg>
            </button>
            <div class="flex items-center gap-2">
                <span class="inline-flex h-6 w-6 items-center justify-center rounded-md bg-emerald-800 border border-emerald-400/50 text-[11px] font-bold text-emerald-200">CN</span>
                <span class="font-semibold tracking-tight text-sm">CuraNutra CRM</span>
            </div>
            <span class="text-[11px] uppercase tracking-wide px-2 py-0.5 rounded-full bg-emerald-900 text-emerald-200 border border-emerald-700">{{ auth()->user()->role }}</span>
        </header>

        <div id="crmSidebarBackdrop" class="fixed inset-0 bg-slate-900/50 backdrop-blur-xs z-40 hidden lg:hidden" aria-hidden="true"></div>

        <aside id="crmSidebar" aria-label="Primary navigation" class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full lg:translate-x-0 lg:sticky lg:top-0 lg:h-screen bg-gradient-to-b from-emerald-950 via-emerald-950 to-[#122911] text-emerald-50 flex flex-col shrink-0 transition-transform duration-200 ease-out shadow-xl lg:shadow-none border-r border-emerald-900/80">
            <div class="px-5 py-4 border-b border-emerald-900/80 flex items-center justify-between">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="h-9 w-9 rounded-xl bg-gradient-to-br from-emerald-500 to-emerald-800 ring-1 ring-emerald-400/50 flex items-center justify-center text-white font-bold text-sm shrink-0 shadow-sm">
                        <svg class="h-5 w-5 text-emerald-50" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21c4.5-3.2 7-7.1 7-11.5C19 5.9 15.9 3 12 3S5 5.9 5 9.5C5 13.9 7.5 17.8 12 21z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 7v8m0-4l3-2m-3 3l-3-2" />
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <div class="text-base font-semibold tracking-tight text-white truncate">CuraNutra CRM</div>
                        <div class="text-[11px] text-emerald-300/90 mt-0.5 truncate">Private Automation Platform</div>
                    </div>
                </div>
                <button type="button" id="sidebarCloseBtn" aria-label="Close navigation menu" class="lg:hidden rounded-lg p-1.5 text-emerald-200 hover:bg-emerald-900 cursor-pointer">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <nav class="flex-1 px-3 py-3 space-y-0.5 text-sm overflow-y-auto">
                <div class="px-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-emerald-300/70">Workspace</div>
                <a href="{{ route('crm.overview') }}" @if(request()->routeIs('crm.overview')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.overview') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                    <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.overview') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
                    <span>Overview</span>
                </a>
                <a href="{{ route('crm.leads.index') }}" @if(request()->routeIs('crm.leads.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.leads.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                    <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.leads.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span>Lead Inbox</span>
                </a>
                <a href="{{ route('crm.conversations.index') }}" @if(request()->routeIs('crm.conversations.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.conversations.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                    <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.conversations.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    <span>Conversations</span>
                </a>

                @if(auth()->user()->isSupervisorOrAdmin())
                    <div class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-emerald-300/70">Management</div>
                    <a href="{{ route('crm.team.index') }}" @if(request()->routeIs('crm.team.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.team.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.team.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                        <span>Team & Routing</span>
                    </a>
                    <a href="{{ route('crm.rules.index') }}" @if(request()->routeIs('crm.rules.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.rules.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.rules.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Follow-up Rules</span>
                    </a>
                    <a href="{{ route('crm.knowledge.index') }}" @if(request()->routeIs('crm.knowledge.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.knowledge.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.knowledge.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
                        <span>Knowledge Base</span>
                    </a>
                @endif

                @if(auth()->user()->hasRole('admin', 'supervisor', 'analyst'))
                    <div class="px-3 pt-3 pb-1 text-[10px] font-semibold uppercase tracking-wider text-emerald-300/70">System</div>
                @endif

                @if(auth()->user()->hasRole('admin'))
                    <a href="{{ route('crm.settings.index') }}" @if(request()->routeIs('crm.settings.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.settings.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.settings.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><circle cx="12" cy="12" r="3"/></svg>
                        <span>Channel Settings & API</span>
                    </a>
                @endif

                @if(auth()->user()->hasRole('admin', 'supervisor', 'analyst'))
                    <a href="{{ route('crm.operations.index') }}" @if(request()->routeIs('crm.operations.*')) aria-current="page" @endif class="flex items-center gap-2.5 px-3 py-1.5 rounded-lg transition-colors {{ request()->routeIs('crm.operations.*') ? 'bg-emerald-800 text-white font-medium border-l-2 border-emerald-400 shadow-sm' : 'text-emerald-100/90 hover:bg-emerald-900/70 hover:text-white' }}">
                        <svg class="h-4 w-4 shrink-0 {{ request()->routeIs('crm.operations.*') ? 'text-emerald-300' : 'text-emerald-300/75' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                        <span>Operations Centre</span>
                    </a>
                @endif
            </nav>

            <div class="p-3.5 border-t border-emerald-900/80 bg-[#142D13]/60 text-xs">
                <div class="flex items-center gap-2.5">
                    <span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-emerald-800 ring-1 ring-emerald-400/50 text-xs font-semibold text-emerald-100 shrink-0">{{ $initials }}</span>
                    <div class="min-w-0">
                        <div class="font-medium text-white truncate">{{ auth()->user()->name }}</div>
                        <div class="text-emerald-300 uppercase tracking-wide text-[10px] mt-0.5">{{ auth()->user()->role }} · Team {{ auth()->user()->team_id }}</div>
                    </div>
                </div>
                <a href="{{ route('crm.profile.show') }}" class="inline-block mt-3 text-emerald-200 hover:text-white underline underline-offset-2">Account & Password</a>
                <form method="post" action="{{ route('logout') }}" class="mt-2">
                    @csrf
                    <button type="submit" class="w-full flex items-center justify-between px-3 py-1.5 rounded-lg bg-emerald-900/90 hover:bg-emerald-800 text-emerald-100 transition-colors cursor-pointer">
                        <span>Sign Out</span>
                        <svg class="h-3.5 w-3.5 text-emerald-300" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                    </button>
                </form>
            </div>
        </aside>
    @endauth

        <main id="main-content" class="flex-1 min-w-0 flex flex-col {{ auth()->check() ? '' : 'w-full' }}">
            @auth
            <div class="hidden lg:flex sticky top-0 z-30 items-center justify-between gap-4 bg-white/90 backdrop-blur-md border-b border-emerald-200/90 px-6 lg:px-8 py-3 shadow-2xs">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="h-2 w-2 rounded-full bg-emerald-500 shrink-0"></span>
                    <span class="text-sm font-semibold text-emerald-950 truncate">{{ explode(' — ', $title ?? 'CuraNutra CRM')[0] }}</span>
                    <span class="text-xs text-slate-400">·</span>
                    <span class="text-xs text-slate-500 truncate">CuraNutra Operations</span>
                </div>
                <div class="flex items-center gap-3 shrink-0 text-xs">
                    <a href="{{ route('crm.leads.index') }}" class="rounded-lg border border-emerald-200 bg-emerald-50/70 px-2.5 py-1 font-medium text-emerald-950 hover:bg-emerald-100 transition-colors">Lead Inbox</a>
                    <a href="{{ route('crm.conversations.index') }}" class="rounded-lg bg-emerald-800 hover:bg-emerald-900 px-2.5 py-1 font-medium text-white transition-colors">Conversations</a>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100/80 border border-emerald-200 px-2.5 py-1 font-medium text-emerald-950">
                        <span class="h-5 w-5 rounded-full bg-emerald-800 text-white text-[10px] font-bold inline-flex items-center justify-center">{{ $initials }}</span>
                        <span>{{ auth()->user()->name }}</span>
                    </span>
                </div>
            </div>
            @endauth
            <div class="flex-1 min-w-0 p-4 sm:p-6 lg:p-7">
                @if(session('success'))
                    <div role="status" class="mb-5 rounded-xl border border-emerald-200 bg-white/95 px-4 py-3 text-sm text-emerald-950 shadow-sm flex items-center gap-2.5">
                        <span class="inline-block h-2 w-2 rounded-full bg-emerald-500 shrink-0"></span>
                        <span>{{ session('success') }}</span>
                    </div>
                @endif
                @if(session('error'))
                    <div role="alert" class="mb-5 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 shadow-sm">{{ session('error') }}</div>
                @endif
                @if($errors->any())
                    <div role="alert" class="mb-5 rounded-xl border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 shadow-sm">
                        <ul class="list-disc pl-5 space-y-1">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @yield('content')
            </div>
        </main>
    @auth
    </div>
    @endauth

    <div id="crmConfirmModal" class="fixed inset-0 z-[70] hidden items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4" role="dialog" aria-modal="true" aria-labelledby="crmConfirmTitle">
        <div class="w-full max-w-sm rounded-2xl bg-white border border-emerald-200 shadow-xl p-5">
            <h2 id="crmConfirmTitle" class="text-base font-semibold text-emerald-950">Confirm Action</h2>
            <p id="crmConfirmMessage" class="mt-2 text-sm text-slate-600"></p>
            <div class="mt-5 flex justify-end gap-2">
                <button type="button" id="crmConfirmCancel" class="rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-sm font-medium text-slate-700 hover:bg-slate-50 cursor-pointer">Cancel</button>
                <button type="button" id="crmConfirmOk" class="rounded-lg bg-red-700 hover:bg-red-800 px-3.5 py-1.5 text-sm font-medium text-white cursor-pointer">Confirm</button>
            </div>
        </div>
    </div>
</body>
</html>
