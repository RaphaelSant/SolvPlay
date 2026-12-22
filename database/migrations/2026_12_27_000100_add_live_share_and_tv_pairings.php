<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // link secreto do telão: abre sem login, só leitura; trocar o token invalida o link antigo
            $table->string('live_token', 40)->nullable()->unique()->after('draw_rule');
        });

        // TV abre /tv, mostra código + QR; o organizador lê no celular e escolhe a partida
        Schema::create('tv_pairings', function (Blueprint $table) {
            $table->id();
            $table->char('code', 6)->unique();
            $table->char('secret', 40);
            $table->foreignId('event_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('paired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tv_pairings');
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('live_token'));
    }
};
