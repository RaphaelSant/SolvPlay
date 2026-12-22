<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12); // organizer (nota 0–10) | player (1–5 estrelas)
            $table->unsignedTinyInteger('score');
            $table->json('tags')->nullable();
            $table->string('comment', 1000)->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
            $table->index(['role', 'created_at']);
        });
        Schema::table('event_participants', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('queued_at');
        });
        Schema::table('events', function (Blueprint $table) {
            $table->string('pix_key', 140)->nullable()->after('price_cents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feedback');
        Schema::table('event_participants', fn (Blueprint $t) => $t->dropColumn('paid_at'));
        Schema::table('events', fn (Blueprint $t) => $t->dropColumn('pix_key'));
    }
};
