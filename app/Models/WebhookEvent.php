<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    public const CREATED_AT = 'received_at';
    protected $table = 'cn_webhook_events';

    protected $fillable = [
        'provider',
        'external_event_id',
        'event_type',
        'payload_hash',
        'payload_redacted',
        'status',
        'attempts',
        'next_attempt_at',
        'locked_by',
        'locked_at',
        'lease_expires_at',
        'last_error_code',
        'received_at',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'next_attempt_at' => 'datetime',
            'locked_at' => 'datetime',
            'lease_expires_at' => 'datetime',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
