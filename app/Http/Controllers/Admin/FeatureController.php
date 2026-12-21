<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FeatureFlag;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class FeatureController extends Controller
{
    public function index()
    {
        return view('admin.features.index', [
            'flags' => FeatureFlag::orderBy('label')->get(),
            'grace' => Setting::get('billing_grace_days', 3),
            'dueDays' => Setting::get('billing_due_days', 3),
        ]);
    }

    public function update(Request $request, AuditLogger $audit)
    {
        $d = $request->validate([
            'flags' => ['array'],
            'billing_grace_days' => ['required', 'integer', 'min:0', 'max:30'],
            'billing_due_days' => ['required', 'integer', 'min:1', 'max:30'],
        ]);
        foreach (FeatureFlag::all() as $flag) {
            $flag->enabled = (bool) ($d['flags'][$flag->key] ?? false);
            $audit->logChanges('admin.feature.toggled', $flag);
            $flag->save();
        }
        foreach (['billing_grace_days', 'billing_due_days'] as $k) {
            if ((string) Setting::get($k) !== (string) $d[$k]) {
                $audit->log('admin.setting.updated', null, [$k => Setting::get($k)], [$k => $d[$k]]);
                Setting::put($k, (string) $d[$k], false, $request->user()->id);
            }
        }

        return back()->with('success', 'Configurações salvas.');
    }
}
