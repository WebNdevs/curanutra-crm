<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Contact extends Model
{
    protected $table = 'cn_contacts';

    protected $fillable = [
        'display_name',
        'normalized_phone',
        'normalized_email',
        'preferred_language',
        'wc_customer_id',
    ];

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'contact_id');
    }

    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class, 'contact_id');
    }

    public function channelIdentities(): HasMany
    {
        return $this->hasMany(ChannelIdentity::class, 'contact_id');
    }
}
