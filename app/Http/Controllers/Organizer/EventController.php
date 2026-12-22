<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\EventStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EventRequest;
use App\Models\Event;
use App\Models\Sport;
use App\Models\Venue;
use App\Notifications\EventCancelled;
use App\Services\PlanFeatureService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function __construct(private PlanFeatureService $plans) {}

    public function create()
    {
        $user = auth()->user();
        $copy = request('from') ? Event::where('uuid', request('from'))->where('organizer_id', $user->id)->with('venue')->first() : null;

        return view('organizer.events.form', [
            'event' => $copy ? $copy->replicate(['uuid', 'share_token']) : new Event(['max_participants' => 14, 'players_per_team' => 5, 'skill_level' => 'all', 'visibility' => 'public', 'auto_approve' => true]),
            'venue' => $copy?->venue,
            'sports' => Sport::active()->get(),
            'recentVenues' => Venue::where('created_by', $user->id)->latest()->limit(5)->get(),
            'canPrivate' => $this->plans->can($user, 'private_events'),
            'maxParticipants' => $this->plans->limit($user, 'max_participants'),
        ]);
    }

    public function store(EventRequest $request)
    {
        if (! \App\Models\FeatureFlag::isOn('event_creation')) {
            throw new DomainRuleException('A criação de partidas está temporariamente desativada.');
        }
        $user = $request->user();
        $data = $request->validated();
        $this->plans->assertCanCreateEvent($user, (int) $data['max_participants']);
        $this->assertVisibility($user, $data['visibility']);

        $event = DB::transaction(function () use ($data, $user) {
            $venue = $this->resolveVenue($data, $user->id);
            $event = new Event($this->eventAttributes($data, $venue));
            $event->organizer_id = $user->id;
            $event->status = EventStatus::Open;
            $event->save();

            return $event;
        });

        return redirect()->route('organizer.events.manage', $event)->with('success', 'Partida criada! Compartilhe o link com a galera. 🚀');
    }

    public function edit(Event $event)
    {
        Gate::authorize('own', $event);
        abort_unless($event->isEditable(), 403, 'Partida finalizada ou cancelada não pode ser editada.');

        return view('organizer.events.form', [
            'event' => $event,
            'venue' => $event->venue,
            'sports' => Sport::active()->get(),
            'recentVenues' => Venue::where('created_by', auth()->id())->latest()->limit(5)->get(),
            'canPrivate' => $this->plans->can(auth()->user(), 'private_events'),
            'maxParticipants' => $this->plans->limit($event->organizer, 'max_participants'),
        ]);
    }

    public function update(EventRequest $request, Event $event)
    {
        Gate::authorize('own', $event);
        abort_unless($event->isEditable(), 403);
        $data = $request->validated();
        $this->assertVisibility($event->organizer, $data['visibility']);

        $maxP = $this->plans->limit($event->organizer, 'max_participants');
        if ($maxP > 0 && $data['max_participants'] > $maxP) {
            throw new DomainRuleException("Seu plano permite até {$maxP} participantes por partida.");
        }
        if ($data['max_participants'] < $event->occupiedSlots()) {
            throw new DomainRuleException('O limite não pode ser menor que o número de participantes já aprovados.');
        }

        DB::transaction(function () use ($event, $data) {
            $venue = $this->resolveVenue($data, auth()->id());
            $event->fill($this->eventAttributes($data, $venue))->save();
            $event->refreshCapacityStatus();
        });

        return redirect()->route('organizer.events.manage', $event)->with('success', 'Partida atualizada.');
    }

    public function cancel(Event $event)
    {
        Gate::authorize('own', $event);
        if (in_array($event->status, [EventStatus::Finished, EventStatus::Cancelled], true)) {
            throw new DomainRuleException('Esta partida não pode ser cancelada.');
        }
        $event->update(['status' => EventStatus::Cancelled]);
        foreach ($event->participants()->whereNotNull('user_id')->whereIn('status', ['approved', 'confirmed', 'requested', 'waitlist'])->with('user')->get() as $p) {
            $p->user?->notify(new EventCancelled($event));
        }

        return redirect()->route('organizer.dashboard')->with('success', 'Partida cancelada e participantes avisados.');
    }

    public function duplicate(Event $event)
    {
        Gate::authorize('own', $event);

        return redirect()->route('organizer.events.create', ['from' => $event->uuid]);
    }

    private function resolveVenue(array $d, int $userId): Venue
    {
        $lat = round((float) $d['lat'], 7);
        $lng = round((float) $d['lng'], 7);

        // Reaproveita local idêntico (mesmo nome a ~30m) para histórico por quadra
        $existing = Venue::where('name', $d['venue_name'])
            ->whereBetween('lat', [$lat - 0.0003, $lat + 0.0003])
            ->whereBetween('lng', [$lng - 0.0003, $lng + 0.0003])->first();
        if ($existing) {
            $existing->fill(array_filter(['address' => $d['venue_address'] ?? null, 'city' => $d['venue_city'] ?? null]))->save();

            return $existing;
        }

        return Venue::create(['created_by' => $userId, 'name' => $d['venue_name'], 'address' => $d['venue_address'] ?? null,
            'city' => $d['venue_city'] ?? null, 'lat' => $lat, 'lng' => $lng]);
    }

    private function eventAttributes(array $d, Venue $venue): array
    {
        $starts = Carbon::parse("{$d['date']} {$d['start_time']}");
        $ends = ! empty($d['end_time']) ? Carbon::parse("{$d['date']} {$d['end_time']}") : null;
        if ($ends && $ends->lte($starts)) {
            $ends->addDay(); // termina depois da meia-noite
        }

        return [
            'sport_id' => $d['sport_id'], 'venue_id' => $venue->id, 'title' => $d['title'],
            'description' => $d['description'] ?? null, 'rules' => $d['rules'] ?? null,
            'starts_at' => $starts, 'ends_at' => $ends,
            'max_participants' => $d['max_participants'], 'players_per_team' => $d['players_per_team'],
            'game_minutes' => $d['game_minutes'] ?? null,
            'price_cents' => Money::toCents($d['price'] ?? 0), 'pix_key' => ($d['pix_key'] ?? null) ?: null, 'skill_level' => $d['skill_level'],
            'visibility' => $d['visibility'], 'auto_approve' => (bool) ($d['auto_approve'] ?? false),
            'lat' => $venue->lat, 'lng' => $venue->lng,
        ];
    }

    private function assertVisibility($user, string $visibility): void
    {
        if ($visibility === 'private' && ! $this->plans->can($user, 'private_events')) {
            throw new DomainRuleException('Partidas privadas são um recurso dos planos pagos.');
        }
    }
}
