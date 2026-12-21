<?php

namespace App\Http\Controllers\Organizer;

use App\Models\Event;
use App\Services\MatchStatsService;

/** Resposta padrão das ações do painel: JSON com o estado atualizado ou redirect com flash. */
trait Concerns
{
    protected function done(Event $event, string $message)
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message, 'state' => ManageController::buildState($event->fresh(), app(MatchStatsService::class))]);
        }

        return back()->with('success', $message);
    }
}
