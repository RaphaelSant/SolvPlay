<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantStatus;
use App\Models\EventParticipant;
use App\Services\MatchStatsService;

class DashboardController extends Controller
{
    public function __invoke(MatchStatsService $stats)
    {
        $user = auth()->user();
        $base = EventParticipant::where('user_id', $user->id)->with(['event.sport', 'event.venue', 'event.report']);

        $upcoming = (clone $base)->whereNotIn('status', [ParticipantStatus::Cancelled->value, ParticipantStatus::Rejected->value])
            ->whereHas('event', fn ($q) => $q->whereIn('status', ['open', 'full', 'in_progress']))
            ->get()->sortBy('event.starts_at')->values();

        $history = (clone $base)->whereIn('status', ParticipantStatus::occupying())
            ->whereHas('event', fn ($q) => $q->where('status', 'finished'))
            ->latest('updated_at')->limit(10)->get();

        $helping = $user->managedEvents()->with(['sport', 'venue'])->withOccupancy()
            ->whereIn('status', ['open', 'full', 'in_progress'])->orderBy('starts_at')->get();

        return view('dashboard.player', [
            'user' => $user,
            'upcoming' => $upcoming,
            'history' => $history,
            'helping' => $helping,
            'career' => $stats->careerStats($user),
        ]);
    }
}
