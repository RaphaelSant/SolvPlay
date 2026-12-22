<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\ParticipantStatus;
use App\Enums\TeamMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Event extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'uuid', 'share_token', 'organizer_id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'finished_at' => 'datetime',
            'status' => EventStatus::class,
            'team_mode' => TeamMode::class,
            'auto_approve' => 'boolean',
            'teams_locked' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Event $e) {
            $e->uuid ??= (string) Str::uuid();
            $e->share_token ??= Str::random(32);
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    // ---- Relações -----------------------------------------------------------
    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    /** Co-organizadores (ajudam a gerenciar esta partida). */
    public function managers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_managers')->withPivot('added_by')->withTimestamps();
    }

    public function sport(): BelongsTo
    {
        return $this->belongsTo(Sport::class);
    }

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(EventParticipant::class);
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class)->orderBy('position');
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class)->orderBy('number');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class)->orderBy('sequence');
    }

    public function report(): HasOne
    {
        return $this->hasOne(EventReport::class);
    }

    // ---- Regras -------------------------------------------------------------
    public function occupiedSlots(): int
    {
        return $this->participants_count_occupying
            ?? $this->participants()->whereIn('status', ParticipantStatus::occupying())->count();
    }

    public function availableSlots(): int
    {
        return max(0, $this->max_participants - $this->occupiedSlots());
    }

    public function isOwnedBy(?User $user): bool
    {
        return $user && ($user->id === $this->organizer_id);
    }

    /** Dono ou co-organizador. */
    public function isManagedBy(?User $user): bool
    {
        return $user && ($this->isOwnedBy($user) || $this->managers()->whereKey($user->id)->exists());
    }

    /** Link secreto do telão (abre sem login, só leitura). $regenerate invalida o anterior. */
    public function liveShareUrl(bool $regenerate = false, bool $tv = false): string
    {
        if ($regenerate || ! $this->live_token) {
            $this->forceFill(['live_token' => Str::random(32)])->save();
        }

        return route('events.live', array_filter([$this, 't' => $this->live_token, 'tv' => $tv ? 1 : null]));
    }

    public function hasLiveToken(?string $token): bool
    {
        return $this->live_token && is_string($token) && hash_equals($this->live_token, $token);
    }

    public function acceptsRequests(): bool
    {
        // aceita pedidos até 1h após o horário de início (atrasados ainda chegam)
        return in_array($this->status, [EventStatus::Open, EventStatus::Full], true)
            && $this->starts_at->gt(now()->subHour());
    }

    public function isEditable(): bool
    {
        return ! in_array($this->status, [EventStatus::Finished, EventStatus::Cancelled], true);
    }

    public function participationOf(?User $user): ?EventParticipant
    {
        if (! $user) {
            return null;
        }

        return $this->participants->firstWhere('user_id', $user->id);
    }

    /** Recalcula status open/full conforme vagas. */
    public function refreshCapacityStatus(): void
    {
        if (! in_array($this->status, [EventStatus::Open, EventStatus::Full], true)) {
            return;
        }
        unset($this->participants_count_occupying);
        $this->status = $this->availableSlots() > 0 ? EventStatus::Open : EventStatus::Full;
        $this->save();
    }

    // ---- Escopos ------------------------------------------------------------
    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('visibility', 'public')->whereNotIn('status', [EventStatus::Cancelled->value]);
    }

    public function scopeUpcoming(Builder $q): Builder
    {
        return $q->where('starts_at', '>=', now()->subHours(3))
            ->whereIn('status', [EventStatus::Open->value, EventStatus::Full->value, EventStatus::InProgress->value]);
    }

    /**
     * Distância em km (Haversine) a partir de um ponto. Pré-filtra por bounding box
     * para aproveitar o índice (lat,lng).
     */
    public function scopeNear(Builder $q, float $lat, float $lng, float $radiusKm): Builder
    {
        $dLat = $radiusKm / 111.045;
        $dLng = $radiusKm / (111.045 * max(cos(deg2rad($lat)), 0.01));

        return $q->whereBetween('events.lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('events.lng', [$lng - $dLng, $lng + $dLng])
            ->selectRaw(
                '(6371 * acos(least(1, cos(radians(?)) * cos(radians(events.lat)) * cos(radians(events.lng) - radians(?)) + sin(radians(?)) * sin(radians(events.lat))))) as distance_km',
                [$lat, $lng, $lat]
            )
            ->having('distance_km', '<=', $radiusKm);
    }

    public function scopeWithOccupancy(Builder $q): Builder
    {
        return $q->withCount(['participants as participants_count_occupying' => fn ($p) => $p->whereIn('status', ParticipantStatus::occupying())]);
    }
}
