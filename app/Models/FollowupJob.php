<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowupJob extends Model
{
    protected $table = 'cn_followup_jobs';

    protected $fillable = [
        'rule_id',
        'lead_id',
        'conversation_id',
        'status',
        'due_at',
        'attempt_count',
        'idempotency_key',
        'last_error_code',
        'locked_by',
        'locked_at',
        'lease_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'due_at' => 'datetime',
            'locked_at' => 'datetime',
            'lease_expires_at' => 'datetime',
        ];
    }
}
