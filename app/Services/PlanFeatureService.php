<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Resolve o plano efetivo do usuário e aplica limites e recursos premium. */
class PlanFeatureService
{
    public function freePlan(): Plan
    {
        return once(fn () => Plan::where('kind', 'free')->orderBy('sort')->first()
            ?? new Plan(['slug' => 'free', 'name' => 'Grátis', 'kind' => 'free', 'price_cents' => 0,
                'limits' => ['max_events_month' => 4, 'max_participants' => 20, 'max_active_events' => 2], 'features' => []]));
    }

    public function effectivePlan(User $user): Plan
    {
        if ($user->isSuperadmin()) {
            return new Plan(['slug' => 'staff', 'name' => 'Staff', 'kind' => 'subscription', 'price_cents' => 0,
                'limits' => array_fill_keys(array_keys(Plan::LIMITS), 0),
                'features' => array_fill_keys(array_keys(Plan::FEATURES), true)]);
        }
        $plan = $user->plan;
        if ($plan && $plan->active && (! $user->plan_expires_at || $user->plan_expires_at->isFuture())) {
            return $plan;
        }

        return $this->freePlan();
    }

    public function can(User $user, string $feature): bool
    {
        return $this->effectivePlan($user)->hasFeature($feature);
    }

    public function limit(User $user, string $key): int
    {
        return $this->effectivePlan($user)->limit($key);
    }

    /** Lança exceção se o organizador não puder criar outra partida. */
    public function assertCanCreateEvent(User $user, int $maxParticipants): void
    {
        $plan = $this->effectivePlan($user);

        $monthly = $plan->limit('max_events_month');
        if ($monthly > 0) {
            $count = $user->organizedEvents()->where('created_at', '>=', now()->startOfMonth())->count();
            if ($count >= $monthly) {
                throw new DomainRuleException("Seu plano {$plan->name} permite {$monthly} partidas por mês. Faça upgrade para criar mais.");
            }
        }

        $active = $plan->limit('max_active_events');
        if ($active > 0) {
            $count = $user->organizedEvents()->whereIn('status', [EventStatus::Open->value, EventStatus::Full->value, EventStatus::InProgress->value])->count();
            if ($count >= $active) {
                throw new DomainRuleException("Seu plano {$plan->name} permite {$active} partidas ativas ao mesmo tempo.");
            }
        }

        $maxP = $plan->limit('max_participants');
        if ($maxP > 0 && $maxParticipants > $maxP) {
            throw new DomainRuleException("Seu plano {$plan->name} permite até {$maxP} participantes por partida.");
        }
    }
}
