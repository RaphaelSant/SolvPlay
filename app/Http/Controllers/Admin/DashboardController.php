<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Asaas\AsaasConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request, AsaasConfig $asaas)
    {
        [$from, $to] = FinanceController::period($request);
        $paid = [PaymentStatus::Confirmed->value, PaymentStatus::Received->value];
        $inPeriod = fn () => Payment::whereBetween(DB::raw('coalesce(paid_at, created_at)'), [$from, $to]);

        $mrr = Subscription::where('subscriptions.status', 'active')->sum(DB::raw("case when cycle = 'YEARLY' then value_cents / 12 else value_cents end"));

        // série diária de faturamento no período
        $series = Payment::whereIn('status', $paid)->whereBetween('paid_at', [$from, $to])
            ->selectRaw('date(paid_at) d, sum(value_cents) total, sum(coalesce(net_value_cents, value_cents)) net')
            ->groupBy('d')->orderBy('d')->get()->keyBy('d');
        $labels = $gross = $net = [];
        for ($d = $from->copy(); $d->lte($to) && count($labels) < 370; $d->addDay()) {
            $k = $d->toDateString();
            $labels[] = $d->format('d/m');
            $gross[] = round(($series[$k]->total ?? 0) / 100, 2);
            $net[] = round(($series[$k]->net ?? 0) / 100, 2);
        }

        $signups = User::whereBetween('created_at', [$from, $to])->selectRaw('date(created_at) d, count(*) c')->groupBy('d')->pluck('c', 'd');

        $orgScores = \App\Models\Feedback::where('role', 'organizer')->whereBetween('created_at', [$from, $to])->pluck('score');
        $stars = \App\Models\Feedback::where('role', 'player')->whereBetween('created_at', [$from, $to]);

        return view('admin.dashboard', [
            'from' => $from, 'to' => $to,
            'asaasConfigured' => $asaas->isConfigured(), 'asaasEnv' => $asaas->environment(),
            'kpis' => [
                'users' => User::count(),
                'new_users' => User::whereBetween('created_at', [$from, $to])->count(),
                'organizers' => User::where('role', 'organizer')->count(),
                'events_active' => Event::whereIn('status', ['open', 'full', 'in_progress'])->count(),
                'events_period' => Event::whereBetween('created_at', [$from, $to])->count(),
                'events_finished' => Event::where('status', 'finished')->whereBetween('finished_at', [$from, $to])->count(),
                'revenue' => (clone $inPeriod())->whereIn('status', $paid)->sum('value_cents'),
                'net' => (clone $inPeriod())->whereIn('status', $paid)->sum(DB::raw('coalesce(net_value_cents, value_cents)')),
                'fees' => (clone $inPeriod())->whereIn('status', $paid)->sum(DB::raw('coalesce(fee_cents, 0)')),
                'pending' => Payment::where('status', 'pending')->sum('value_cents'),
                'overdue' => Payment::where('status', 'overdue')->sum('value_cents'),
                'refunded' => (clone $inPeriod())->where('status', 'refunded')->sum('value_cents'),
                'mrr' => (int) $mrr,
                'nps' => \App\Models\Feedback::nps($orgScores), 'nps_count' => $orgScores->count(),
                'stars' => round((float) (clone $stars)->avg('score'), 1), 'stars_count' => (clone $stars)->count(),
                'subs_active' => Subscription::where('status', 'active')->count(),
                'subs_overdue' => Subscription::where('status', 'overdue')->count(),
                'subs_cancelled' => Subscription::where('status', 'cancelled')->whereBetween('cancelled_at', [$from, $to])->count(),
            ],
            'chart' => ['labels' => $labels, 'gross' => $gross, 'net' => $net],
            'signupTotal' => $signups->sum(),
            'byPlan' => Subscription::where('subscriptions.status', 'active')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')
                ->selectRaw('plans.name, count(*) c')->groupBy('plans.name')->pluck('c', 'name'),
            'bySport' => Event::join('sports', 'sports.id', '=', 'events.sport_id')->whereBetween('events.created_at', [$from, $to])
                ->selectRaw('sports.name, count(*) c')->groupBy('sports.name')->orderByDesc('c')->limit(6)->pluck('c', 'name'),
            'recentPayments' => Payment::with('user:id,name,email')->latest()->limit(8)->get(),
        ]);
    }
}
