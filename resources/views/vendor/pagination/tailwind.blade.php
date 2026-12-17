@if ($paginator->hasPages())
    <nav role="navigation" aria-label="{{ __('Pagination Navigation') }}" class="flex flex-wrap items-center justify-between gap-3">
        <div class="text-sm text-slate-600">
            Showing
            @if ($paginator->firstItem())
                <span class="font-medium text-slate-900">{{ $paginator->firstItem() }}</span>
                to
                <span class="font-medium text-slate-900">{{ $paginator->lastItem() }}</span>
            @else
                {{ $paginator->count() }}
            @endif
            of
            <span class="font-medium text-slate-900">{{ $paginator->total() }}</span>
            results
        </div>

        <div class="inline-flex flex-wrap items-center gap-1">
            @if ($paginator->onFirstPage())
                <span class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-400 bg-white border border-slate-200 rounded-md cursor-not-allowed">Previous</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-md hover:bg-slate-50">Previous</a>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <span class="inline-flex items-center px-2.5 py-1.5 text-xs font-medium text-slate-500">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page" class="inline-flex items-center px-3 py-1.5 text-xs font-semibold text-white bg-emerald-800 border border-emerald-800 rounded-md">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}" class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-md hover:bg-slate-50" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-700 bg-white border border-slate-300 rounded-md hover:bg-slate-50">Next</a>
            @else
                <span class="inline-flex items-center px-3 py-1.5 text-xs font-medium text-slate-400 bg-white border border-slate-200 rounded-md cursor-not-allowed">Next</span>
            @endif
        </div>
    </nav>
@endif
