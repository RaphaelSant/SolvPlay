<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cronômetro regressivo por jogo. `events.game_minutes` é a duração padrão (null = sem
 * cronômetro); cada jogo copia a duração e controla pausas (paused_at + paused_seconds).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedTinyInteger('game_minutes')->nullable()->default(10)->after('players_per_team');
        });
        Schema::table('games', function (Blueprint $table) {
            $table->unsignedInteger('duration_seconds')->nullable()->after('away_score');
            $table->timestamp('paused_at')->nullable()->after('started_at');
            $table->unsignedInteger('paused_seconds')->default(0)->after('paused_at');
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn(['duration_seconds', 'paused_at', 'paused_seconds']));
        Schema::table('events', fn (Blueprint $table) => $table->dropColumn('game_minutes'));
    }
};
