<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentProfile extends Model
{
    protected $table = 'cn_agent_profiles';

    protected $fillable = [
        'user_id',
        'team_id',
        'routing_group',
        'active',
        'accepts_new_leads',
        'max_open_leads',
        'working_hours_json',
        'product_skills_json',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'accepts_new_leads' => 'boolean',
            'max_open_leads' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
