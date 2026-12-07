<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowupRule extends Model
{
    protected $table = 'cn_followup_rules';

    protected $fillable = [
        'name',
        'enabled',
        'trigger_type',
        'conditions_json',
        'delay_seconds',
        'channel',
        'content_mode',
        'content_ref',
        'max_attempts',
        'quiet_hours_json',
        'stop_conditions_json',
        'rule_version',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
