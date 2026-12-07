<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Consent extends Model
{
    protected $table = 'cn_consents';

    protected $fillable = [
        'contact_id',
        'channel',
        'purpose',
        'status',
        'source',
        'wording_version',
        'evidence_json',
        'captured_at',
        'withdrawn_at',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
