<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventReport extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'generated_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'share_token';
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
