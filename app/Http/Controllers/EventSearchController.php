<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;

/** Busca geográfica de partidas para o mapa (JSON). */
class EventSearchController extends Controller
{
    public function __invoke(Request $request)
    {
        $f = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'sport' => ['nullable', 'array'],
            'sport.*' => ['integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'period' => ['nullable', 'in:morning,afternoon,night'],
            'from' => ['nullable', 'date_format:H:i'],
            'to' => ['nullable', 'date_format:H:i'],
            'has_slots' => ['nullable', 'boolean'],
            'level' => ['nullable', 'in:all,beginner,intermediate,advanced'],
        ]);

        $radius = (float) ($f['radius'] ?? 15);
        $q = Event::query()
            ->select('events.*')
            ->visible()->upcoming()
            ->near((float) $f['lat'], (float) $f['lng'], $radius)
            ->withOccupancy()
            ->with(['sport:id,name,emoji,color,slug', 'venue:id,name,address,city', 'organizer:id,name']);

        if (! empty($f['sport'])) {
            $q->whereIn('sport_id', $f['sport']);
        }
        if (! empty($f['date'])) {
            $q->whereDate('starts_at', $f['date']);
        }
        [$from, $to] = match ($f['period'] ?? null) {
            'morning' => ['05:00', '11:59'],
            'afternoon' => ['12:00', '17:59'],
            'night' => ['18:00', '23:59'],
            default => [$f['from'] ?? null, $f['to'] ?? null],
        };
        if ($from) {
            $q->whereTime('starts_at', '>=', $from);
        }
        if ($to) {
            $q->whereTime('starts_at', '<=', $to);
        }
        if (! empty($f['level']) && $f['level'] !== 'all') {
            $q->whereIn('skill_level', ['all', $f['level']]);
        }

        $events = $q->orderBy('distance_km')->limit(200)->get();
        if ($request->boolean('has_slots')) {
            $events = $events->filter(fn (Event $e) => $e->availableSlots() > 0)->values();
        }

        return response()->json([
            'count' => $events->count(),
            'events' => $events->map(fn (Event $e) => [
                'id' => $e->uuid,
                'title' => $e->title,
                'lat' => $e->lat,
                'lng' => $e->lng,
                'distance_km' => round((float) $e->distance_km, 1),
                'starts_at' => $e->starts_at->toIso8601String(),
                'date_label' => $e->starts_at->isToday() ? 'Hoje' : ($e->starts_at->isTomorrow() ? 'Amanhã' : $e->starts_at->translatedFormat('D, d/m')),
                'time' => $e->starts_at->format('H:i'),
                'sport' => ['name' => $e->sport->name, 'emoji' => $e->sport->emoji, 'color' => $e->sport->color],
                'venue' => $e->venue->name,
                'city' => $e->venue->city,
                'slots' => $e->availableSlots(),
                'max' => $e->max_participants,
                'occupied' => $e->occupiedSlots(),
                'status' => $e->status->value,
                'status_label' => $e->status->label(),
                'price' => $e->price_cents ? 'R$ '.number_format($e->price_cents / 100, 2, ',', '.') : 'Grátis',
                'level' => $e->skill_level,
                'organizer' => $e->organizer->name,
                'url' => route('events.show', $e),
            ]),
        ]);
    }
}
