<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Substituições durante o jogo e tempo exato dos lances.
 *  - game_events.second: tempo de jogo (s) no momento do lance, descontando pausas.
 *  - game_lineups.subbed_in_at / subbed_out_at: quem entrou/saiu no meio do jogo.
 *  - event_participants.left_at: jogador que foi embora (sai dos times e do rodízio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_events', function (Blueprint $table) {
            $table->unsignedInteger('second')->nullable()->after('minute');
        });
        Schema::table('game_lineups', function (Blueprint $table) {
            $table->timestamp('subbed_in_at')->nullable();
            $table->timestamp('subbed_out_at')->nullable();
        });
        Schema::table('event_participants', function (Blueprint $table) {
            $table->timestamp('left_at')->nullable()->after('arrival_order');
        });
    }

    public function down(): void
    {
        Schema::table('event_participants', fn (Blueprint $table) => $table->dropColumn('left_at'));
        Schema::table('game_lineups', fn (Blueprint $table) => $table->dropColumn(['subbed_in_at', 'subbed_out_at']));
        Schema::table('game_events', fn (Blueprint $table) => $table->dropColumn('second'));
    }
};
