<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso: ->middleware('role:organizer,superadmin') */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if (! $user || ! $user->hasRole(...$roles)) {
            if ($user && in_array('organizer', $roles, true)) {
                return redirect()->route('profile.edit')->with('warning', 'Ative o modo organizador no seu perfil para criar e gerenciar partidas.');
            }
            abort(403, 'Acesso restrito.');
        }

        return $next($request);
    }
}
