<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Sport;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function create()
    {
        abort_unless(\App\Models\FeatureFlag::isOn('registrations'), 503, 'Cadastros temporariamente fechados.');
        return view('auth.register', ['sports' => Sport::active()->get()]);
    }

    public function store(Request $request)
    {
        abort_unless(\App\Models\FeatureFlag::isOn('registrations'), 503, 'Cadastros temporariamente fechados.');
        $data = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:20'],
            'city' => ['nullable', 'string', 'max:120'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in([Role::Player->value, Role::Organizer->value])],
            'preferred_sports' => ['nullable', 'array'],
            'preferred_sports.*' => ['integer', 'exists:sports,id'],
            'lgpd' => ['accepted'],
            'marketing_opt_in' => ['nullable', 'boolean'],
        ], ['lgpd.accepted' => 'É necessário aceitar os Termos de Uso e a Política de Privacidade.']);

        $user = new User([
            'name' => $data['name'],
            'email' => mb_strtolower($data['email']),
            'phone' => $data['phone'] ?? null,
            'city' => $data['city'] ?? null,
            'password' => $data['password'],
            'preferred_sports' => $data['preferred_sports'] ?? [],
            'lgpd_consent_at' => now(),
            'marketing_opt_in' => (bool) ($data['marketing_opt_in'] ?? false),
        ]);
        $user->role = Role::from($data['role']);
        $user->save();

        event(new Registered($user));
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route($user->isOrganizer() ? 'organizer.dashboard' : 'home')
            ->with('success', 'Bem-vindo ao SolvPlay, '.strtok($user->name, ' ').'! 🎉');
    }
}
