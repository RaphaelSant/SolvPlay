<?php

namespace Database\Seeders;

use App\Models\FeatureFlag;
use Illuminate\Database\Seeder;

class FeatureFlagSeeder extends Seeder
{
    public function run(): void
    {
        $flags = [
            'registrations' => 'Novos cadastros abertos',
            'event_creation' => 'Criação de partidas',
            'payments' => 'Contratação de planos pagos',
            'public_reports' => 'Relatórios públicos por link',
        ];
        foreach ($flags as $key => $label) {
            FeatureFlag::firstOrCreate(['key' => $key], ['label' => $label, 'enabled' => true]);
        }
    }
}
