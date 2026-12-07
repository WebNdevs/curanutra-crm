<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Outbox extends Model
{
    protected $table = 'cn_outbox';

    protected $fillable = [
        'event_type',
        'aggregate_type',
        'aggregate_id',
        'payload_json',
        'status',
        'attempts',
        'next_attempt_at',
        'idempotency_key',
        'locked_by',
        'locked_at',
        'lease_expires_at',
        'last_error_code',
    ];

    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'datetime',
            'locked_at' => 'datetime',
            'lease_expires_at' => 'datetime',
        ];
    }
}
