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

        $tz = (string) config('app.display_timezone', 'Asia/Kolkata');
        $todayIst = now($tz)->startOfDay();
        $daysMap = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $todayIst->copy()->subDays($i);
            $daysMap[$d->format('Y-m-d')] = [
                'date' => $d->format('Y-m-d'),
                'label' => $d->format('d M'),
                'count' => 0,
            ];
        }

        $windowStartUtc = $todayIst->copy()->subDays(6)->setTimezone('UTC');
        $recentCreated = (clone $baseQuery)
            ->where('created_at', '>=', $windowStartUtc)
            ->get(['created_at']);

        foreach ($recentCreated as $row) {
            if ($row->created_at) {
                $key = $row->created_at->copy()->setTimezone($tz)->format('Y-m-d');
                if (isset($daysMap[$key])) {
                    $daysMap[$key]['count']++;
                }
            }
        }

        $dailyTrend = array_values($daysMap);
        $conversionRate = $totalLeads > 0
            ? round((((int) ($byStatus['converted'] ?? 0)) / $totalLeads) * 100, 1)
            : 0.0;

        return view('crm.overview', compact(
            'totalLeads',
            'unassigned',
            'byStatus',
            'bySource',
            'followupsDue',
            'outboxPending',
            'webhookFailed',
            'showOpsMetrics',
            'dailyTrend',
            'conversionRate'
        ));
    }
}
