<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // empate: both_leave = saem os dois (par ou ímpar decide quem volta primeiro) | stays = quem ganha o par ou ímpar fica
            $table->string('draw_rule', 12)->default('both_leave')->after('team_mode');
        });
        Schema::table('games', function (Blueprint $table) {
            $table->foreignId('draw_winner_team_id')->nullable()->after('winner_team_id')->constrained('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('games', fn (Blueprint $t) => $t->dropConstrainedForeignId('draw_winner_team_id'));
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('draw_rule'));
    }
};
