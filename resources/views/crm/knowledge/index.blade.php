@extends('layouts.app', ['title' => 'Knowledge Base — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Approved Knowledge Base</h1>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5 min-w-0">
        <h2 class="text-base font-semibold mb-3">Add Approved Knowledge Draft</h2>
        @php $createOld = empty($editingItem); @endphp
        <form method="post" action="{{ route('crm.knowledge.store') }}" class="space-y-3 text-sm">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                <input type="text" name="kb_code" value="{{ $createOld ? old('kb_code') : '' }}" aria-label="Knowledge code" placeholder="Code (e.g. KB-VIKALP-USAGE-HI)" required class="rounded border border-slate-300 px-3 py-1.5">
                <select name="product_id" aria-label="Product" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="">General / All Products</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}" @selected($createOld && old('product_id') == $p->id)>{{ $p->product_name }}</option>
                    @endforeach
                </select>
                <select name="category" aria-label="Category" class="rounded border border-slate-300 px-3 py-1.5">
                    @foreach(['faq', 'product', 'shipping', 'refund', 'company', 'policy'] as $cat)
                        <option value="{{ $cat }}" @selected(($createOld ? old('category', 'faq') : 'faq') === $cat)>{{ ucfirst($cat) }}</option>
                    @endforeach
                </select>
                <select name="language" aria-label="Language" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="hi" @selected(($createOld ? old('language', 'hi') : 'hi') === 'hi')>Hindi</option>
                    <option value="hinglish" @selected(($createOld ? old('language') : '') === 'hinglish')>Hinglish</option>
                    <option value="en" @selected(($createOld ? old('language') : '') === 'en')>English</option>
                </select>
            </div>
            <input type="text" name="source_reference" value="{{ $createOld ? old('source_reference') : '' }}" aria-label="Source URL" placeholder="Source label / page URL" class="w-full rounded border border-slate-300 px-3 py-1.5">
            <input type="text" name="question" value="{{ $createOld ? old('question') : '' }}" aria-label="Customer question" placeholder="Customer Question..." required class="w-full rounded border border-slate-300 px-3 py-1.5">
            <textarea name="approved_answer" rows="3" aria-label="Approved answer" placeholder="Approved non-medical customer-safe answer..." required class="w-full rounded border border-slate-300 p-2.5">{{ $createOld ? old('approved_answer') : '' }}</textarea>
            <input type="text" name="retrieval_tags" value="{{ $createOld ? old('retrieval_tags') : '' }}" aria-label="Tags" placeholder="Tags (comma separated)" class="w-full rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-1.5 font-medium cursor-pointer">Save as Draft</button>
        </form>
    </div>

    <div class="bg-white rounded-lg border border-slate-200 p-5 min-w-0 overflow-x-auto">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-base font-semibold">WooCommerce Product Mapping</h2>
            <form method="post" action="{{ route('crm.knowledge.products.sync') }}">
                @csrf
                <button type="submit" class="rounded bg-slate-800 hover:bg-slate-900 text-white px-3 py-1 text-xs font-medium cursor-pointer">Sync from WooCommerce</button>
            </form>
        </div>
        <form method="post" action="{{ route('crm.knowledge.products.store') }}" class="flex flex-wrap gap-2 mb-4 text-sm">
            @csrf
            <input type="text" name="product_name" value="{{ old('product_name') }}" aria-label="Product name" placeholder="Product Name (e.g. CuraNutra Vikalp 25 Sachets)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1 min-w-44">
            <input type="number" name="wc_product_id" value="{{ old('wc_product_id') }}" aria-label="WooCommerce Product ID" placeholder="WC ID" class="rounded border border-slate-300 px-3 py-1.5 w-24">
            <input type="text" name="sku" value="{{ old('sku') }}" aria-label="SKU" placeholder="SKU" class="rounded border border-slate-300 px-3 py-1.5 w-28">
            <button type="submit" class="rounded border border-slate-300 bg-white px-3 py-1.5 hover:bg-slate-50 cursor-pointer">Add Product</button>
        </form>
        <table class="w-full text-sm">
            <thead class="bg-slate-50 border-b text-left text-slate-600"><tr><th class="p-2">Name</th><th class="p-2">WC ID</th><th class="p-2">SKU</th></tr></thead>
            <tbody>
                @forelse($products as $p)
                    <tr class="border-b last:border-0"><td class="p-2">{{ $p->product_name }}</td><td class="p-2">{{ $p->wc_product_id ?: '—' }}</td><td class="p-2 font-mono text-xs">{{ $p->sku ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="3" class="p-4 text-slate-500">No products added yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

@if(!empty($editingItem))
<div class="bg-white rounded-lg border-2 border-emerald-500 p-5 mb-6">
    <div class="flex items-center justify-between mb-3">
        <h2 class="text-base font-semibold text-emerald-900">Edit Knowledge Item: {{ $editingItem->kb_code }} (v{{ $editingItem->version }})</h2>
        <a href="{{ route('crm.knowledge.index') }}" class="rounded border border-slate-300 px-3 py-1 text-xs hover:bg-slate-50">Cancel</a>
    </div>
    <form method="post" action="{{ route('crm.knowledge.update', $editingItem->id) }}" class="space-y-3 text-sm">
        @csrf
        @method('PUT')
        <div class="grid grid-cols-1 md:grid-cols-5 gap-2">
            <input type="text" name="kb_code" value="{{ old('kb_code', $editingItem->kb_code) }}" required class="rounded border border-slate-300 px-3 py-1.5">
            <select name="product_id" class="rounded border border-slate-300 px-3 py-1.5">
                <option value="">General / All Products</option>
                @foreach($products as $p)
                    <option value="{{ $p->id }}" @selected(old('product_id', $editingItem->product_id) == $p->id)>{{ $p->product_name }}</option>
                @endforeach
            </select>
            <select name="category" class="rounded border border-slate-300 px-3 py-1.5">
                @foreach(['faq', 'product', 'shipping', 'refund', 'company', 'policy'] as $cat)
                    <option value="{{ $cat }}" @selected(old('category', $editingItem->category) === $cat)>{{ $cat }}</option>
                @endforeach
            </select>
            <select name="language" class="rounded border border-slate-300 px-3 py-1.5">
                <option value="hi" @selected(old('language', $editingItem->language) === 'hi')>Hindi</option>
                <option value="hinglish" @selected(old('language', $editingItem->language) === 'hinglish')>Hinglish</option>
                <option value="en" @selected(old('language', $editingItem->language) === 'en')>English</option>
            </select>
            <select name="status" class="rounded border border-slate-300 px-3 py-1.5">
                @foreach(['draft','review','published','retired'] as $st)
                    <option value="{{ $st }}" @selected(old('status', $editingItem->status) === $st)>{{ $st }}</option>
                @endforeach
            </select>
        </div>
        <input type="text" name="source_reference" value="{{ old('source_reference', $editingItem->source_reference) }}" placeholder="Source label / page URL" class="w-full rounded border border-slate-300 px-3 py-1.5">
        <input type="text" name="question" value="{{ old('question', $editingItem->question) }}" placeholder="Customer Question..." required class="w-full rounded border border-slate-300 px-3 py-1.5">
        <textarea name="approved_answer" rows="4" placeholder="Approved non-medical customer-safe answer..." required class="w-full rounded border border-slate-300 p-2.5">{{ old('approved_answer', $editingItem->approved_answer) }}</textarea>
        <input type="text" name="retrieval_tags" value="{{ old('retrieval_tags', $editingItem->retrieval_tags) }}" placeholder="Tags (comma separated)" class="w-full rounded border border-slate-300 px-3 py-1.5">
        <div class="flex items-center gap-2">
            <button type="submit" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-4 py-1.5 font-medium cursor-pointer">Update Knowledge Item</button>
            <a href="{{ route('crm.knowledge.index') }}" class="rounded border border-slate-300 px-4 py-1.5 text-slate-700 hover:bg-slate-50">Cancel</a>
        </div>
    </form>
</div>
@endif

    <div class="bg-white rounded-xl border border-emerald-200 overflow-hidden">
        <div class="px-5 py-3 border-b border-emerald-100 bg-[#F7FCEE] flex flex-wrap items-center justify-between gap-3">
            <div class="font-semibold text-sm text-emerald-950">Knowledge Corpus ({{ $items->count() }})</div>
            <form id="kbBulkForm" method="post" action="{{ route('crm.knowledge.bulk') }}" class="flex flex-wrap items-center gap-2 text-xs">
                @csrf
                <span id="kbSelectedCount" class="text-slate-500">0 selected</span>
                <select name="bulk_action" required class="rounded border border-slate-300 px-2.5 py-1.5 bg-white">
                    <option value="published">Set Published</option>
                    <option value="draft">Set Draft</option>
                    <option value="review">Set Review</option>
                    <option value="retired">Set Retired</option>
                    <option value="delete">Delete Selected</option>
                </select>
                <button type="submit" class="rounded bg-emerald-800 hover:bg-emerald-900 text-white px-3 py-1.5 font-medium cursor-pointer">Apply Selected</button>
            </form>
        </div>
        <table class="w-full text-sm responsive-stack-table">
            <thead class="border-b text-left">
                <tr>
                    <th class="p-3 w-10"><input type="checkbox" id="kbSelectAll" title="Select all" class="rounded border-slate-300 cursor-pointer"></th>
                    <th class="p-3">Code</th>
                    <th class="p-3">Lang / Cat</th>
                    <th class="p-3">Q & Approved Answer</th>
                    <th class="p-3">Status</th>
                    <th class="p-3">Workflow & Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    <tr class="border-b last:border-0 {{ !empty($editingItem) && $editingItem->id === $item->id ? 'bg-emerald-50' : '' }}">
                        <td class="p-3 align-top" data-label="Select">
                            <input type="checkbox" name="ids[]" value="{{ $item->id }}" form="kbBulkForm" class="kb-row-checkbox rounded border-slate-300 cursor-pointer">
                        </td>
                        <td class="p-3 font-mono text-xs align-top" data-label="Code">{{ $item->kb_code }}<br>v{{ $item->version }}</td>
                        <td class="p-3 align-top whitespace-nowrap" data-label="Language / Category">{{ $item->language }} · {{ $item->category }}</td>
                        <td class="p-3 align-top" data-label="Question & Answer" data-stack="true"><div class="font-medium">{{ $item->question }}</div><div class="text-slate-600 text-xs mt-1">{{ $item->approved_answer }}</div></td>
                        <td class="p-3 align-top" data-label="Status"><span class="px-2 py-0.5 rounded text-xs font-semibold uppercase {{ $item->status === 'published' ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-100 text-slate-700' }}">{{ $item->status }}</span></td>
                        <td class="p-3 align-top" data-label="Actions">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <form method="post" action="{{ route('crm.knowledge.status', $item->id) }}" class="flex flex-wrap gap-1.5">
                                    @csrf
                                    <select name="status" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                        @foreach(['draft','review','published','retired'] as $st)
                                            <option value="{{ $st }}" @selected($item->status === $st)>{{ $st }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs hover:bg-slate-50 cursor-pointer">Apply</button>
                                </form>
                                <a href="{{ route('crm.knowledge.index', ['edit_id' => $item->id]) }}" class="rounded border border-slate-300 bg-white px-2.5 py-1 text-xs hover:bg-slate-50">Edit</a>
                                <form method="post" action="{{ route('crm.knowledge.destroy', $item->id) }}" data-confirm="Delete {{ $item->kb_code }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="rounded border border-red-300 bg-white text-red-700 px-2.5 py-1 text-xs hover:bg-red-50 cursor-pointer">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-slate-500">No knowledge items yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
