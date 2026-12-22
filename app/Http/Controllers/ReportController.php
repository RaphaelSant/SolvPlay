<?php

namespace App\Http\Controllers;

use App\Models\EventReport;
use App\Services\PlanFeatureService;

class ReportController extends Controller
{
    public function show(EventReport $report, PlanFeatureService $plans)
    {
        abort_unless(\App\Models\FeatureFlag::isOn('public_reports') || auth()->check(), 403, 'Entre na sua conta para ver este relatório.');
        $report->increment('views');
        $report->load('event.organizer');
        // Relatório completo (curiosidades e imagem) é recurso premium do organizador
        $premium = $plans->can($report->event->organizer, 'advanced_report');

        return view('reports.show', ['report' => $report, 'r' => $report->payload, 'premium' => $premium,
            'shareUrl' => route('reports.show', $report), 'feedback' => $this->feedbackContext($report->event)]);
    }

    /** O que mostrar de avaliação para quem está vendo o relatório. */
    private function feedbackContext(\App\Models\Event $event): array
    {
        $user = auth()->user();
        if (! $user || $event->status !== \App\Enums\EventStatus::Finished) {
            return ['manager' => false, 'player' => false];
        }
        $mine = \App\Models\Feedback::where('event_id', $event->id)->where('user_id', $user->id)->first();
        $manager = \Illuminate\Support\Facades\Gate::forUser($user)->allows('manage', $event);
        $player = ! $manager && $event->participants()->where('user_id', $user->id)
            ->whereIn('status', \App\Enums\ParticipantStatus::occupying())->exists();
        $players = \App\Models\Feedback::where('event_id', $event->id)->where('role', 'player')->with('user:id,name')->latest()->get();

        return [
            'manager' => $manager, 'player' => $player, 'given' => (bool) $mine, 'my_score' => $mine?->score,
            'players_avg' => $players->count() ? round($players->avg('score'), 1) : null,
            'players_count' => $players->count(),
            'comments' => $manager ? $players->filter(fn ($f) => $f->comment)->take(20)
                ->map(fn ($f) => ['name' => \Illuminate\Support\Str::before($f->user?->name ?? 'Jogador', ' '), 'score' => $f->score, 'comment' => $f->comment])->values()->all() : [],
        ];
    }
}
