<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FollowupJob;
use App\Models\Lead;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use App\Services\LeadService;
use App\Services\OperationsScopeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $baseQuery = LeadService::applyScope(Lead::query(), $user);

        $byStatus = (clone $baseQuery)
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        $totalLeads = array_sum($byStatus);
        $unassigned = (clone $baseQuery)
            ->whereNull('owner_user_id')
            ->whereNotIn('status', ['lost', 'archived', 'converted'])
            ->count();

        $bySource = (clone $baseQuery)
            ->select('source_channel', DB::raw('COUNT(*) as cnt'))
            ->groupBy('source_channel')
            ->pluck('cnt', 'source_channel')
            ->all();

        $showOpsMetrics = $user->isSupervisorOrAdmin() || $user->hasRole('analyst');
        $followupsQuery = FollowupJob::query()->where('status', 'scheduled')->where('due_at', '<=', now());
        if (!$user->hasRole('admin')) {
            $scopedLeadIds = (clone $baseQuery)->select('id');
            $followupsQuery->whereIn('lead_id', $scopedLeadIds);
        }
        $followupsDue = $followupsQuery->count();
        $outboxPending = $showOpsMetrics
            ? OperationsScopeService::applyOutboxScope(Outbox::query(), $user)->whereIn('status', ['pending', 'retry'])->count()
            : 0;
        $webhookFailed = $showOpsMetrics
            ? OperationsScopeService::applyWebhookScope(WebhookEvent::query(), $user)->whereIn('status', ['retry', 'dead_letter'])->count()
            : 0;

        return view('crm.overview', compact(
            'totalLeads',
            'unassigned',
            'byStatus',
            'bySource',
            'followupsDue',
            'outboxPending',
            'webhookFailed',
            'showOpsMetrics'
        ));
    }
}
