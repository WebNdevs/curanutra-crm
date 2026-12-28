<?php

namespace App\Services;

use App\Models\AgentProfile;
use App\Models\Assignment;
use App\Models\Conversation;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;

class AssignmentService
{
    /**
     * @return array{ok: bool, assigned_user_id: int|null, reason: string}
     */
    public function assignRoundRobin(int $leadId, string $routingGroup = 'default', ?int $actorUserId = null): array
    {
        $routingGroup = $routingGroup ?: 'default';

        return DB::transaction(function () use ($leadId, $routingGroup, $actorUserId) {
            $lead = Lead::query()->whereKey($leadId)->lockForUpdate()->first();
            if (!$lead) {
                return ['ok' => false, 'assigned_user_id' => null, 'reason' => 'Lead not found.'];
            }

            if (in_array($lead->status, ['converted', 'lost', 'archived'], true)) {
                return ['ok' => false, 'assigned_user_id' => $lead->owner_user_id, 'reason' => 'Closed leads cannot be reassigned via Round Robin.'];
            }

            $now = now();
            $teamId = (int) ($lead->team_id ?: 1);
            $cursorKey = $teamId > 1 ? substr("{$routingGroup}:t{$teamId}", 0, 100) : substr($routingGroup, 0, 100);

            DB::table('cn_rr_cursors')->insertOrIgnore([
                'routing_group' => $cursorKey,
                'last_user_id' => 0,
                'updated_at' => $now,
            ]);

            $cursor = DB::table('cn_rr_cursors')
                ->where('routing_group', $cursorKey)
                ->lockForUpdate()
                ->first();
            $lastUserId = $cursor ? (int) $cursor->last_user_id : 0;

            $profiles = AgentProfile::query()
                ->with('user')
                ->where('routing_group', $routingGroup)
                ->where('team_id', $teamId)
                ->where('active', true)
                ->where('accepts_new_leads', true)
                ->orderBy('user_id')
                ->get();

            $openCounts = $profiles->isNotEmpty()
                ? Lead::query()
                    ->whereIn('owner_user_id', $profiles->pluck('user_id'))
                    ->whereNotIn('status', ['converted', 'lost', 'archived'])
                    ->selectRaw('owner_user_id, COUNT(*) as cnt')
                    ->groupBy('owner_user_id')
                    ->pluck('cnt', 'owner_user_id')
                : collect();

            $eligible = [];
            foreach ($profiles as $profile) {
                if (!$profile->user || !$profile->user->is_active || $profile->user->hasRole('analyst')) {
                    continue;
                }
                if (!$this->isWithinWorkingHours($profile->working_hours_json)) {
                    continue;
                }
                $openCount = (int) ($openCounts[$profile->user_id] ?? 0);

                if ($openCount < $profile->max_open_leads) {
                    $eligible[] = [
                        'user_id' => (int) $profile->user_id,
                        'open_count' => $openCount,
                        'max_open' => (int) $profile->max_open_leads,
                    ];
                }
            }

            if (empty($eligible)) {
                $fallbackStatus = in_array($lead->status, ['new', 'assigned', 'unassigned'], true) ? 'unassigned' : $lead->status;
                $lead->update([
                    'status' => $fallbackStatus,
                    'owner_user_id' => in_array($lead->status, ['new', 'assigned', 'unassigned'], true) ? null : $lead->owner_user_id,
                ]);
                Assignment::query()->create([
                    'lead_id' => $lead->id,
                    'assigned_user_id' => null,
                    'assignment_type' => 'round_robin',
                    'assigned_by_user_id' => $actorUserId,
                    'reason' => 'no_eligible_agent',
                    'eligibility_snapshot_json' => json_encode(['routing_group' => $routingGroup, 'team_id' => $teamId]),
                    'created_at' => $now,
                ]);

                AuditService::log($actorUserId ? 'user' : 'system', $actorUserId, 'lead.assignment_unassigned', 'lead', $lead->id, [
                    'routing_group' => $routingGroup,
                ]);

                return ['ok' => false, 'assigned_user_id' => null, 'reason' => 'No eligible active agent available.'];
            }

            $selected = $eligible[0]['user_id'];
            foreach ($eligible as $candidate) {
                if ($candidate['user_id'] > $lastUserId) {
                    $selected = $candidate['user_id'];
                    break;
                }
            }

            DB::table('cn_rr_cursors')
                ->where('routing_group', $cursorKey)
                ->update(['last_user_id' => $selected, 'updated_at' => $now]);

            $nextStatus = in_array($lead->status, ['new', 'unassigned'], true) ? 'assigned' : $lead->status;
            $lead->update([
                'owner_user_id' => $selected,
                'status' => $nextStatus,
                'last_activity_at' => $now,
            ]);
            Conversation::query()
                ->where('lead_id', $lead->id)
                ->update(['assigned_user_id' => $selected]);

            Assignment::query()->create([
                'lead_id' => $lead->id,
                'assigned_user_id' => $selected,
                'assignment_type' => 'round_robin',
                'assigned_by_user_id' => $actorUserId,
                'reason' => 'round_robin_auto',
                'eligibility_snapshot_json' => json_encode(['candidates' => $eligible, 'prev_cursor' => $lastUserId]),
                'created_at' => $now,
            ]);

            AuditService::log($actorUserId ? 'user' : 'system', $actorUserId, 'lead.assigned_round_robin', 'lead', $lead->id, [
                'assigned_user_id' => $selected,
                'routing_group' => $routingGroup,
            ]);

            return ['ok' => true, 'assigned_user_id' => $selected, 'reason' => 'Assigned via Round Robin.'];
        });
    }

    public function assignManual(Lead $lead, int $targetUserId, ?int $actorUserId = null, string $reason = ''): void
    {
        $prevOwner = $lead->owner_user_id;
        $type = $prevOwner ? 'reassignment' : 'manual';
        $nextStatus = in_array($lead->status, ['new', 'unassigned'], true) ? 'assigned' : $lead->status;

        $lead->update([
            'owner_user_id' => $targetUserId,
            'status' => $nextStatus,
            'last_activity_at' => now(),
        ]);
        Conversation::query()
            ->where('lead_id', $lead->id)
            ->update(['assigned_user_id' => $targetUserId]);

        Assignment::query()->create([
            'lead_id' => $lead->id,
            'assigned_user_id' => $targetUserId,
            'assignment_type' => $type,
            'assigned_by_user_id' => $actorUserId,
            'reason' => substr($reason ?: 'manual_assignment', 0, 190),
            'created_at' => now(),
        ]);

        AuditService::log('user', $actorUserId, "lead.{$type}", 'lead', $lead->id, [
            'from_user_id' => $prevOwner,
            'to_user_id' => $targetUserId,
            'reason' => $reason,
        ]);
    }

    private function isWithinWorkingHours(?string $json): bool
    {
        if (empty($json)) {
            return true;
        }
        $cfg = json_decode($json, true);
        if (!is_array($cfg) || empty($cfg['start']) || empty($cfg['end'])) {
            return true;
        }
        $nowIst = now('Asia/Kolkata')->format('H:i');
        $start = (string) $cfg['start'];
        $end = (string) $cfg['end'];

        return ($start <= $end)
            ? ($nowIst >= $start && $nowIst <= $end)
            : ($nowIst >= $start || $nowIst <= $end);
    }
}
