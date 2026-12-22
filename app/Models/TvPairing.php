<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class TvPairing extends Model
{
    /** Sem 0/O/1/I/L para não confundir na leitura da TV. */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const TTL_MINUTES = 15;

    protected $fillable = ['code', 'secret', 'event_id', 'paired_by', 'expires_at'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function expired(): bool
    {
        return $this->expires_at->isPast();
    }

    public static function generate(): self
    {
        static::where('expires_at', '<', now()->subDay())->delete();
        do {
            $code = collect(range(1, 6))->map(fn () => self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)])->join('');
        } while (static::where('code', $code)->exists());

        return static::create(['code' => $code, 'secret' => Str::random(40), 'expires_at' => now()->addMinutes(self::TTL_MINUTES)]);
    }

    public static function normalize(?string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }
}
