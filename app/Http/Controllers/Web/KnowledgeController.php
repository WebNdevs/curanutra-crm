<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeItem;
use App\Models\Product;
use App\Services\AuditService;
use App\Services\WooCommerceService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class KnowledgeController extends Controller
{
    public function index(Request $request): View
    {
        $items = KnowledgeItem::query()->with('product')->latest('id')->get();
        $products = Product::query()->orderBy('product_name')->get();
        $editId = (int) $request->query('edit_id', 0);
        $editingItem = $editId > 0 ? KnowledgeItem::query()->find($editId) : null;

        return view('crm.knowledge.index', compact('items', 'products', 'editingItem'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kb_code' => 'required|string|max:64',
            'product_id' => 'nullable|integer|exists:cn_products,id',
            'category' => 'required|in:faq,product,shipping,refund,company,policy',
            'language' => 'required|in:hi,en,hinglish',
            'question' => 'required|string|max:2000',
            'approved_answer' => 'required|string|max:8000',
            'source_reference' => 'nullable|string|max:255',
            'retrieval_tags' => 'nullable|string|max:500',
        ]);

        $kbCode = strtoupper((string) preg_replace('/[^A-Za-z0-9\-_]/', '', $data['kb_code']));
        if ($kbCode === '') {
            return back()->withInput()->with('error', 'Knowledge code must contain letters or numbers.');
        }

        if (KnowledgeItem::query()->where('kb_code', $kbCode)->where('version', 1)->exists()) {
            return back()->withInput()->with('error', "Knowledge code \"{$kbCode}\" already exists. Please use a unique code (e.g. {$kbCode}-V2).");
        }

        try {
            $item = KnowledgeItem::query()->create([
                'kb_code' => $kbCode,
                'product_id' => !empty($data['product_id']) ? (int) $data['product_id'] : null,
                'category' => $data['category'],
                'language' => $data['language'],
                'question' => $data['question'],
                'approved_answer' => $data['approved_answer'],
                'source_reference' => $data['source_reference'] ?? null,
                'retrieval_tags' => $data['retrieval_tags'] ?? null,
                'version' => 1,
                'status' => 'draft',
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('error', "Knowledge code \"{$kbCode}\" already exists. Please use a unique code.");
        }

        $this->bumpKbCache();
        AuditService::log('user', $request->user()->id, 'kb.created', 'knowledge_item', $item->id);

        return back()->with('success', 'Knowledge draft saved.');
    }

    public function updateStatus(Request $request, int $id): RedirectResponse
    {
        $item = KnowledgeItem::query()->findOrFail($id);
        $data = $request->validate([
            'status' => 'required|in:draft,review,published,retired',
        ]);

        $item->status = $data['status'];
        if ($data['status'] === 'published') {
            $item->approved_by = $request->user()->id;
            $item->approved_at = now();
        }
        $item->save();

        $this->bumpKbCache();
        AuditService::log('user', $request->user()->id, 'kb.status_changed', 'knowledge_item', $item->id, [
            'status' => $data['status'],
        ]);

        return back()->with('success', 'Knowledge item status updated.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $item = KnowledgeItem::query()->findOrFail($id);
        $data = $request->validate([
            'kb_code' => 'required|string|max:64',
            'product_id' => 'nullable|integer|exists:cn_products,id',
            'category' => 'required|in:faq,product,shipping,refund,company,policy',
            'language' => 'required|in:hi,en,hinglish',
            'status' => 'required|in:draft,review,published,retired',
            'question' => 'required|string|max:2000',
            'approved_answer' => 'required|string|max:8000',
            'source_reference' => 'nullable|string|max:255',
            'retrieval_tags' => 'nullable|string|max:500',
        ]);

        $kbCode = strtoupper((string) preg_replace('/[^A-Za-z0-9\-_]/', '', $data['kb_code']));
        if ($kbCode === '') {
            return back()->withInput()->with('error', 'Knowledge code must contain letters or numbers.');
        }

        $exists = KnowledgeItem::query()
            ->where('kb_code', $kbCode)
            ->where('version', $item->version)
            ->where('id', '!=', $item->id)
            ->exists();
        if ($exists) {
            return back()->withInput()->with('error', "Knowledge code \"{$kbCode}\" already exists on another item.");
        }

        $wasPublished = $item->status === 'published';
        try {
            $item->update([
                'kb_code' => $kbCode,
                'product_id' => !empty($data['product_id']) ? (int) $data['product_id'] : null,
                'category' => $data['category'],
                'language' => $data['language'],
                'status' => $data['status'],
                'question' => $data['question'],
                'approved_answer' => $data['approved_answer'],
                'source_reference' => $data['source_reference'] ?? null,
                'retrieval_tags' => $data['retrieval_tags'] ?? null,
                'approved_by' => $data['status'] === 'published' ? ($item->approved_by ?: $request->user()->id) : $item->approved_by,
                'approved_at' => $data['status'] === 'published' ? ($wasPublished ? $item->approved_at : now()) : $item->approved_at,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('error', "Knowledge code \"{$kbCode}\" already exists on another item.");
        }

        $this->bumpKbCache();
        AuditService::log('user', $request->user()->id, 'kb.updated', 'knowledge_item', $item->id, [
            'kb_code' => $kbCode,
            'status' => $data['status'],
        ]);

        return redirect()->route('crm.knowledge.index')->with('success', "Knowledge item {$kbCode} updated.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $item = KnowledgeItem::query()->findOrFail($id);
        $code = $item->kb_code;
        $item->delete();

        $this->bumpKbCache();
        AuditService::log('user', $request->user()->id, 'kb.deleted', 'knowledge_item', $id, [
            'kb_code' => $code,
        ]);

        return redirect()->route('crm.knowledge.index')->with('success', "Knowledge item {$code} deleted.");
    }

    public function bulkAction(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:cn_knowledge_items,id',
            'bulk_action' => 'required|in:published,draft,review,retired,delete',
        ]);

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $action = $data['bulk_action'];

        if ($action === 'delete') {
            $deleted = KnowledgeItem::query()->whereIn('id', $ids)->delete();
            $this->bumpKbCache();
            AuditService::log('user', $request->user()->id, 'kb.bulk_deleted', 'knowledge_item', null, [
                'count' => $deleted,
                'ids' => $ids,
            ]);

            return redirect()->route('crm.knowledge.index')->with('success', "{$deleted} knowledge item(s) deleted.");
        }

        $payload = ['status' => $action, 'updated_at' => now()];
        if ($action === 'published') {
            $payload['approved_by'] = $request->user()->id;
            $payload['approved_at'] = now();
        }

        $updated = KnowledgeItem::query()->whereIn('id', $ids)->update($payload);
        $this->bumpKbCache();
        AuditService::log('user', $request->user()->id, 'kb.bulk_status_changed', 'knowledge_item', null, [
            'status' => $action,
            'count' => $updated,
            'ids' => $ids,
        ]);

        return redirect()->route('crm.knowledge.index')->with('success', "{$updated} knowledge item(s) updated to {$action}.");
    }

    private function bumpKbCache(): void
    {
        Cache::put('cn_kb_cache_ver', ((int) Cache::get('cn_kb_cache_ver', 1)) + 1, 86400);
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_name' => 'required|string|max:190',
            'wc_product_id' => 'nullable|integer|min:1',
            'sku' => 'nullable|string|max:100',
        ]);

        if (!empty($data['wc_product_id']) && Product::query()->where('wc_product_id', (int) $data['wc_product_id'])->where('wc_variation_id', 0)->exists()) {
            return back()->withInput()->with('error', "WooCommerce product ID {$data['wc_product_id']} is already mapped.");
        }

        try {
            $product = Product::query()->create([
                'product_name' => $data['product_name'],
                'wc_product_id' => $data['wc_product_id'] ?? null,
                'wc_variation_id' => 0,
                'sku' => $data['sku'] ?? null,
                'active' => true,
                'synced_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('error', 'This product is already mapped to CRM.');
        }

        AuditService::log('user', $request->user()->id, 'product.created', 'product', $product->id);

        return back()->with('success', 'Product mapped to CRM.');
    }

    public function syncWooCommerce(Request $request, WooCommerceService $wcService): RedirectResponse
    {
        $res = $wcService->syncProducts();
        if (!$res['ok']) {
            return back()->with('error', $res['error'] ?? 'Sync failed.');
        }

        AuditService::log('user', $request->user()->id, 'products.synced_woocommerce', 'product', null, [
            'synced' => $res['synced'],
        ]);

        return back()->with('success', "Synced {$res['synced']} products from WooCommerce.");
    }
}
