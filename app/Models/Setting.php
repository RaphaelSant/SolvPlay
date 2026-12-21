<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Configurações da plataforma guardadas no banco, sempre criptografadas com a APP_KEY.
 * Usado para as credenciais do Asaas cadastradas pelo superadmin.
 */
class Setting extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['value'];

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::rememberForever('settings.all', function () {
            return static::query()->pluck('value', 'key')->map(function ($v) {
                try {
                    return $v === null ? null : Crypt::decryptString($v);
                } catch (\Throwable) {
                    return null;
                }
            })->all();
        });

        return $all[$key] ?? $default;
    }

    public static function put(string $key, ?string $value, bool $secret = false, ?int $userId = null): void
    {
        static::updateOrCreate(['key' => $key], [
            'value' => $value === null || $value === '' ? null : Crypt::encryptString($value),
            'is_secret' => $secret,
            'updated_by' => $userId,
        ]);
        Cache::forget('settings.all');
    }
}
