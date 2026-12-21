<?php

namespace App\Http\Controllers\Admin;

use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Sport;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::enum(EventStatus::class)],
            'sport' => ['nullable', 'integer'],
        ]);
        $q = Event::with(['sport', 'venue', 'organizer:id,name'])->withOccupancy();
        if (! empty($f['q'])) {
            $t = '%'.addcslashes($f['q'], '%_').'%';
            $q->where(fn ($w) => $w->where('title', 'like', $t)->orWhereHas('organizer', fn ($o) => $o->where('name', 'like', $t)));
        }
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['sport'])) {
            $q->where('sport_id', $f['sport']);
        }

        return view('admin.events.index', ['events' => $q->latest('starts_at')->paginate(25)->withQueryString(), 'f' => $f, 'sports' => Sport::orderBy('sort')->get()]);
    }

    public function cancel(Request $request, Event $event, AuditLogger $audit)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        $event->status = EventStatus::Cancelled;
        $audit->logChanges('admin.event.cancelled', $event, ['reason' => $reason]);
        $event->save();

        return back()->with('success', 'Partida cancelada pela moderação.');
    }
}
