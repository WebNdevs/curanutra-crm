<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Outbox;
use App\Models\User;
use App\Models\WebhookEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class OperationsScopeService
{
    public static function applyConversationTeamScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        $teamId = (int) $user->team_id;

        return $query->where(function (Builder $q) use ($teamId) {
            $q->whereHas('lead', fn (Builder $lq) => $lq->where('team_id', $teamId))
                ->orWhere(function (Builder $standalone) use ($teamId) {
                    $standalone->whereNull('lead_id')
                        ->whereHas('assignee', fn (Builder $uq) => $uq->where('team_id', $teamId));
                });
        });
    }

    public static function applyAiRunScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        return $query->whereHas('conversation', fn (Builder $cq) => self::applyConversationTeamScope($cq, $user));
    }

    public static function applyWebhookScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        $teamId = (int) $user->team_id;
        $leadgenExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "'leadgen_' || l.source_external_id"
            : "CONCAT('leadgen_', l.source_external_id)";

        return $query->where(function (Builder $outer) use ($teamId, $leadgenExpr) {
            $outer->whereExists(function ($sub) use ($teamId) {
                $sub->selectRaw('1')
                    ->from('cn_messages as m')
                    ->join('cn_conversations as c', 'c.id', '=', 'm.conversation_id')
                    ->leftJoin('cn_leads as l', 'l.id', '=', 'c.lead_id')
                    ->leftJoin('users as u', 'u.id', '=', 'c.assigned_user_id')
                    ->whereColumn('m.provider_message_id', 'cn_webhook_events.external_event_id')
                    ->where(function ($teamWhere) use ($teamId) {
                        $teamWhere->where('l.team_id', $teamId)
                            ->orWhere(function ($s) use ($teamId) {
                                $s->whereNull('c.lead_id')->where('u.team_id', $teamId);
                            });
                    });
            })->orWhereExists(function ($sub) use ($teamId, $leadgenExpr) {
                $sub->selectRaw('1')
                    ->from('cn_leads as l')
                    ->where('l.team_id', $teamId)
                    ->whereNotNull('l.source_external_id')
                    ->whereRaw("(l.source_external_id = cn_webhook_events.external_event_id OR {$leadgenExpr} = cn_webhook_events.external_event_id)");
            });
        });
    }

    public static function applyOutboxScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        $teamId = (int) $user->team_id;
        $leadgenExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "'leadgen_' || l.source_external_id"
            : "CONCAT('leadgen_', l.source_external_id)";

        return $query->where(function (Builder $outer) use ($teamId, $leadgenExpr) {
            $outer->where(function (Builder $msgBranch) use ($teamId) {
                $msgBranch->where('aggregate_type', 'message')
                    ->whereExists(function ($sub) use ($teamId) {
                        $sub->selectRaw('1')
                            ->from('cn_messages as m')
                            ->join('cn_conversations as c', 'c.id', '=', 'm.conversation_id')
                            ->leftJoin('cn_leads as l', 'l.id', '=', 'c.lead_id')
                            ->leftJoin('users as u', 'u.id', '=', 'c.assigned_user_id')
                            ->whereColumn('m.id', 'cn_outbox.aggregate_id')
                            ->where(function ($teamWhere) use ($teamId) {
                                $teamWhere->where('l.team_id', $teamId)
                                    ->orWhere(function ($s) use ($teamId) {
                                        $s->whereNull('c.lead_id')->where('u.team_id', $teamId);
                                    });
                            });
                    });
            })->orWhere(function (Builder $whBranch) use ($teamId, $leadgenExpr) {
                $whBranch->where('aggregate_type', 'webhook_event')
                    ->whereExists(function ($sub) use ($teamId, $leadgenExpr) {
                        $sub->selectRaw('1')
                            ->from('cn_webhook_events as w')
                            ->whereColumn('w.id', 'cn_outbox.aggregate_id')
                            ->where(function ($wMatch) use ($teamId, $leadgenExpr) {
                                $wMatch->whereExists(function ($mSub) use ($teamId) {
                                    $mSub->selectRaw('1')
                                        ->from('cn_messages as m')
                                        ->join('cn_conversations as c', 'c.id', '=', 'm.conversation_id')
                                        ->leftJoin('cn_leads as l', 'l.id', '=', 'c.lead_id')
                                        ->leftJoin('users as u', 'u.id', '=', 'c.assigned_user_id')
                                        ->whereColumn('m.provider_message_id', 'w.external_event_id')
                                        ->where(function ($teamWhere) use ($teamId) {
                                            $teamWhere->where('l.team_id', $teamId)
                                                ->orWhere(function ($s) use ($teamId) {
                                                    $s->whereNull('c.lead_id')->where('u.team_id', $teamId);
                                                });
                                        });
                                })->orWhereExists(function ($lSub) use ($teamId, $leadgenExpr) {
                                    $lSub->selectRaw('1')
                                        ->from('cn_leads as l')
                                        ->where('l.team_id', $teamId)
                                        ->whereNotNull('l.source_external_id')
                                        ->whereRaw("(l.source_external_id = w.external_event_id OR {$leadgenExpr} = w.external_event_id)");
                                });
                            });
                    });
            });
        });
    }

    public static function applyAuditScope(Builder $query, User $user): Builder
    {
        if ($user->hasRole('admin')) {
            return $query;
        }

        $teamId = (int) $user->team_id;

        return $query
            ->whereNotIn('entity_type', ['settings', 'service_token', 'user'])
            ->where(function (Builder $outer) use ($teamId) {
                $outer->where(function (Builder $leadBranch) use ($teamId) {
                    $leadBranch->where('entity_type', 'lead')
                        ->whereExists(function ($sub) use ($teamId) {
                            $sub->selectRaw('1')
                                ->from('cn_leads as l')
                                ->whereColumn('l.id', 'cn_audit_log.entity_id')
                                ->where('l.team_id', $teamId);
                        });
                })->orWhere(function (Builder $convBranch) use ($teamId) {
                    $convBranch->where('entity_type', 'conversation')
                        ->whereExists(function ($sub) use ($teamId) {
                            $sub->selectRaw('1')
                                ->from('cn_conversations as c')
                                ->leftJoin('cn_leads as l', 'l.id', '=', 'c.lead_id')
                                ->leftJoin('users as u', 'u.id', '=', 'c.assigned_user_id')
                                ->whereColumn('c.id', 'cn_audit_log.entity_id')
                                ->where(function ($teamWhere) use ($teamId) {
                                    $teamWhere->where('l.team_id', $teamId)
                                        ->orWhere(function ($s) use ($teamId) {
                                            $s->whereNull('c.lead_id')->where('u.team_id', $teamId);
                                        });
                                });
                        });
                })->orWhere(function (Builder $profBranch) use ($teamId) {
                    $profBranch->where('entity_type', 'agent_profile')
                        ->whereExists(function ($sub) use ($teamId) {
                            $sub->selectRaw('1')
                                ->from('cn_agent_profiles as p')
                                ->whereColumn('p.id', 'cn_audit_log.entity_id')
                                ->where('p.team_id', $teamId);
                        });
                })->orWhere(function (Builder $fuBranch) use ($teamId) {
                    $fuBranch->where('entity_type', 'followup_job')
                        ->whereExists(function ($sub) use ($teamId) {
                            $sub->selectRaw('1')
                                ->from('cn_followup_jobs as fj')
                                ->join('cn_leads as l', 'l.id', '=', 'fj.lead_id')
                                ->whereColumn('fj.id', 'cn_audit_log.entity_id')
                                ->where('l.team_id', $teamId);
                        });
                })->orWhere(function (Builder $actorFallback) use ($teamId) {
                    $actorFallback->where('actor_type', 'user')
                        ->whereNotIn('entity_type', ['lead', 'conversation', 'agent_profile', 'followup_job', 'webhook_event', 'outbox', 'message'])
                        ->whereExists(function ($sub) use ($teamId) {
                            $sub->selectRaw('1')
                                ->from('users as u')
                                ->whereColumn('u.id', 'cn_audit_log.actor_id')
                                ->where('u.team_id', $teamId)
                                ->where('u.role', '!=', 'admin');
                        });
                });
            });
    }

    public static function canAccessWebhook(User $user, WebhookEvent $event): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return self::applyWebhookScope(WebhookEvent::query()->whereKey($event->id), $user)->exists();
    }

    public static function canAccessOutbox(User $user, Outbox $outbox): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return self::applyOutboxScope(Outbox::query()->whereKey($outbox->id), $user)->exists();
    }
}
