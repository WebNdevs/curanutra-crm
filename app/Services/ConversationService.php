<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Lead;
use App\Models\Message;
use App\Models\Outbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConversationService
{
    public const VALID_MODES = ['ai_auto', 'ai_draft', 'human', 'paused'];
    public const VALID_CHANNELS = ['whatsapp', 'instagram', 'messenger', 'website'];
    public const VALID_DELIVERY_CHANNELS = ['email', 'whatsapp', 'instagram', 'messenger'];

    public static function applyScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        if ($user->hasRole('supervisor', 'analyst')) {
            return $query->where(function (Builder $q) use ($user) {
                $q->whereHas('lead', fn (Builder $lq) => $lq->where('team_id', $user->team_id))
                    ->orWhere(function (Builder $standalone) use ($user) {
                        $standalone->whereNull('lead_id')
                            ->whereHas('assignee', fn (Builder $uq) => $uq->where('team_id', $user->team_id));
                    })
                    ->orWhere(function (Builder $unassignedStandalone) use ($user) {
                        if ((int) $user->team_id === 1) {
                            $unassignedStandalone->whereNull('lead_id')->whereNull('assigned_user_id');
                        } else {
                            $unassignedStandalone->whereRaw('1 = 0');
                        }
                    });
            });
        }

        return $query->where(function (Builder $q) use ($user) {
            $q->where('assigned_user_id', $user->id)
                ->orWhere(function (Builder $unassigned) use ($user) {
                    $unassigned->whereNull('assigned_user_id')
                        ->where(function (Builder $teamCheck) use ($user) {
                            $teamCheck->whereHas('lead', fn (Builder $lq) => $lq->where('team_id', $user->team_id));
                            if ((int) $user->team_id === 1) {
                                $teamCheck->orWhereNull('lead_id');
                            }
                        });
                });
        });
    }

    public static function userCanAccessConversation(User $user, Conversation $conversation): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        $conversation->loadMissing(['lead', 'assignee']);
        $teamId = $conversation->lead?->team_id
            ?? $conversation->assignee?->team_id
            ?? 1;

        if ($user->hasRole('supervisor', 'analyst')) {
            return (int) $teamId === (int) $user->team_id;
        }

        if ((int) $conversation->assigned_user_id === (int) $user->id) {
            return true;
        }

        return is_null($conversation->assigned_user_id) && (int) $teamId === (int) $user->team_id;
    }

    public function getOrCreateForLead(Lead $lead, string $channel = 'whatsapp'): Conversation
    {
        if (!in_array($channel, self::VALID_CHANNELS, true)) {
            $channel = 'whatsapp';
        }

        $existing = Conversation::query()
            ->where(function (Builder $q) use ($lead) {
                $q->where('lead_id', $lead->id)
                    ->orWhere('contact_id', $lead->contact_id);
            })
            ->where('channel', $channel)
            ->latest('id')
            ->first();

        if ($existing) {
            if (!$existing->assigned_user_id && $lead->owner_user_id) {
                $existing->update(['assigned_user_id' => $lead->owner_user_id]);
            }
            return $existing;
        }

        return Conversation::query()->create([
            'contact_id' => $lead->contact_id,
            'lead_id' => $lead->id,
            'channel' => $channel,
            'status' => 'open',
            'control_mode' => 'human',
            'assigned_user_id' => $lead->owner_user_id,
        ]);
    }

    public function queueOutboundMessage(
        Conversation $conversation,
        string $text,
        string $senderType = 'agent',
        ?int $actorUserId = null,
        ?int $aiRunId = null,
        string $idempotencyKey = '',
        string $policyDecision = 'agent_approved',
        ?string $deliveryChannel = null
    ): Message {
        $key = $idempotencyKey ?: ('cn-msg-' . Str::uuid()->toString());
        $targetChannel = $deliveryChannel ?: $conversation->channel;

        $existing = Message::query()->where('idempotency_key', $key)->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($conversation, $text, $senderType, $actorUserId, $aiRunId, $key, $policyDecision, $targetChannel) {
            $now = now();

            $message = Message::query()->create([
                'conversation_id' => $conversation->id,
                'idempotency_key' => $key,
                'direction' => 'outbound',
                'sender_type' => $senderType,
                'sender_user_id' => $actorUserId,
                'ai_run_id' => $aiRunId,
                'message_type' => 'text',
                'policy_decision' => $policyDecision,
                'body' => $text,
                'media_metadata_json' => json_encode(['delivery_channel' => $targetChannel]),
                'provider_status' => 'queued',
            ]);

            $conversation->update([
                'status' => 'waiting_customer',
                'last_outbound_at' => $now,
                'last_message_at' => $now,
            ]);

            $outboxEventType = match ($targetChannel) {
                'messenger' => 'messenger.outbound.queued',
                'instagram' => 'instagram.outbound.queued',
                default => 'message.outbound.queued',
            };

            Outbox::query()->create([
                'event_type' => $outboxEventType,
                'aggregate_type' => 'message',
                'aggregate_id' => $message->id,
                'payload_json' => json_encode([
                    'conversation_id' => $conversation->id,
                    'message_id' => $message->id,
                    'channel' => $targetChannel,
                    'conversation_channel' => $conversation->channel,
                    'actor_type' => $senderType,
                    'actor_user_id' => $actorUserId,
                ]),
                'status' => 'pending',
                'idempotency_key' => 'outbox-' . $key,
            ]);

            AuditService::log($actorUserId ? 'user' : $senderType, $actorUserId, 'conversation.outbound_queued', 'conversation', $conversation->id, [
                'message_id' => $message->id,
                'channel' => $targetChannel,
            ]);

            return $message;
        });
    }

    public function setControlMode(Conversation $conversation, string $mode, ?int $actorUserId = null, string $reason = ''): void
    {
        if (!in_array($mode, self::VALID_MODES, true)) {
            throw new \InvalidArgumentException('Invalid control mode.');
        }

        $prev = $conversation->control_mode;
        $data = ['control_mode' => $mode];

        if (in_array($mode, ['human', 'paused'], true)) {
            if ($actorUserId) {
                $data['assigned_user_id'] = $actorUserId;
            }
            $data['handover_reason'] = substr($reason ?: 'manual_takeover', 0, 190);
            $data['handover_at'] = now();
        } elseif ($conversation->handover_at && !$conversation->handover_resolved_at) {
            $data['handover_resolved_at'] = now();
        }

        $conversation->update($data);

        AuditService::log($actorUserId ? 'user' : 'system', $actorUserId, 'conversation.control_mode_changed', 'conversation', $conversation->id, [
            'from' => $prev,
            'to' => $mode,
            'reason' => $reason,
        ]);
    }
}
