<?php

namespace Database\Seeders;

use App\Models\Sport;
use Illuminate\Database\Seeder;

class SportSeeder extends Seeder
{
    public function run(): void
    {
        $sports = [
            ['futebol', 'Futebol', '⚽', '#16A34A', 11, 'gol', 'gols'],
            ['society', 'Society', '🥅', '#15803D', 7, 'gol', 'gols'],
            ['futsal', 'Futsal', '👟', '#12649E', 5, 'gol', 'gols'],
            ['volei', 'Vôlei', '🏐', '#F17A1C', 6, 'ponto', 'pontos'],
            ['volei-praia', 'Vôlei de praia', '🏖️', '#EAB308', 2, 'ponto', 'pontos'],
            ['futevolei', 'Futevôlei', '🦶', '#D97706', 2, 'ponto', 'pontos'],
            ['basquete', 'Basquete', '🏀', '#EA580C', 5, 'ponto', 'pontos'],
            ['handebol', 'Handebol', '🤾', '#7C3AED', 7, 'gol', 'gols'],
            ['beach-tennis', 'Beach tennis', '🎾', '#0EA5E9', 2, 'game', 'games'],
            ['outros', 'Outros', '🏅', '#0B2D47', 5, 'ponto', 'pontos'],
        ];
        foreach ($sports as $i => [$slug, $name, $emoji, $color, $ppt, $label, $plural]) {
            Sport::updateOrCreate(['slug' => $slug], [
                'name' => $name, 'emoji' => $emoji, 'color' => $color, 'default_players_per_team' => $ppt,
                'score_label' => $label, 'score_label_plural' => $plural, 'sort' => $i, 'active' => true,
            ]);
        }
    }
}
