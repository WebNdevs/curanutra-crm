<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FollowupJob;
use App\Models\FollowupRule;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RuleController extends Controller
{
    public function index(): View
    {
        $rules = FollowupRule::query()->latest('id')->get();
        $jobs = FollowupJob::query()->latest('id')->limit(50)->get();

        return view('crm.rules.index', compact('rules', 'jobs'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:190',
            'trigger_type' => 'required|in:lead_created,no_reply_after_interval,callback_requested,manual_task',
            'delay_minutes' => 'required|integer|min:1|max:43200',
            'channel' => 'required|in:whatsapp,instagram,messenger',
            'content_mode' => 'required|in:approved_template,approved_snippet,ai_grounded_draft',
            'content_ref' => 'nullable|string|max:190',
            'max_attempts' => 'required|integer|min:1|max:10',
        ]);

        $rule = FollowupRule::query()->create([
            'name' => $data['name'],
            'enabled' => false, // Safe default per Blueprint Section 13.3.
            'trigger_type' => $data['trigger_type'],
            'conditions_json' => json_encode([]),
            'delay_seconds' => ((int) $data['delay_minutes']) * 60,
            'channel' => $data['channel'],
            'content_mode' => $data['content_mode'],
            'content_ref' => $data['content_ref'] ?? '',
            'max_attempts' => (int) $data['max_attempts'],
            'quiet_hours_json' => json_encode(['start' => '21:00', 'end' => '09:00', 'tz' => 'Asia/Kolkata']),
            'stop_conditions_json' => json_encode(['customer_replied', 'opt_out', 'converted', 'human_paused']),
            'rule_version' => 1,
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        AuditService::log('user', $request->user()->id, 'followup_rule.created', 'followup_rule', $rule->id);

        return back()->with('success', 'Follow-up rule created (disabled by default for review).');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $rule = FollowupRule::query()->findOrFail($id);
        $rule->enabled = !$rule->enabled;
        $rule->rule_version += 1;
        $rule->updated_by = $request->user()->id;
        $rule->save();

        AuditService::log('user', $request->user()->id, 'followup_rule.toggled', 'followup_rule', $rule->id, [
            'enabled' => $rule->enabled,
        ]);

        return back()->with('success', 'Follow-up rule updated.');
    }
}
