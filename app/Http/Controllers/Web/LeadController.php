<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Consent;
use App\Models\Lead;
use App\Models\Note;
use App\Models\User;
use App\Services\AssignmentService;
use App\Services\AuditService;
use App\Services\ConversationService;
use App\Services\LeadService;
use App\Services\WooCommerceService;
use App\Support\DisplayTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = $this->applyIndexFilters(
            LeadService::applyScope(Lead::query()->with(['contact', 'owner']), $user)->latest('id'),
            $request
        );

        $leads = $query->paginate(25)->withQueryString();

        return view('crm.leads.index', compact('leads'));
    }

    private function applyIndexFilters(Builder $query, Request $request): Builder
    {
        if ($status = $request->query('status')) {
            if (in_array($status, LeadService::VALID_STATUSES, true)) {
                $query->where('status', $status);
            }
        }
        if ($source = $request->query('source')) {
            if (in_array($source, LeadService::VALID_SOURCES, true)) {
                $query->where('source_channel', $source);
            }
        }
        if ($search = trim((string) $request->query('s', ''))) {
            $escaped = addcslashes($search, '\\%_');
            $query->whereHas('contact', function ($q) use ($escaped) {
                $q->where('display_name', 'like', "%{$escaped}%")
                    ->orWhere('normalized_phone', 'like', "%{$escaped}%")
                    ->orWhere('normalized_email', 'like', "%{$escaped}%");
            });
        }

        return $query;
    }

    public function store(Request $request, LeadService $leadService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $data = $request->validate([
            'name' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:32',
            'email' => 'nullable|email|max:190',
            'source_channel' => 'required|in:' . implode(',', LeadService::VALID_SOURCES),
            'initial_note' => 'nullable|string|max:2000',
        ]);

        try {
            $res = $leadService->createLead([
                'source_channel' => $data['source_channel'],
                'name' => $data['name'] ?? null,
                'phone' => $data['phone'] ?? null,
                'email' => $data['email'] ?? null,
                'initial_note' => $data['initial_note'] ?? null,
                'team_id' => $request->user()->team_id,
                'owner_user_id' => $request->user()->id,
            ], $request->user()->id);
        } catch (\InvalidArgumentException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('crm.leads.show', $res['lead']->id)
            ->with('success', 'Lead created.');
    }

    public function show(Request $request, int $id, WooCommerceService $wcService): View
    {
        $lead = Lead::query()
            ->with(['contact.consents', 'owner', 'notes.author', 'assignments.assignee', 'conversations'])
            ->findOrFail($id);

        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $staffQuery = User::query()->where('is_active', true)->where('role', '!=', 'analyst')->orderBy('name');
        if (!$request->user()->hasRole('admin')) {
            $staffQuery->where('team_id', $request->user()->team_id);
        }
        $staff = $staffQuery->get();
        $wcOrders = $request->user()->hasRole('analyst')
            ? []
            : $wcService->findOrdersByCustomer($lead->contact?->normalized_email, $lead->contact?->normalized_phone);

        return view('crm.leads.show', compact('lead', 'staff', 'wcOrders'));
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        if (!$request->user()->isSupervisorOrAdmin()) {
            abort(403, 'Only Admin or Supervisor can export lead data.');
        }

        $leads = $this->applyIndexFilters(
            LeadService::applyScope(Lead::query()->with(['contact', 'owner']), $request->user())->latest('id'),
            $request
        )
            ->limit(2000)
            ->get();

        AuditService::log('user', $request->user()->id, 'leads.exported_csv', 'lead', null, [
            'count' => $leads->count(),
        ]);

        $safeCell = static function (?string $val): string {
            $str = (string) ($val ?? '');
            if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                return "'" . $str;
            }
            return $str;
        };

        return response()->streamDownload(function () use ($leads, $safeCell) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Lead ID', 'Name', 'Phone', 'Email', 'Channel', 'Status', 'Owner', 'Order ID', 'Created IST']);
            foreach ($leads as $l) {
                fputcsv($out, [
                    $l->id,
                    $safeCell($l->contact?->display_name),
                    $safeCell($l->contact?->normalized_phone),
                    $safeCell($l->contact?->normalized_email),
                    $l->source_channel,
                    $l->status,
                    $safeCell($l->owner?->name),
                    $l->converted_order_id ?? '',
                    DisplayTime::format($l->created_at, 'Y-m-d H:i:s', ''),
                ]);
            }
            fclose($out);
        }, 'curanutra-leads-' . now()->format('Ymd-His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function updateStatus(Request $request, int $id, LeadService $leadService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $lead = Lead::query()->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $data = $request->validate([
            'status' => 'required|in:' . implode(',', LeadService::VALID_STATUSES),
            'loss_reason' => 'nullable|string|max:190',
        ]);

        $res = $leadService->updateStatus($lead, $data['status'], $request->user()->id, (string) ($data['loss_reason'] ?? ''));

        return back()->with($res['ok'] ? 'success' : 'error', $res['ok'] ? 'Lead status updated.' : ($res['error'] ?? 'Update failed.'));
    }

    public function updateContact(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $lead = Lead::query()->with('contact')->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead) || !$lead->contact) {
            abort(403);
        }

        $data = $request->validate([
            'display_name' => 'nullable|string|max:190',
            'phone' => 'nullable|string|max:64',
            'email' => 'nullable|email|max:190',
        ]);

        $name = trim((string) ($data['display_name'] ?? ''));
        $name = $name !== '' ? $name : null;

        $rawPhone = trim((string) ($data['phone'] ?? ''));
        $phone = $rawPhone !== '' ? LeadService::normalizePhone($rawPhone) : null;
        if ($rawPhone !== '' && $phone === null) {
            return back()->withInput()->with('error', 'Please enter a valid phone number (at least 7 digits).');
        }

        $rawEmail = trim((string) ($data['email'] ?? ''));
        $email = $rawEmail !== '' ? strtolower($rawEmail) : null;

        if ($name === null && $phone === null && $email === null) {
            return back()->withInput()->with('error', 'At least one of name, phone, or email is required.');
        }

        if ($phone !== null && \App\Models\Contact::query()->where('normalized_phone', $phone)->where('id', '!=', $lead->contact_id)->exists()) {
            return back()->withInput()->with('error', 'Another contact already uses this phone number.');
        }
        if ($email !== null && \App\Models\Contact::query()->where('normalized_email', $email)->where('id', '!=', $lead->contact_id)->exists()) {
            return back()->withInput()->with('error', 'Another contact already uses this email address.');
        }

        try {
            $lead->contact->update([
                'display_name' => $name,
                'normalized_phone' => $phone,
                'normalized_email' => $email,
            ]);
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->with('error', 'Phone number or email address is already assigned to another contact.');
        }
        $lead->update(['last_activity_at' => now()]);

        AuditService::log('user', $request->user()->id, 'contact.updated', 'contact', $lead->contact_id, [
            'lead_id' => $lead->id,
            'has_name' => $name !== null,
            'phone_masked' => LeadService::maskPhone($phone),
            'email_masked' => LeadService::maskEmail($email),
        ]);

        return back()->with('success', 'Contact details updated.');
    }

    public function assign(Request $request, int $id, AssignmentService $assignmentService): RedirectResponse
    {
        if (!$request->user()->isSupervisorOrAdmin()) {
            abort(403);
        }

        $lead = Lead::query()->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $data = $request->validate([
            'mode' => 'required|in:round_robin,manual',
            'routing_group' => 'nullable|string|max:100',
            'target_user_id' => 'nullable|integer|exists:users,id',
            'reason' => 'nullable|string|max:190',
        ]);

        if ($data['mode'] === 'round_robin') {
            $res = $assignmentService->assignRoundRobin($id, (string) ($data['routing_group'] ?? 'default'), $request->user()->id);
            return back()->with($res['ok'] ? 'success' : 'error', $res['reason']);
        }

        if (empty($data['target_user_id'])) {
            return back()->with('error', 'Select an agent.');
        }

        $targetUser = User::query()->whereKey((int) $data['target_user_id'])->where('is_active', true)->where('role', '!=', 'analyst')->first();
        if (!$targetUser) {
            return back()->with('error', 'Selected user is inactive or read-only.');
        }
        if (!$request->user()->hasRole('admin') && (int) $targetUser->team_id !== (int) $request->user()->team_id) {
            abort(403, 'Cannot assign lead outside your team.');
        }

        $assignmentService->assignManual($lead, (int) $data['target_user_id'], $request->user()->id, (string) ($data['reason'] ?? ''));
        return back()->with('success', 'Lead assigned.');
    }

    public function addNote(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $lead = Lead::query()->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $data = $request->validate(['note' => 'required|string|max:4000']);
        Note::query()->create([
            'lead_id' => $lead->id,
            'author_user_id' => $request->user()->id,
            'note' => $data['note'],
            'created_at' => now(),
        ]);
        $lead->update(['last_activity_at' => now()]);

        return back()->with('success', 'Note added.');
    }

    public function recordConsent(Request $request, int $id): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $lead = Lead::query()->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $data = $request->validate([
            'channel' => 'required|in:whatsapp,instagram,facebook,messenger,email,sms,website,other',
            'purpose' => 'required|in:service,marketing,follow_up,other',
            'status' => 'required|in:granted,withdrawn,not_granted,unknown',
            'wording_version' => 'nullable|string|max:100',
        ]);

        Consent::query()->create([
            'contact_id' => $lead->contact_id,
            'channel' => $data['channel'],
            'purpose' => $data['purpose'],
            'status' => $data['status'],
            'source' => 'crm_manual',
            'wording_version' => $data['wording_version'] ?? 'v1.0',
            'captured_at' => $data['status'] === 'granted' ? now() : null,
            'withdrawn_at' => $data['status'] === 'withdrawn' ? now() : null,
        ]);

        AuditService::log('user', $request->user()->id, 'consent.recorded', 'contact', $lead->contact_id, $data);

        return back()->with('success', 'Consent saved.');
    }

    public function openConversation(Request $request, int $id, ConversationService $convService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $lead = Lead::query()->findOrFail($id);
        if (!LeadService::userCanAccessLead($request->user(), $lead)) {
            abort(403);
        }

        $channel = (string) $request->input('channel', 'whatsapp');
        $conv = $convService->getOrCreateForLead($lead, $channel);

        return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id]);
    }
}
