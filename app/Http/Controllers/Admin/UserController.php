<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MatchStatsService;
use App\Support\Document;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'role' => ['nullable', Rule::enum(Role::class)],
            'status' => ['nullable', 'in:active,blocked,deleted'],
        ]);

        $q = User::query()->with('plan:id,name');
        if (($f['status'] ?? null) === 'deleted') {
            $q->onlyTrashed();
        } elseif (($f['status'] ?? null) === 'blocked') {
            $q->where('is_blocked', true);
        }
        if (! empty($f['role'])) {
            $q->where('role', $f['role']);
        }
        if (! empty($f['q'])) {
            $term = $f['q'];
            $digits = Document::digits($term);
            $q->where(function ($w) use ($term, $digits) {
                $w->where('name', 'like', '%'.addcslashes($term, '%_').'%')
                    ->orWhere('email', 'like', '%'.addcslashes($term, '%_').'%');
                if (strlen($digits) === 11 || strlen($digits) === 14) {
                    $w->orWhere('cpf_cnpj_hash', Document::hash($digits));
                }
            });
        }

        return view('admin.users.index', ['users' => $q->latest()->paginate(25)->withQueryString(), 'f' => $f]);
    }

    public function show(User $user, MatchStatsService $stats)
    {
        $user->load(['plan', 'subscriptions.plan', 'asaasCustomer']);

        return view('admin.users.show', [
            'user' => $user,
            'career' => $stats->careerStats($user),
            'payments' => $user->payments()->latest()->limit(20)->get(),
            'events' => $user->organizedEvents()->with('sport')->latest()->limit(10)->get(),
            'plans' => Plan::orderBy('sort')->get(),
            'audit' => \App\Models\AuditLog::where('subject_type', User::class)->where('subject_id', $user->id)->latest('created_at')->limit(15)->get(),
        ]);
    }

    public function update(Request $request, User $user, AuditLogger $audit)
    {
        $d = $request->validate([
            'role' => ['required', Rule::enum(Role::class)],
            'is_blocked' => ['nullable', 'boolean'],
            'blocked_reason' => ['nullable', 'string', 'max:255'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'plan_expires_at' => ['nullable', 'date'],
        ]);

        if ($user->id === $request->user()->id && ($d['role'] !== Role::Superadmin->value || $request->boolean('is_blocked'))) {
            return back()->with('error', 'Você não pode remover seu próprio acesso de superadministrador.');
        }

        $user->role = Role::from($d['role']);
        $user->is_blocked = $request->boolean('is_blocked');
        $user->blocked_reason = $user->is_blocked ? ($d['blocked_reason'] ?? null) : null;
        $user->plan_id = $d['plan_id'] ?? null;
        $user->plan_expires_at = $d['plan_expires_at'] ?? null;

        $audit->logChanges('admin.user.updated', $user);
        $user->save();

        return back()->with('success', 'Usuário atualizado.');
    }
}
