<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    protected $table = 'cn_products';

    protected $fillable = [
        'wc_product_id',
        'wc_variation_id',
        'sku',
        'product_name',
        'active',
        'facts_version',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }
}
