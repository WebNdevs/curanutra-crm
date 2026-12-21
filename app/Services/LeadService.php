<?php

namespace App\Services;

use App\Models\Contact;
use App\Models\Lead;
use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LeadService
{
    public const VALID_STATUSES = [
        'new',
        'unassigned',
        'assigned',
        'contacted',
        'qualified',
        'follow_up',
        'converted',
        'lost',
        'archived',
    ];

    public const VALID_SOURCES = [
        'whatsapp',
        'instagram',
        'facebook_lead_ads',
        'messenger',
        'website',
        'manual',
        'other',
    ];

    private const TRANSITIONS = [
        'new' => ['unassigned', 'assigned', 'contacted', 'lost', 'archived'],
        'unassigned' => ['assigned', 'lost', 'archived'],
        'assigned' => ['contacted', 'qualified', 'follow_up', 'lost', 'archived'],
        'contacted' => ['qualified', 'follow_up', 'converted', 'lost', 'archived'],
        'qualified' => ['follow_up', 'converted', 'lost', 'archived'],
        'follow_up' => ['contacted', 'qualified', 'converted', 'lost', 'archived'],
        'converted' => ['archived'],
        'lost' => ['new'],
        'archived' => ['new'],
    ];

    public static function normalizePhone(?string $raw): ?string
    {
        if (empty($raw)) {
            return null;
        }
        $digits = preg_replace('/[^0-9]/', '', $raw);
        if (empty($digits) || strlen($digits) < 7) {
            return null;
        }
        if (strlen($digits) === 10 && preg_match('/^[6-9]/', $digits)) {
            return '+91' . $digits;
        }
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            return '+' . $digits;
        }
        return '+' . substr($digits, 0, 31);
    }

    public static function maskPhone(?string $phone): string
    {
        if (empty($phone)) {
            return '—';
        }
        $len = strlen($phone);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }
        return str_repeat('*', max(4, $len - 4)) . substr($phone, -4);
    }

    public static function maskEmail(?string $email): string
    {
        if (empty($email) || !str_contains($email, '@')) {
            return '—';
        }
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, 2) . '***@' . $domain;
    }

    public static function userCanAccessLead(User $user, Lead $lead): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }
        if ((int) $lead->owner_user_id === (int) $user->id) {
            return true;
        }
        if ((int) $lead->team_id === (int) $user->team_id) {
            if ($user->hasRole('supervisor', 'analyst') || is_null($lead->owner_user_id)) {
                return true;
            }
        }
        return false;
    }

    public static function applyScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }
        if ($user->hasRole('supervisor', 'analyst')) {
            return $query->where('team_id', $user->team_id);
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('owner_user_id', $user->id)
                ->orWhere(function (Builder $q2) use ($user) {
                    $q2->where('team_id', $user->team_id)->whereNull('owner_user_id');
                });
        });
    }

    /**
     * @return array{lead: Lead, created: bool}
     */
    public function createLead(array $input, ?int $actorUserId = null): array
    {
        $source = $input['source_channel'] ?? 'manual';
        if (!in_array($source, self::VALID_SOURCES, true)) {
            throw new \InvalidArgumentException('Invalid source channel.');
        }

        $sourceExt = !empty($input['source_external_id']) ? trim((string) $input['source_external_id']) : null;
        if ($sourceExt) {
            $existing = Lead::query()
                ->where('source_channel', $source)
                ->where('source_external_id', $sourceExt)
                ->first();
            if ($existing) {
                return ['lead' => $existing, 'created' => false];
            }
        }

        $phone = self::normalizePhone($input['phone'] ?? null);
        $email = !empty($input['email']) ? strtolower(trim((string) $input['email'])) : null;
        $name = !empty($input['name']) ? trim((string) $input['name']) : null;

        if (empty($phone) && empty($email) && empty($name)) {
            throw new \InvalidArgumentException('At least name, phone, or email is required.');
        }

        return DB::transaction(function () use ($input, $source, $sourceExt, $phone, $email, $name, $actorUserId) {
            $contact = null;
            if ($phone) {
                $contact = Contact::query()->where('normalized_phone', $phone)->first();
            }
            if (!$contact && $email) {
                $contact = Contact::query()->where('normalized_email', $email)->first();
            }

            if (!$contact) {
                $prefLang = (string) ($input['preferred_language'] ?? 'auto');
                $contact = Contact::query()->create([
                    'display_name' => $name,
                    'normalized_phone' => $phone,
                    'normalized_email' => $email,
                    'preferred_language' => in_array($prefLang, ['hi', 'en', 'hinglish', 'auto'], true) ? $prefLang : 'auto',
                ]);
            } else {
                self::upgradePlaceholderName($contact, $name);
            }

            $lead = Lead::query()->create([
                'contact_id' => $contact->id,
                'source_channel' => $source,
                'source_external_id' => $sourceExt,
                'page_id' => $input['page_id'] ?? null,
                'campaign_id' => $input['campaign_id'] ?? null,
                'ad_id' => $input['ad_id'] ?? null,
                'form_id' => $input['form_id'] ?? null,
                'utm_source' => $input['utm_source'] ?? null,
                'utm_medium' => $input['utm_medium'] ?? null,
                'utm_campaign' => $input['utm_campaign'] ?? null,
                'utm_content' => $input['utm_content'] ?? null,
                'utm_term' => $input['utm_term'] ?? null,
                'landing_url' => $input['landing_url'] ?? null,
                'product_id' => $input['product_id'] ?? null,
                'team_id' => (int) ($input['team_id'] ?? 1),
                'status' => 'new',
                'owner_user_id' => $input['owner_user_id'] ?? null,
                'last_activity_at' => now(),
            ]);

            if (!empty($input['initial_note'])) {
                Note::query()->create([
                    'lead_id' => $lead->id,
                    'author_user_id' => $actorUserId,
                    'note' => trim((string) $input['initial_note']),
                    'created_at' => now(),
                ]);
            }

            AuditService::log(
                $actorUserId ? 'user' : 'system',
                $actorUserId,
                'lead.created',
                'lead',
                $lead->id,
                ['source_channel' => $source]
            );

            $fu = new FollowupService();
            $fu->scheduleForLead($lead, 'lead_created');
            $fu->scheduleForLead($lead, 'no_reply_after_interval');

            return ['lead' => $lead, 'created' => true];
        });
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    public function updateStatus(Lead $lead, string $newStatus, ?int $actorUserId = null, string $lossReason = ''): array
    {
        if (!in_array($newStatus, self::VALID_STATUSES, true)) {
            return ['ok' => false, 'error' => 'Invalid target status.'];
        }

        if ($lead->status === $newStatus) {
            return ['ok' => true];
        }

        $allowed = self::TRANSITIONS[$lead->status] ?? [];
        if (!in_array($newStatus, $allowed, true)) {
            return ['ok' => false, 'error' => "Transition from {$lead->status} to {$newStatus} is not permitted."];
        }

        $prev = $lead->status;
        $lead->status = $newStatus;
        $lead->last_activity_at = now();
        if ($newStatus === 'contacted' && !$lead->first_contacted_at) {
            $lead->first_contacted_at = now();
        }
        if ($newStatus === 'lost' && $lossReason !== '') {
            $lead->loss_reason = substr($lossReason, 0, 190);
        }
        $lead->save();

        if (in_array($newStatus, ['converted', 'lost', 'archived'], true)) {
            (new FollowupService())->cancelPendingForLead($lead->id, 'lead_' . $newStatus);
        }

        AuditService::log('user', $actorUserId, 'lead.status_changed', 'lead', $lead->id, [
            'from' => $prev,
            'to' => $newStatus,
        ]);

        return ['ok' => true];
    }

    public static function upgradePlaceholderName(?Contact $contact, ?string $incomingName): void
    {
        $clean = trim((string) ($incomingName ?? ''));
        if (!$contact || $clean === '' || self::isPlaceholderName($clean)) {
            return;
        }

        $current = trim((string) ($contact->display_name ?? ''));
        if ($current === '' || self::isPlaceholderName($current)) {
            $contact->update(['display_name' => mb_substr($clean, 0, 190)]);
        }
    }

    private static function isPlaceholderName(string $name): bool
    {
        return str_starts_with($name, 'Messenger User ') || str_starts_with($name, 'Instagram User ');
    }
}
