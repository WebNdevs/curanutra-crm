<?php

namespace App\Services;

use App\Models\Consent;
use App\Models\Conversation;
use App\Models\FollowupJob;
use App\Models\FollowupRule;
use App\Models\Lead;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class FollowupService
{
    public function scheduleForLead(Lead $lead, string $triggerType = 'lead_created', ?int $conversationId = null): int
    {
        if (!(bool) Setting::getVal('flag_followups_enabled', false)) {
            return 0;
        }

        $rules = FollowupRule::query()
            ->where('enabled', true)
            ->where('trigger_type', $triggerType)
            ->get();

        $scheduled = 0;
        foreach ($rules as $rule) {
            $key = "fu-r{$rule->id}-v{$rule->rule_version}-l{$lead->id}-a1";
            if (FollowupJob::query()->where('idempotency_key', $key)->exists()) {
                continue;
            }

            FollowupJob::query()->create([
                'rule_id' => $rule->id,
                'lead_id' => $lead->id,
                'conversation_id' => $conversationId,
                'status' => 'scheduled',
                'due_at' => now()->addSeconds((int) $rule->delay_seconds),
                'attempt_count' => 0,
                'idempotency_key' => $key,
            ]);
            $scheduled++;
        }

        return $scheduled;
    }

    /**
     * Evaluate due jobs against terminal states, customer replies, human/paused mode,
     * consent rules, and quiet hours (Asia/Kolkata), then claim eligible jobs with lease lock.
     *
     * @return array<int, array<string, mixed>>
     */
    public function claimDueJobs(int $limit = 20, string $worker = 'n8n-scheduler'): array
    {
        if (!(bool) Setting::getVal('flag_followups_enabled', false)) {
            return [];
        }

        $now = now();

        // Release expired processing leases first so crashed workers never stall jobs.
        FollowupJob::query()
            ->where('status', 'processing')
            ->whereNotNull('lease_expires_at')
            ->where('lease_expires_at', '<', $now)
            ->update([
                'status' => 'scheduled',
                'locked_by' => null,
                'locked_at' => null,
                'lease_expires_at' => null,
            ]);

        return DB::transaction(function () use ($limit, $worker, $now) {
            $jobs = FollowupJob::query()
                ->where('status', 'scheduled')
                ->where('due_at', '<=', $now)
                ->orderBy('due_at')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            if ($jobs->isEmpty()) {
                return [];
            }

            $rulesById = FollowupRule::query()->whereIn('id', $jobs->pluck('rule_id')->unique())->get()->keyBy('id');
            $leadsById = Lead::query()->with('contact')->whereIn('id', $jobs->pluck('lead_id')->unique())->get()->keyBy('id');
            $directConvs = Conversation::query()->whereIn('id', $jobs->pluck('conversation_id')->filter()->unique())->get()->keyBy('id');
            $fallbackConvs = Conversation::query()->whereIn('lead_id', $jobs->pluck('lead_id')->unique())->orderByDesc('id')->get();

            $claimed = [];
            foreach ($jobs as $job) {
                $rule = $rulesById->get($job->rule_id);
                $lead = $leadsById->get($job->lead_id);

                if (!$rule || !$rule->enabled || !$lead || in_array($lead->status, ['converted', 'lost', 'archived'], true)) {
                    $job->update(['status' => 'cancelled', 'last_error_code' => 'terminal_or_rule_disabled']);
                    continue;
                }

                $conv = $job->conversation_id
                    ? $directConvs->get($job->conversation_id)
                    : $fallbackConvs->first(fn ($c) => (int) $c->lead_id === (int) $lead->id && $c->channel === $rule->channel);

                if ($conv && in_array($conv->control_mode, ['human', 'paused'], true)) {
                    $job->update(['status' => 'cancelled', 'last_error_code' => 'human_or_paused']);
                    continue;
                }

                // Grace window avoids cancelling a newly scheduled follow-up on the same inbound event that created the lead.
                if ($conv && $conv->last_inbound_at && $conv->last_inbound_at->greaterThan($job->created_at->copy()->addSeconds(15))) {
                    $job->update(['status' => 'cancelled', 'last_error_code' => 'customer_replied']);
                    continue;
                }

                $consent = Consent::query()
                    ->where('contact_id', $lead->contact_id)
                    ->where('channel', $rule->channel)
                    ->where('purpose', 'follow_up')
                    ->latest('id')
                    ->first();

                if (!$consent || $consent->status !== 'granted') {
                    $job->update(['status' => 'skipped', 'last_error_code' => 'consent_not_granted']);
                    AuditService::log('system', null, 'followup.skipped_no_consent', 'followup_job', $job->id, [
                        'lead_id' => $lead->id,
                        'channel' => $rule->channel,
                    ]);
                    continue;
                }

                $nextAllowed = $this->nextAllowedTimestampIfQuietHours($rule->quiet_hours_json, $now);
                if ($nextAllowed !== null) {
                    $job->update(['due_at' => $nextAllowed, 'last_error_code' => 'rescheduled_quiet_hours']);
                    continue;
                }

                $job->update([
                    'status' => 'processing',
                    'locked_by' => substr($worker, 0, 64),
                    'locked_at' => $now,
                    'lease_expires_at' => $now->copy()->addMinutes(5),
                ]);

                $claimed[] = [
                    'job_id' => $job->id,
                    'rule_id' => $rule->id,
                    'lead_id' => $lead->id,
                    'conversation_id' => $conv?->id,
                    'contact_id' => $lead->contact_id,
                    'channel' => $rule->channel,
                    'content_mode' => $rule->content_mode,
                    'content_ref' => $rule->content_ref,
                    'attempt_count' => $job->attempt_count + 1,
                    'max_attempts' => $rule->max_attempts,
                ];
            }

            return $claimed;
        });
    }

    public function cancelPendingForLead(int $leadId, string $reason = 'lead_closed'): int
    {
        return FollowupJob::query()
            ->where('lead_id', $leadId)
            ->whereIn('status', ['scheduled', 'processing'])
            ->update(['status' => 'cancelled', 'last_error_code' => substr($reason, 0, 100)]);
    }

    public function cancelOnOptOut(int $contactId, string $channel): int
    {
        Consent::query()->create([
            'contact_id' => $contactId,
            'channel' => $channel,
            'purpose' => 'follow_up',
            'status' => 'withdrawn',
            'source' => 'customer_opt_out',
            'withdrawn_at' => now(),
        ]);

        $leadIds = Lead::query()->where('contact_id', $contactId)->pluck('id');
        if ($leadIds->isEmpty()) {
            return 0;
        }

        $cancelled = FollowupJob::query()
            ->whereIn('lead_id', $leadIds)
            ->whereIn('status', ['scheduled', 'processing'])
            ->update(['status' => 'cancelled', 'last_error_code' => 'consent_withdrawn']);

        AuditService::log('system', null, 'consent.opt_out_suppressed', 'contact', $contactId, [
            'channel' => $channel,
            'cancelled_jobs' => $cancelled,
        ]);

        return $cancelled;
    }

    /**
     * Check quiet hours (supports overnight window e.g. 21:00 -> 09:00 in Asia/Kolkata).
     * Returns UTC Carbon target if currently quiet, or null if sending is allowed right now.
     */
    public function nextAllowedTimestampIfQuietHours(?string $json, Carbon $utcNow): ?Carbon
    {
        $cfg = json_decode((string) $json, true);
        if (!is_array($cfg) || empty($cfg['start']) || empty($cfg['end'])) {
            return null;
        }

        $start = (string) $cfg['start'];
        $end = (string) $cfg['end'];
        if (!preg_match('/^\d{1,2}:\d{2}$/', $start) || !preg_match('/^\d{1,2}:\d{2}$/', $end)) {
            return null;
        }

        $tz = (string) ($cfg['tz'] ?? 'Asia/Kolkata');
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $tz = 'Asia/Kolkata';
        }

        $local = $utcNow->copy()->setTimezone($tz);
        $hm = $local->format('H:i');

        $inQuiet = ($start <= $end)
            ? ($hm >= $start && $hm < $end)
            : ($hm >= $start || $hm < $end);

        if (!$inQuiet) {
            return null;
        }

        [$endHour, $endMin] = array_map('intval', explode(':', $end));
        if ($endHour > 23 || $endMin > 59) {
            return null;
        }
        $targetLocal = $local->copy()->setTime($endHour, $endMin, 0);
        if ($hm >= $start && $start > $end) {
            $targetLocal->addDay();
        }

        return $targetLocal->addMinutes(5)->setTimezone('UTC');
    }
}
