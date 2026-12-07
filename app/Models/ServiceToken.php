<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServiceToken extends Model
{
    protected $table = 'cn_service_tokens';

    protected $fillable = [
        'name',
        'service_type',
        'token_hash',
        'is_active',
        'last_used_at',
        'expires_at',
    ];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }
}
