<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class FeatureFlag extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }

    public static function isOn(string $key): bool
    {
        $flags = Cache::rememberForever('feature_flags', fn () => static::pluck('enabled', 'key')->all());

        return (bool) ($flags[$key] ?? true);
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('feature_flags'));
    }
}
