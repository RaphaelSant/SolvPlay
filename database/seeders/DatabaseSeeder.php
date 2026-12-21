<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([SportSeeder::class, PlanSeeder::class, FeatureFlagSeeder::class]);

        // Dados de demonstração apenas em ambiente local
        if (app()->isLocal()) {
            $this->call(DemoSeeder::class);
        }
    }
}
