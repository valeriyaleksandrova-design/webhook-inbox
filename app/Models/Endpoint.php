<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Endpoint extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'forward_url',
        'signing_secret',
        'idempotency_header',
        'dedup_fields',
        'max_attempts',
    ];

    protected $hidden = ['signing_secret'];

    protected function casts(): array
    {
        return [
            'dedup_fields' => 'array',
            'signing_secret' => 'encrypted',
            'max_attempts' => 'integer',
        ];
    }

    public function events(): HasMany
    {
        return $this->hasMany(WebhookEvent::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function receiveUrl(): string
    {
        return url('/hooks/'.$this->slug);
    }
}
