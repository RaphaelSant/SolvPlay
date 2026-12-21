<?php

namespace App\Providers;

use App\Models\AuditLog;
use App\Models\EventParticipant;
use App\Models\GameEvent;
use App\Models\Plan;
use App\Services\PlanFeatureService;
use Carbon\Carbon;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PlanFeatureService::class);
    }

    public function boot(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        Carbon::setLocale('pt_BR');
        setlocale(LC_TIME, 'pt_BR.UTF-8', 'pt_BR', 'Portuguese_Brazil');

        Route::model('participant', EventParticipant::class);
        Route::model('play', GameEvent::class);
        Route::model('log', AuditLog::class);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        Paginator::defaultView('components.pagination');

        // Plano efetivo disponível em todas as views autenticadas
        View::composer('*', function ($view) {
            $req = request();
            $shared = $req->attributes->get('view.shared');
            if ($shared === null) {
                $user = auth()->user();
                $shared = [
                    'currentPlan' => $user ? app(PlanFeatureService::class)->effectivePlan($user) : null,
                    'unreadCount' => $user ? $user->unreadNotifications()->count() : 0,
                ];
                $req->attributes->set('view.shared', $shared);
            }
            $view->with($shared);
        });
    }
}
