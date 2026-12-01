<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    protected $fillable = [
        'webhook_event_id',
        'attempt',
        'status_code',
        'response_excerpt',
        'error',
        'duration_ms',
        'succeeded',
    ];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'succeeded' => 'boolean',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(WebhookEvent::class, 'webhook_event_id');
    }
}
