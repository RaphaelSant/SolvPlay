<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Avaliação pós-partida: organizador (NPS 0–10) ou jogador (1–5 estrelas). */
class Feedback extends Model
{
    protected $table = 'feedback';

    protected $guarded = ['id'];

    public const ORGANIZER_TAGS = [
        'times' => 'Montar times', 'placar' => 'Placar', 'cronometro' => 'Cronômetro', 'telao' => 'Telão',
        'relatorio' => 'Relatório', 'substituicao' => 'Substituição',
        'lento' => 'Lento', 'confuso' => 'Confuso', 'faltou_recurso' => 'Faltou recurso', 'bug' => 'Deu erro',
    ];

    public const HELPED = ['times', 'placar', 'cronometro', 'telao', 'relatorio', 'substituicao'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'score' => 'integer'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** NPS = % promotores (9–10) − % detratores (0–6). */
    public static function nps(iterable $scores): ?int
    {
        $s = collect($scores);
        if ($s->isEmpty()) {
            return null;
        }

        return (int) round(($s->filter(fn ($v) => $v >= 9)->count() - $s->filter(fn ($v) => $v <= 6)->count()) * 100 / $s->count());
    }
}
