<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Assignment extends Model
{
    public $timestamps = false;
    protected $table = 'cn_assignments';

    protected $fillable = [
        'lead_id',
        'assigned_user_id',
        'assignment_type',
        'assigned_by_user_id',
        'reason',
        'eligibility_snapshot_json',
        'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }
}
