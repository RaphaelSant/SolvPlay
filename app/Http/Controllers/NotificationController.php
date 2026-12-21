<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $items = $request->user()->notifications()->paginate(20);
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return view('notifications.index', ['items' => $items]);
    }

    public function count(Request $request)
    {
        $u = $request->user();

        return response()->json([
            'unread' => $u->unreadNotifications()->count(),
            'latest' => $u->unreadNotifications()->limit(5)->get()->map(fn ($n) => $n->data + ['id' => $n->id, 'ago' => $n->created_at->diffForHumans()]),
        ]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['ok' => true]) : back();
    }
}
