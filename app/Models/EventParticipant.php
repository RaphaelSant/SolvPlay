<?php

namespace App\Models;

use App\Enums\ParticipantStatus;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class EventParticipant extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ParticipantStatus::class,
            'confirmed_at' => 'datetime',
            'checked_in_at' => 'datetime',
            'left_at' => 'datetime',
            'queued_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_members', 'participant_id', 'team_id')->withTimestamps();
    }

    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->guest_name ?: ($this->user?->name ?? 'Jogador'));
    }

    protected function shortName(): Attribute
    {
        return Attribute::get(function () {
            $parts = preg_split('/\s+/', trim($this->display_name));

            return count($parts) > 1 ? $parts[0].' '.mb_substr(end($parts), 0, 1).'.' : $parts[0];
        });
    }

    public function isCheckedIn(): bool
    {
        return $this->checked_in_at !== null;
    }
}
