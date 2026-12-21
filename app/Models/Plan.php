<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** Catálogo de recursos premium que o admin pode ligar/desligar por plano. */
    public const FEATURES = [
        'advanced_report' => 'Relatório esportivo completo (curiosidades, momentos, imagem para compartilhar)',
        'balanced_draw' => 'Sorteio equilibrado por nível dos jogadores',
        'private_events' => 'Partidas privadas (só com link)',
        'export_stats' => 'Exportar estatísticas em CSV',
        'unlimited_history' => 'Histórico ilimitado de partidas',
        'priority_listing' => 'Destaque das partidas no mapa',
    ];

    /** Limites numéricos; 0 = ilimitado. */
    public const LIMITS = [
        'max_events_month' => 'Partidas criadas por mês',
        'max_participants' => 'Participantes por partida',
        'max_active_events' => 'Partidas ativas ao mesmo tempo',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'limits' => 'array',
            'features' => 'array',
            'highlight' => 'boolean',
            'active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isFree(): bool
    {
        return $this->kind === 'free' || $this->price_cents === 0;
    }

    public function hasFeature(string $key): bool
    {
        return (bool) ($this->features[$key] ?? false);
    }

    public function limit(string $key): int
    {
        return (int) ($this->limits[$key] ?? 0);
    }

    public function priceLabel(): string
    {
        if ($this->isFree()) {
            return 'Grátis';
        }
        $suffix = match ($this->billing_cycle) {
            'MONTHLY' => '/mês',
            'YEARLY' => '/ano',
            default => '',
        };

        return Money::brl($this->price_cents).$suffix;
    }

    public function scopeActive($q)
    {
        return $q->where('active', true)->orderBy('sort');
    }
}
