<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KnowledgeItem extends Model
{
    protected $table = 'cn_knowledge_items';

    protected $fillable = [
        'kb_code',
        'product_id',
        'category',
        'language',
        'question',
        'approved_answer',
        'source_reference',
        'retrieval_tags',
        'version',
        'status',
        'approved_by',
        'approved_at',
        'effective_from',
        'effective_to',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'effective_from' => 'datetime',
            'effective_to' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }
}
