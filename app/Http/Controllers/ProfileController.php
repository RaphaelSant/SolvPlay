<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Sport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Asaas\AsaasBillingService;
use App\Services\MatchStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(User $user, MatchStatsService $stats)
    {
        abort_if($user->is_blocked || $user->isSuperadmin(), 404);

        return view('profile.show', [
            'player' => $user,
            'career' => $stats->careerStats($user),
            'sports' => Sport::whereIn('id', $user->preferred_sports ?? [])->get(),
            'organized' => $user->organizedEvents()->where('status', 'finished')->count(),
        ]);
    }

    public function edit(Request $request)
    {
        return view('profile.edit', ['user' => $request->user(), 'sports' => Sport::active()->get()]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:280'],
            'preferred_sports' => ['nullable', 'array'],
            'preferred_sports.*' => ['integer', 'exists:sports,id'],
            'marketing_opt_in' => ['nullable', 'boolean'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:max_width=10000,max_height=10000'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        if ($request->hasFile('avatar')) {
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            $data['avatar_path'] = $request->file('avatar')->storeAs('avatars', Str::random(40).'.'.$request->file('avatar')->extension(), 'public');
        }
        unset($data['avatar']);
        $data['marketing_opt_in'] = $request->boolean('marketing_opt_in');
        $data['preferred_sports'] = $data['preferred_sports'] ?? [];
        $data['email'] = mb_strtolower($data['email']);

        $user->fill($data)->save();

        return back()->with('success', 'Perfil atualizado.');
    }

    public function password(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        $request->user()->update(['password' => $request->password]);

        return back()->with('success', 'Senha alterada.');
    }

    public function becomeOrganizer(Request $request)
    {
        $user = $request->user();
        if ($user->role === Role::Player) {
            $user->role = Role::Organizer;
            $user->save();
        }

        return redirect()->route('organizer.dashboard')->with('success', 'Modo organizador ativado! Crie sua primeira partida.');
    }

    /** LGPD — portabilidade: exporta todos os dados pessoais do titular em JSON. */
    public function export(Request $request)
    {
        $u = $request->user()->load(['participations.event:id,title,starts_at', 'organizedEvents:id,organizer_id,title,starts_at,status', 'subscriptions.plan:id,name', 'payments']);
        $data = [
            'gerado_em' => now()->toIso8601String(),
            'conta' => $u->only(['name', 'email', 'phone', 'city', 'bio', 'role', 'created_at', 'lgpd_consent_at', 'marketing_opt_in']) + ['cpf_cnpj' => $u->cpf_cnpj],
            'participacoes' => $u->participations->map(fn ($p) => ['partida' => $p->event?->title, 'data' => $p->event?->starts_at, 'status' => $p->status->value, 'check_in' => $p->checked_in_at]),
            'partidas_organizadas' => $u->organizedEvents->map->only(['title', 'starts_at', 'status']),
            'assinaturas' => $u->subscriptions->map(fn ($s) => ['plano' => $s->plan?->name, 'status' => $s->status->value, 'criada' => $s->created_at]),
            'pagamentos' => $u->payments->map(fn ($p) => ['valor' => $p->value_cents / 100, 'status' => $p->status->value, 'vencimento' => $p->due_date, 'pago_em' => $p->paid_at]),
            'notificacoes' => $u->notifications()->limit(500)->get()->map(fn ($n) => $n->data + ['em' => $n->created_at]),
        ];

        return response()->streamDownload(fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)), 'solvplay-meus-dados.json', ['Content-Type' => 'application/json']);
    }

    /**
     * LGPD — eliminação: cancela assinatura e anonimiza dados pessoais. Registros
     * financeiros são mantidos (obrigação legal/fiscal), desvinculados da identidade.
     */
    public function destroy(Request $request, AsaasBillingService $billing, AuditLogger $audit)
    {
        $request->validate(['password' => ['required', 'current_password']]);
        $user = $request->user();
        abort_if($user->isSuperadmin(), 403, 'A conta do superadministrador não pode ser excluída por aqui.');

        foreach ($user->subscriptions()->whereIn('status', ['active', 'pending', 'overdue'])->get() as $sub) {
            try {
                $billing->cancelSubscription($sub, 'Conta excluída pelo titular');
            } catch (\Throwable) {
                $sub->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_reason' => 'Conta excluída (falha ao cancelar no Asaas)']);
            }
        }
        if ($user->avatar_path) {
            Storage::disk('public')->delete($user->avatar_path);
        }
        $audit->log('user.self_deleted', $user);

        $user->forceFill([
            'name' => 'Usuário removido', 'email' => 'removido+'.$user->id.'@solvplay.invalid',
            'phone' => null, 'cpf_cnpj' => null, 'cpf_cnpj_hash' => null, 'bio' => null, 'city' => null,
            'lat' => null, 'lng' => null, 'avatar_path' => null, 'password' => Hash::make(Str::random(40)),
            'marketing_opt_in' => false, 'remember_token' => null,
        ])->save();
        $user->notifications()->delete();
        $user->delete(); // soft delete

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Sua conta foi excluída e seus dados pessoais anonimizados.');
    }
}
