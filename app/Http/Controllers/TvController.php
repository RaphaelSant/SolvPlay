<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\TvPairing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Conectar uma TV ao telão: a TV abre /tv e mostra código + QR; o organizador lê no celular
 * (ou digita o código no painel) e escolhe a partida. A TV só descobre o link pelo segredo
 * guardado na própria sessão, então saber o código não basta para ver o telão.
 */
class TvController extends Controller
{
    public function show(Request $request)
    {
        $pairing = $this->current($request);
        if (! $pairing || $pairing->expired() || $pairing->event_id) {
            $pairing = TvPairing::generate();
            $request->session()->put('tv_secret', $pairing->secret);
        }

        return view('tv.show', [
            'pairing' => $pairing,
            'pairUrl' => route('tv.pair', $pairing->code),
        ]);
    }

    public function status(Request $request)
    {
        $pairing = $this->current($request);
        if (! $pairing) {
            return response()->json(['status' => 'missing']);
        }
        if ($pairing->event_id && $pairing->event) {
            return response()->json(['status' => 'paired', 'url' => $pairing->event->liveShareUrl(tv: true)]);
        }

        return response()->json(['status' => $pairing->expired() ? 'expired' : 'pending']);
    }

    /** Celular do organizador: escolhe a partida para a TV. */
    public function pairForm(Request $request, ?string $code = null)
    {
        $user = $request->user();
        $events = $user->organizedEvents()->with(['sport', 'venue'])->whereIn('status', ['open', 'full', 'in_progress'])->get()
            ->merge($user->managedEvents()->with(['sport', 'venue'])->whereIn('status', ['open', 'full', 'in_progress'])->get())
            ->unique('id')->sortBy(fn ($e) => [$e->status->value === 'in_progress' ? 0 : 1, $e->starts_at])->values();

        return view('tv.pair', ['code' => TvPairing::normalize($code), 'events' => $events]);
    }

    public function pair(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
            'event' => ['required', 'string'],
        ]);
        $event = Event::where('uuid', $data['event'])->firstOrFail();
        Gate::authorize('manage', $event);

        $pairing = TvPairing::where('code', TvPairing::normalize($data['code']))->first();
        if (! $pairing || $pairing->expired()) {
            throw ValidationException::withMessages(['code' => 'Código inválido ou expirado. Recarregue a página na TV.']);
        }
        $event->liveShareUrl(); // garante o token
        $pairing->update(['event_id' => $event->id, 'paired_by' => $request->user()->id]);

        $msg = 'TV conectada! O telão de "'.$event->title.'" vai abrir nela em instantes.';
        if ($request->expectsJson()) {
            return response()->json(['message' => $msg]);
        }

        return redirect()->route('organizer.events.manage', $event)->with('success', $msg);
    }

    private function current(Request $request): ?TvPairing
    {
        $secret = $request->session()->get('tv_secret');

        return $secret ? TvPairing::with('event')->where('secret', $secret)->first() : null;
    }
}
