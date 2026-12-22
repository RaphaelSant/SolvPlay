<?php

namespace App\Models;

use App\Enums\GameStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Game extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => GameStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'paused_at' => 'datetime',
            'rotation' => 'array',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function round(): BelongsTo
    {
        return $this->belongsTo(Round::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function winnerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'winner_team_id');
    }

    public function plays(): HasMany
    {
        return $this->hasMany(GameEvent::class)->orderBy('id');
    }

    public function loserTeamId(): ?int
    {
        return match ($this->result) {
            'home' => $this->away_team_id,
            'away' => $this->home_team_id,
            default => null,
        };
    }

    /** Tempo de bola rolando, em segundos, descontando pausas. */
    public function drawWinnerTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'draw_winner_team_id');
    }

    /** Empate decidido no par ou ímpar com a regra "quem ganha fica". */
    public function drawStays(): bool
    {
        return $this->result === 'draw' && $this->draw_winner_team_id && $this->event->draw_rule === 'stays';
    }

    /** Time que permanece em campo (vencedor, ou quem ganhou o par ou ímpar na regra "fica"). */
    public function stayingTeamId(): ?int
    {
        return $this->drawStays() ? (int) $this->draw_winner_team_id : $this->winner_team_id;
    }

    /** Resultado usado no rodízio: na regra "fica", o empate vira vitória de quem ganhou o par ou ímpar. */
    public function rotationResult(): string
    {
        if ($this->drawStays()) {
            return (int) $this->draw_winner_team_id === (int) $this->home_team_id ? 'home' : 'away';
        }

        return (string) $this->result;
    }

    public function elapsedSeconds(): int
    {
        if (! $this->started_at) {
            return 0;
        }
        $until = $this->paused_at ?? $this->finished_at ?? now();

        return max(0, (int) $this->started_at->diffInSeconds($until, false) - (int) $this->paused_seconds);
    }

    /** Segundos restantes (negativo = acréscimo). Null quando o jogo não tem cronômetro. */
    public function remainingSeconds(): ?int
    {
        return $this->duration_seconds ? $this->duration_seconds - $this->elapsedSeconds() : null;
    }

    public function involves(int $teamId): bool
    {
        return in_array($teamId, [$this->home_team_id, $this->away_team_id], true);
    }

    public function opponentOf(int $teamId): ?int
    {
        return $teamId === $this->home_team_id ? $this->away_team_id : ($teamId === $this->away_team_id ? $this->home_team_id : null);
    }
}
