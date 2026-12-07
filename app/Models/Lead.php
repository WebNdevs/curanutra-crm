<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Lead extends Model
{
    protected $table = 'cn_leads';

    protected $fillable = [
        'contact_id',
        'source_channel',
        'source_external_id',
        'page_id',
        'campaign_id',
        'ad_id',
        'form_id',
        'utm_source',
        'utm_medium',
        'utm_campaign',
        'utm_content',
        'utm_term',
        'landing_url',
        'product_id',
        'team_id',
        'status',
        'owner_user_id',
        'qualification_json',
        'loss_reason',
        'converted_order_id',
        'first_contacted_at',
        'last_activity_at',
    ];

    protected function casts(): array
    {
        return [
            'first_contacted_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class, 'lead_id')->latest('id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(Assignment::class, 'lead_id')->latest('id');
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class, 'lead_id')->latest('id');
    }
}
