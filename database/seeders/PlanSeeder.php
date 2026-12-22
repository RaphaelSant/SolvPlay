<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $none = array_fill_keys(array_keys(Plan::FEATURES), false);
        $all = array_fill_keys(array_keys(Plan::FEATURES), true);

        Plan::updateOrCreate(['slug' => 'gratis'], [
            'name' => 'Grátis', 'description' => 'Para quem organiza a pelada da semana.', 'kind' => 'free',
            'price_cents' => 0, 'billing_cycle' => null, 'sort' => 0,
            'limits' => ['max_events_month' => 2, 'max_participants' => 20, 'max_active_events' => 2],
            'features' => $none,
        ]);
        Plan::updateOrCreate(['slug' => 'pro'], [
            'name' => 'Pro', 'description' => 'Relatórios completos, sorteio equilibrado e partidas privadas.', 'kind' => 'subscription',
            'price_cents' => 1990, 'billing_cycle' => 'MONTHLY', 'sort' => 1, 'highlight' => true,
            'limits' => ['max_events_month' => 30, 'max_participants' => 60, 'max_active_events' => 10],
            'features' => ['advanced_report' => true, 'balanced_draw' => true, 'private_events' => true, 'export_stats' => true, 'unlimited_history' => true, 'priority_listing' => false],
        ]);
        Plan::updateOrCreate(['slug' => 'organizador-plus'], [
            'name' => 'Organizador+', 'description' => 'Para ligas, escolinhas e arenas. Tudo ilimitado.', 'kind' => 'subscription',
            'price_cents' => 19900, 'billing_cycle' => 'YEARLY', 'sort' => 2, 'active' => false,
            'limits' => ['max_events_month' => 0, 'max_participants' => 0, 'max_active_events' => 0],
            'features' => $all,
        ]);
        Plan::updateOrCreate(['slug' => 'passe-30-dias'], [
            'name' => 'Passe 30 dias', 'description' => 'Pagamento único, todos os recursos Pro por 30 dias.', 'kind' => 'one_time',
            'price_cents' => 2490, 'billing_cycle' => null, 'duration_days' => 30, 'sort' => 3, 'active' => false,
            'limits' => ['max_events_month' => 30, 'max_participants' => 60, 'max_active_events' => 10],
            'features' => ['advanced_report' => true, 'balanced_draw' => true, 'private_events' => true, 'export_stats' => true, 'unlimited_history' => true, 'priority_listing' => false],
        ]);
    }
}
