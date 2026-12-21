<?php

namespace App\Http\Controllers\Admin;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\WebhookEvent;
use App\Services\Asaas\AsaasBillingService;
use App\Services\Asaas\ReconciliationService;
use App\Services\AuditLogger;
use App\Support\Document;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class FinanceController extends Controller
{
    /** Período a partir de ?from=&to= ou ?range=7|30|90|365 (padrão 30 dias). */
    public static function period(Request $request): array
    {
        $from = $request->date('from');
        $to = $request->date('to');
        if (! $from || ! $to) {
            $days = (int) $request->input('range', 30);
            $days = in_array($days, [7, 30, 90, 365], true) ? $days : 30;
            $to = now();
            $from = now()->subDays($days - 1);
        }
        if ($from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        return [Carbon::parse($from)->startOfDay(), Carbon::parse($to)->endOfDay()];
    }

    public function index(Request $request)
    {
        [$from, $to] = self::period($request);
        $base = Payment::whereBetween('created_at', [$from, $to]);

        $byStatus = (clone $base)->selectRaw('status, count(*) c, sum(value_cents) total')->groupBy('status')->get()->keyBy('status');
        $byType = (clone $base)->whereIn('status', ['confirmed', 'received'])->selectRaw('billing_type, count(*) c, sum(value_cents) total')->groupBy('billing_type')->get();
        $byMonth = Payment::whereIn('status', ['confirmed', 'received'])->where('paid_at', '>=', now()->subMonths(11)->startOfMonth())
            ->selectRaw("date_format(paid_at, '%Y-%m') m, sum(value_cents) total, sum(coalesce(fee_cents,0)) fees")->groupBy('m')->orderBy('m')->get();

        return view('admin.finance.index', compact('from', 'to', 'byStatus', 'byType', 'byMonth') + [
            'statuses' => PaymentStatus::cases(),
            'totals' => [
                'received' => (clone $base)->whereIn('status', ['confirmed', 'received'])->sum('value_cents'),
                'net' => (clone $base)->whereIn('status', ['confirmed', 'received'])->sum(DB::raw('coalesce(net_value_cents, value_cents)')),
                'fees' => (clone $base)->whereIn('status', ['confirmed', 'received'])->sum(DB::raw('coalesce(fee_cents,0)')),
                'pending' => (clone $base)->where('status', 'pending')->sum('value_cents'),
                'overdue' => (clone $base)->where('status', 'overdue')->sum('value_cents'),
                'refunded' => (clone $base)->where('status', 'refunded')->sum('value_cents'),
            ],
            'webhookFailures' => WebhookEvent::where('status', 'failed')->count(),
        ]);
    }

    private function filtered(Request $request): array
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],          // nome / e-mail
            'document' => ['nullable', 'string', 'max:20'],    // CPF/CNPJ
            'charge' => ['nullable', 'string', 'max:60'],      // id da cobrança Asaas / uuid
            'status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'billing_type' => ['nullable', 'in:PIX,BOLETO,CREDIT_CARD,UNDEFINED'],
            'plan' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $q = Payment::query()->with(['user:id,name,email', 'plan:id,name']);
        if (! empty($f['q'])) {
            $t = '%'.addcslashes($f['q'], '%_').'%';
            $q->where(fn (Builder $w) => $w->where('payer_name', 'like', $t)
                ->orWhereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', $t)->orWhere('email', 'like', $t)));
        }
        if (! empty($f['document'])) {
            $q->where('payer_document_hash', Document::hash($f['document']));
        }
        if (! empty($f['charge'])) {
            $c = trim($f['charge']);
            $q->where(fn ($w) => $w->where('asaas_payment_id', $c)->orWhere('uuid', $c));
        }
        foreach (['status' => 'status', 'billing_type' => 'billing_type', 'plan' => 'plan_id'] as $k => $col) {
            if (! empty($f[$k])) {
                $q->where($col, $f[$k]);
            }
        }
        if (! empty($f['from'])) {
            $q->where('created_at', '>=', Carbon::parse($f['from'])->startOfDay());
        }
        if (! empty($f['to'])) {
            $q->where('created_at', '<=', Carbon::parse($f['to'])->endOfDay());
        }

        return [$q, $f];
    }

    public function transactions(Request $request)
    {
        [$q, $f] = $this->filtered($request);
        $sum = (clone $q)->reorder()->selectRaw('count(*) c, sum(value_cents) total, sum(coalesce(net_value_cents,0)) net, sum(coalesce(fee_cents,0)) fees')->first();

        return view('admin.finance.transactions', [
            'payments' => $q->latest()->paginate(30)->withQueryString(),
            'f' => $f, 'sum' => $sum,
            'plans' => Plan::orderBy('sort')->get(['id', 'name']),
            'statuses' => PaymentStatus::cases(),
        ]);
    }

    public function export(Request $request, AuditLogger $audit)
    {
        [$q, $f] = $this->filtered($request);
        $audit->log('admin.finance.exported', null, [], [], ['filters' => $f]);
        $format = $request->input('format') === 'xls' ? 'xls' : 'csv';
        $cols = ['ID local', 'ID Asaas', 'Data', 'Vencimento', 'Pago em', 'Usuário', 'E-mail', 'Plano', 'Forma', 'Status', 'Valor', 'Líquido', 'Taxa', 'Ambiente'];
        $row = fn (Payment $p) => [$p->uuid, $p->asaas_payment_id, $p->created_at->format('d/m/Y H:i'), $p->due_date?->format('d/m/Y'),
            $p->paid_at?->format('d/m/Y H:i'), $p->user?->name ?? $p->payer_name, $p->user?->email, $p->plan?->name, $p->billing_type,
            $p->status->label(), number_format($p->value_cents / 100, 2, ',', ''), $p->net_value_cents !== null ? number_format($p->net_value_cents / 100, 2, ',', '') : '',
            $p->fee_cents !== null ? number_format($p->fee_cents / 100, 2, ',', '') : '', $p->environment];
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;

        return response()->streamDownload(function () use ($q, $cols, $row, $safe, $format) {
            $out = fopen('php://output', 'w');
            if ($format === 'xls') {
                // Planilha HTML compatível com Excel
                fwrite($out, '<html><head><meta charset="UTF-8"></head><body><table border="1"><tr>');
                foreach ($cols as $c) {
                    fwrite($out, '<th>'.e($c).'</th>');
                }
                fwrite($out, '</tr>');
                $q->latest()->chunk(500, function ($chunk) use ($out, $row) {
                    foreach ($chunk as $p) {
                        fwrite($out, '<tr>'.implode('', array_map(fn ($v) => '<td>'.e((string) $v).'</td>', $row($p))).'</tr>');
                    }
                });
                fwrite($out, '</table></body></html>');
            } else {
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $cols, ';');
                $q->latest()->chunk(500, function ($chunk) use ($out, $row, $safe) {
                    foreach ($chunk as $p) {
                        fputcsv($out, array_map($safe, $row($p)), ';');
                    }
                });
            }
            fclose($out);
        }, 'transacoes-solvplay-'.now()->format('Ymd-His').'.'.$format, [
            'Content-Type' => $format === 'xls' ? 'application/vnd.ms-excel; charset=UTF-8' : 'text/csv; charset=UTF-8',
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load(['user', 'plan', 'subscription.plan']);

        return view('admin.finance.show', [
            'payment' => $payment,
            'webhooks' => $payment->asaas_payment_id ? WebhookEvent::where('resource_id', $payment->asaas_payment_id)->orderBy('id')->get() : collect(),
            'audit' => \App\Models\AuditLog::where('subject_type', Payment::class)->where('subject_id', $payment->id)->latest('created_at')->get(),
        ]);
    }

    public function sync(Payment $payment, AsaasBillingService $billing, AuditLogger $audit)
    {
        $before = $payment->status->value;
        $payment = $billing->sync($payment);
        $audit->log('admin.finance.synced', $payment, ['status' => $before], ['status' => $payment->status->value]);

        return back()->with('success', 'Cobrança sincronizada com o Asaas: '.$payment->status->label().'.');
    }

    public function subscriptions(Request $request)
    {
        $f = $request->validate([
            'status' => ['nullable', Rule::enum(SubscriptionStatus::class)],
            'q' => ['nullable', 'string', 'max:120'],
            'plan' => ['nullable', 'integer'],
        ]);
        $q = Subscription::with(['user:id,name,email', 'plan:id,name']);
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['plan'])) {
            $q->where('plan_id', $f['plan']);
        }
        if (! empty($f['q'])) {
            $t = '%'.addcslashes($f['q'], '%_').'%';
            $q->where(fn ($w) => $w->whereHas('user', fn ($u) => $u->withTrashed()->where('name', 'like', $t)->orWhere('email', 'like', $t))
                ->orWhere('asaas_subscription_id', $f['q']));
        }

        return view('admin.finance.subscriptions', [
            'subs' => $q->latest()->paginate(30)->withQueryString(), 'f' => $f,
            'counts' => Subscription::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status'),
            'plans' => Plan::orderBy('sort')->get(['id', 'name']),
        ]);
    }

    public function cancelSubscription(Subscription $subscription, AsaasBillingService $billing, AuditLogger $audit)
    {
        $before = $subscription->status->value;
        $billing->cancelSubscription($subscription, 'Cancelada pelo administrador');
        $audit->log('admin.subscription.cancelled', $subscription, ['status' => $before], ['status' => 'cancelled']);

        return back()->with('success', 'Assinatura cancelada.');
    }

    public function reconcile(ReconciliationService $service, AuditLogger $audit)
    {
        $r = $service->run();
        $audit->log('admin.finance.reconciled', null, [], $r);

        return back()->with('success', "Conciliação concluída: {$r['synced']} consultadas, {$r['changed']} alteradas, {$r['imported']} importadas, {$r['webhooks_retried']} webhooks reprocessados, {$r['downgraded']} planos expirados, {$r['errors']} erros.");
    }

    public function webhooks(Request $request)
    {
        $status = $request->validate(['status' => ['nullable', 'in:received,processed,ignored,failed']])['status'] ?? null;

        return view('admin.finance.webhooks', [
            'events' => WebhookEvent::when($status, fn ($q) => $q->where('status', $status))->latest()->paginate(40)->withQueryString(),
            'status' => $status,
        ]);
    }
}
