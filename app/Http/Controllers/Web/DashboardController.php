<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FollowupJob;
use App\Models\Lead;
use App\Models\Outbox;
use App\Models\WebhookEvent;
use App\Services\LeadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $baseQuery = LeadService::applyScope(Lead::query(), $user);

        $totalLeads = (clone $baseQuery)->count();
        $unassigned = (clone $baseQuery)
            ->whereNull('owner_user_id')
            ->whereNotIn('status', ['lost', 'archived', 'converted'])
            ->count();

        $byStatus = (clone $baseQuery)
            ->select('status', DB::raw('COUNT(*) as cnt'))
            ->groupBy('status')
            ->pluck('cnt', 'status')
            ->all();

        $bySource = (clone $baseQuery)
            ->select('source_channel', DB::raw('COUNT(*) as cnt'))
            ->groupBy('source_channel')
            ->pluck('cnt', 'source_channel')
            ->all();

        $followupsDue = FollowupJob::query()->where('status', 'scheduled')->where('due_at', '<=', now())->count();
        $outboxPending = Outbox::query()->whereIn('status', ['pending', 'retry'])->count();
        $webhookFailed = WebhookEvent::query()->whereIn('status', ['retry', 'dead_letter'])->count();

        return view('crm.overview', compact(
            'totalLeads',
            'unassigned',
            'byStatus',
            'bySource',
            'followupsDue',
            'outboxPending',
            'webhookFailed'
        ));
    }
}
