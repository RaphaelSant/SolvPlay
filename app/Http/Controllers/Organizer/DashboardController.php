<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\ParticipantStatus;
use App\Http\Controllers\Controller;
use App\Models\EventParticipant;
use App\Services\PlanFeatureService;

class DashboardController extends Controller
{
    public function __invoke(PlanFeatureService $plans)
    {
        $user = auth()->user();
        $events = $user->organizedEvents()->with(['sport', 'venue'])->withOccupancy()
            ->withCount(['participants as pending_count' => fn ($q) => $q->where('status', ParticipantStatus::Requested->value)]);

        $active = (clone $events)->whereIn('status', ['open', 'full', 'in_progress'])->orderBy('starts_at')->get();
        $past = (clone $events)->whereIn('status', ['finished', 'cancelled'])->latest('starts_at')->limit(12)->get();

        $helping = $user->managedEvents()->with(['sport', 'venue'])->withOccupancy()
            ->whereIn('status', ['open', 'full', 'in_progress'])->orderBy('starts_at')->get();
        $eventIds = $user->organizedEvents()->pluck('id');
        $plan = $plans->effectivePlan($user);

        return view('organizer.dashboard', [
            'active' => $active,
            'past' => $past,
            'helping' => $helping,
            'plan' => $plan,
            'kpis' => [
                'events_total' => $eventIds->count(),
                'events_month' => $user->organizedEvents()->where('created_at', '>=', now()->startOfMonth())->count(),
                'players' => EventParticipant::whereIn('event_id', $eventIds)->whereIn('status', ParticipantStatus::occupying())->distinct()->count('user_id'),
                'pending' => $active->sum('pending_count'),
            ],
            'monthlyLimit' => $plan->limit('max_events_month'),
        ]);
    }
}
