<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Feedback;
use Illuminate\Http\Request;

class FeedbackController extends Controller
{
    public function index(Request $request)
    {
        [$from, $to] = FinanceController::period($request);
        $base = fn (string $role) => Feedback::where('role', $role)->whereBetween('created_at', [$from, $to]);

        $org = $base('organizer')->get(['score', 'tags']);
        $tags = collect(Feedback::ORGANIZER_TAGS)->map(fn ($label, $key) => [
            'label' => $label, 'helped' => in_array($key, Feedback::HELPED, true),
            'count' => $org->filter(fn ($f) => in_array($key, $f->tags ?? [], true))->count(),
        ])->sortByDesc('count');

        $role = in_array($request->query('role'), ['organizer', 'player'], true) ? $request->query('role') : null;
        $list = Feedback::with(['event:id,uuid,title', 'user:id,name'])
            ->whereBetween('created_at', [$from, $to])
            ->when($role, fn ($q) => $q->where('role', $role))
            ->latest()->paginate(25)->withQueryString();

        return view('admin.feedback.index', [
            'from' => $from, 'to' => $to, 'role' => $role,
            'nps' => Feedback::nps($org->pluck('score')),
            'orgCount' => $org->count(),
            'promoters' => $org->where('score', '>=', 9)->count(),
            'detractors' => $org->where('score', '<=', 6)->count(),
            'starsAvg' => round((float) $base('player')->avg('score'), 1),
            'starsCount' => $base('player')->count(),
            'tags' => $tags,
            'list' => $list,
        ]);
    }
}
