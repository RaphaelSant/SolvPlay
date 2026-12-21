<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lance de um jogo: pontuação, gol contra, destaque, defesa, cartão. */
class GameEvent extends Model
{
    /** Lances que o organizador registra pelo placar. */
    public const TYPES = ['score', 'own_goal', 'highlight', 'save', 'card'];

    /** Substituição (participant = quem entrou, assist_participant = quem saiu); criada só por GameService::substitute. */
    public const SUB = 'sub';

    protected $guarded = ['id'];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(EventParticipant::class, 'participant_id');
    }

    public function assist(): BelongsTo
    {
        return $this->belongsTo(EventParticipant::class, 'assist_participant_id');
    }
}
