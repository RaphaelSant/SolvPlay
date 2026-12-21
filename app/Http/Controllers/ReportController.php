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
            'shareUrl' => route('reports.show', $report)]);
    }
}
