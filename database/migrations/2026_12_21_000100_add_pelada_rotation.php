<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modo "pelada": o elenco dos times muda ao longo do evento (perdedor completa o time
 * incompleto). Por isso cada jogo guarda a escalação usada (game_lineups) e as trocas
 * aplicadas ao encerrar (games.rotation), para poder desfazê-las ao reabrir o jogo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_lineups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('event_participants')->cascadeOnDelete();
            $table->unique(['game_id', 'participant_id']);
            $table->index('participant_id');
        });

        Schema::table('games', function (Blueprint $table) {
            $table->json('rotation')->nullable()->after('winner_team_id');
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $table) => $table->dropColumn('rotation'));
        Schema::dropIfExists('game_lineups');
    }
};
