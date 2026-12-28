<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiRun extends Model
{
    public $timestamps = false;
    protected $table = 'cn_ai_runs';

    protected $fillable = [
        'conversation_id',
        'inbound_message_id',
        'model',
        'prompt_version',
        'knowledge_version',
        'intent',
        'detected_language',
        'confidence',
        'decision',
        'safety_flags_json',
        'latency_ms',
        'input_tokens',
        'output_tokens',
        'created_at',
    ];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class, 'conversation_id');
    }
}
