<?php

use App\Enums\Role;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventReminder;
use App\Services\Asaas\ReconciliationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

Artisan::command('solvplay:create-superadmin {--email=} {--name=} {--password=}', function () {
    $email = $this->option('email') ?: text('E-mail do superadministrador', required: true);
    $name = $this->option('name') ?: text('Nome', default: 'Administrador SolvPlay');
    $pass = $this->option('password') ?: password('Senha (mín. 8, letras e números)', required: true);

    $v = Validator::make(compact('email', 'name', 'pass'), ['email' => 'required|email', 'name' => 'required|min:3', 'pass' => ['required', Password::defaults()]]);
    if ($v->fails()) {
        $this->error(implode(' ', $v->errors()->all()));

        return 1;
    }

    $user = User::withTrashed()->firstOrNew(['email' => mb_strtolower($email)]);
    $user->fill(['name' => $name, 'password' => $pass, 'lgpd_consent_at' => now()]);
    $user->role = Role::Superadmin;
    $user->is_blocked = false;
    $user->email_verified_at ??= now();
    $user->deleted_at = null;
    $user->save();
    $this->info("Superadministrador pronto: {$user->email}");
})->purpose('Cria ou promove o superadministrador do SolvPlay');

Artisan::command('solvplay:asaas-reconcile', function (ReconciliationService $service) {
    $r = $service->run();
    $this->table(array_keys($r), [array_values($r)]);
})->purpose('Concilia cobranças com o Asaas e expira planos vencidos');

Artisan::command('solvplay:event-reminders', function () {
    $count = 0;
    $events = Event::with(['venue', 'participants.user'])
        ->whereIn('status', ['open', 'full'])
        ->whereBetween('starts_at', [now()->addDay()->startOfHour(), now()->addDay()->endOfHour()])->get();
    foreach ($events as $e) {
        foreach ($e->participants->whereIn('status.value', ['approved', 'confirmed']) as $p) {
            $p->user?->notify(new EventReminder($e));
            $count++;
        }
    }
    $this->info("{$count} lembretes enviados.");
})->purpose('Avisa participantes das partidas que começam em 24h');

Schedule::command('solvplay:asaas-reconcile')->everyThirtyMinutes()->withoutOverlapping();
Schedule::command('solvplay:event-reminders')->hourly()->withoutOverlapping();
Schedule::command('queue:prune-failed --hours=168')->daily();
