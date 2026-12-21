<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\AuditLogger;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

class PlanController extends Controller
{
    public function index()
    {
        return view('admin.plans.index', ['plans' => Plan::withCount(['subscriptions as active_subs' => fn ($q) => $q->where('status', 'active')])->orderBy('sort')->get()]);
    }

    public function create()
    {
        return view('admin.plans.form', ['plan' => new Plan(['kind' => 'subscription', 'billing_cycle' => 'MONTHLY', 'active' => true, 'limits' => [], 'features' => [], 'duration_days' => 30])]);
    }

    public function store(Request $request, AuditLogger $audit)
    {
        $plan = Plan::create($this->data($request));
        $audit->log('admin.plan.created', $plan, [], $plan->toArray());
        Cache::forget('plan.free');

        return redirect()->route('admin.plans.index')->with('success', 'Plano criado.');
    }

    public function edit(Plan $plan)
    {
        return view('admin.plans.form', ['plan' => $plan]);
    }

    public function update(Request $request, Plan $plan, AuditLogger $audit)
    {
        $plan->fill($this->data($request, $plan));
        $audit->logChanges('admin.plan.updated', $plan);
        $plan->save();
        Cache::forget('plan.free');

        return redirect()->route('admin.plans.index')->with('success', 'Plano atualizado. Assinaturas existentes mantêm o valor contratado.');
    }

    private function data(Request $request, ?Plan $plan = null): array
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'slug' => ['required', 'alpha_dash', 'max:40', Rule::unique('plans', 'slug')->ignore($plan?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'kind' => ['required', 'in:free,subscription,one_time'],
            'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'billing_cycle' => ['nullable', 'in:MONTHLY,YEARLY'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'trial_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'limits' => ['array'],
            'limits.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'features' => ['array'],
        ]);
        $price = Money::toCents($d['price']);
        if ($d['kind'] !== 'free' && $price < 500) {
            abort(back()->withErrors(['price' => 'O Asaas exige valor mínimo de R$ 5,00 por cobrança.'])->withInput());
        }

        return [
            'name' => $d['name'], 'slug' => $d['slug'], 'description' => $d['description'] ?? null, 'kind' => $d['kind'],
            'price_cents' => $d['kind'] === 'free' ? 0 : $price,
            'billing_cycle' => $d['kind'] === 'subscription' ? ($d['billing_cycle'] ?? 'MONTHLY') : null,
            'duration_days' => $d['duration_days'] ?? 30, 'trial_days' => $d['trial_days'] ?? 0, 'sort' => $d['sort'] ?? 0,
            'limits' => collect(Plan::LIMITS)->mapWithKeys(fn ($l, $k) => [$k => (int) ($d['limits'][$k] ?? 0)])->all(),
            'features' => collect(Plan::FEATURES)->mapWithKeys(fn ($l, $k) => [$k => (bool) ($d['features'][$k] ?? false)])->all(),
            'highlight' => $request->boolean('highlight'),
            'active' => $request->boolean('active'),
        ];
    }
}
