<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\ConversationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ConversationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $query = Conversation::query()->with('contact')->orderByDesc('last_message_at')->orderByDesc('id');

        if ($channel = $request->query('channel')) {
            $query->where('channel', (string) $channel);
        }
        if ($mode = $request->query('mode')) {
            $query->where('control_mode', (string) $mode);
        }
        if (!$user->isSupervisorOrAdmin() && !$user->hasRole('analyst')) {
            $query->where('assigned_user_id', $user->id);
        }

        $conversations = $query->limit(50)->get();
        $activeId = (int) $request->query('conv_id', $conversations->first()?->id ?? 0);
        $active = $activeId > 0 ? Conversation::query()->with(['contact', 'messages'])->find($activeId) : null;

        if ($active && !$user->isSupervisorOrAdmin() && !$user->hasRole('analyst') && (int) $active->assigned_user_id !== (int) $user->id) {
            abort(403);
        }

        return view('crm.conversations.index', compact('conversations', 'active'));
    }

    public function reply(Request $request, int $id, ConversationService $convService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $conv = Conversation::query()->findOrFail($id);
        if (!$request->user()->isSupervisorOrAdmin() && (int) $conv->assigned_user_id !== (int) $request->user()->id) {
            abort(403);
        }

        $data = $request->validate(['reply_text' => 'required|string|max:4096']);
        $convService->queueOutboundMessage($conv, $data['reply_text'], 'agent', $request->user()->id);

        return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', 'Reply queued to outbox.');
    }

    public function switchMode(Request $request, int $id, ConversationService $convService): RedirectResponse
    {
        if ($request->user()->hasRole('analyst')) {
            abort(403);
        }

        $conv = Conversation::query()->findOrFail($id);
        $data = $request->validate([
            'control_mode' => 'required|in:' . implode(',', ConversationService::VALID_MODES),
            'reason' => 'nullable|string|max:190',
        ]);

        if ($data['control_mode'] === 'ai_auto' && !$request->user()->isSupervisorOrAdmin()) {
            abort(403, 'Only Admin or Supervisor can enable AI Auto mode.');
        }

        $convService->setControlMode($conv, $data['control_mode'], $request->user()->id, (string) ($data['reason'] ?? ''));

        return redirect()->route('crm.conversations.index', ['conv_id' => $conv->id])->with('success', 'Control mode updated.');
    }
}
