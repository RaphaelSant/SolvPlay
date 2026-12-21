<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_participants', function (Blueprint $table) {
            // atrasado na fila de espera (sem time) — o rodízio da pelada puxa daqui
            $table->timestamp('queued_at')->nullable()->after('left_at');
        });
        Schema::table('teams', function (Blueprint $table) {
            // time criado depois do fechamento: entra na fila depois do jogo com esta sequence
            $table->unsignedInteger('queued_after')->nullable()->after('position');
        });
    }

    public function down(): void
    {
        Schema::table('event_participants', fn (Blueprint $t) => $t->dropColumn('queued_at'));
        Schema::table('teams', fn (Blueprint $t) => $t->dropColumn('queued_after'));
    }
};
