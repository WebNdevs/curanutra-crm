@extends('layouts.app', ['title' => 'Knowledge Base — CuraNutra CRM'])

@section('content')
<h1 class="text-2xl font-semibold text-slate-900 mb-6">Approved Knowledge Base</h1>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <h2 class="text-base font-semibold mb-3">Add Approved Knowledge Draft</h2>
        <form method="post" action="{{ route('crm.knowledge.store') }}" class="space-y-3 text-sm">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <input type="text" name="kb_code" value="{{ old('kb_code') }}" placeholder="Code (e.g. KB-VIKALP-USAGE-HI)" required class="rounded border border-slate-300 px-3 py-1.5">
                <select name="product_id" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="">General / All Products</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}" @selected(old('product_id') == $p->id)>{{ $p->product_name }}</option>
                    @endforeach
                </select>
                <select name="category" class="rounded border border-slate-300 px-3 py-1.5">
                    @foreach(['faq', 'product', 'shipping', 'refund', 'company', 'policy'] as $cat)
                        <option value="{{ $cat }}" @selected(old('category', 'faq') === $cat)>{{ $cat }}</option>
                    @endforeach
                </select>
                <select name="language" class="rounded border border-slate-300 px-3 py-1.5">
                    <option value="hi" @selected(old('language', 'hi') === 'hi')>Hindi</option>
                    <option value="hinglish" @selected(old('language') === 'hinglish')>Hinglish</option>
                    <option value="en" @selected(old('language') === 'en')>English</option>
                </select>
            </div>
            <input type="text" name="source_reference" value="{{ old('source_reference') }}" placeholder="Source label / page URL" class="w-full rounded border border-slate-300 px-3 py-1.5">
            <input type="text" name="question" value="{{ old('question') }}" placeholder="Customer Question..." required class="w-full rounded border border-slate-300 px-3 py-1.5">
            <textarea name="approved_answer" rows="3" placeholder="Approved non-medical customer-safe answer..." required class="w-full rounded border border-slate-300 p-2.5">{{ old('approved_answer') }}</textarea>
            <input type="text" name="retrieval_tags" value="{{ old('retrieval_tags') }}" placeholder="Tags (comma separated)" class="w-full rounded border border-slate-300 px-3 py-1.5">
            <button type="submit" class="rounded bg-emerald-800 text-white px-4 py-1.5 font-medium cursor-pointer">Save as Draft</button>
        </form>
    </div>

    <div class="bg-white rounded-lg border border-slate-200 p-5">
        <div class="flex items-center justify-between mb-3">
            <h2 class="text-base font-semibold">WooCommerce Product Mapping</h2>
            <form method="post" action="{{ route('crm.knowledge.products.sync') }}">
                @csrf
                <button type="submit" class="rounded bg-slate-800 hover:bg-slate-900 text-white px-3 py-1 text-xs font-medium cursor-pointer">Sync from WooCommerce</button>
            </form>
        </div>
        <form method="post" action="{{ route('crm.knowledge.products.store') }}" class="flex flex-wrap gap-2 mb-4 text-sm">
            @csrf
            <input type="text" name="product_name" value="{{ old('product_name') }}" placeholder="Product Name (e.g. CuraNutra Vikalp 25 Sachets)" required class="rounded border border-slate-300 px-3 py-1.5 flex-1">
            <input type="number" name="wc_product_id" value="{{ old('wc_product_id') }}" placeholder="WC ID" class="rounded border border-slate-300 px-3 py-1.5 w-24">
            <input type="text" name="sku" value="{{ old('sku') }}" placeholder="SKU" class="rounded border border-slate-300 px-3 py-1.5 w-28">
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

<div class="bg-white rounded-lg border border-slate-200 overflow-x-auto">
    <div class="px-5 py-3 border-b font-semibold text-sm">Knowledge Corpus</div>
    <table class="w-full text-sm">
        <thead class="bg-slate-50 border-b text-left text-slate-600"><tr><th class="p-3">Code</th><th class="p-3">Lang / Cat</th><th class="p-3">Q & Approved Answer</th><th class="p-3">Status</th><th class="p-3">Workflow</th></tr></thead>
        <tbody>
            @forelse($items as $item)
                <tr class="border-b last:border-0">
                    <td class="p-3 font-mono text-xs">{{ $item->kb_code }}<br>v{{ $item->version }}</td>
                    <td class="p-3">{{ $item->language }} · {{ $item->category }}</td>
                    <td class="p-3"><div class="font-medium">{{ $item->question }}</div><div class="text-slate-600 text-xs mt-1">{{ $item->approved_answer }}</div></td>
                    <td class="p-3"><span class="px-2 py-0.5 rounded text-xs font-semibold uppercase bg-slate-100">{{ $item->status }}</span></td>
                    <td class="p-3">
                        <form method="post" action="{{ route('crm.knowledge.status', $item->id) }}" class="flex gap-1.5">
                            @csrf
                            <select name="status" class="rounded border border-slate-300 px-2 py-1 text-xs">
                                @foreach(['draft','review','published','retired'] as $st)
                                    <option value="{{ $st }}" @selected($item->status === $st)>{{ $st }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="rounded border border-slate-300 px-2.5 py-1 text-xs cursor-pointer">Apply</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-5 text-center text-slate-500">No knowledge items yet.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
