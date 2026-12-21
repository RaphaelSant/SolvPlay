<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sports', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('emoji', 8)->default('🏅');
            $table->string('color', 9)->default('#12649E');
            $table->unsignedTinyInteger('default_players_per_team')->default(5);
            $table->string('score_label', 20)->default('gol'); // gol | ponto | set
            $table->string('score_label_plural', 20)->default('gols');
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('address', 255)->nullable();
            $table->string('city', 120)->nullable();
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->timestamps();
            $table->index(['lat', 'lng']);
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('organizer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sport_id')->constrained('sports');
            $table->foreignId('venue_id')->constrained('venues');
            $table->string('title', 120);
            $table->text('description')->nullable();
            $table->text('rules')->nullable();
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->unsignedSmallInteger('max_participants');
            $table->unsignedTinyInteger('players_per_team');
            $table->unsignedSmallInteger('price_cents')->default(0); // valor combinado por jogador (informativo)
            $table->string('skill_level', 20)->default('all');      // all | beginner | intermediate | advanced
            $table->string('visibility', 10)->default('public');   // public | private
            $table->boolean('auto_approve')->default(true);
            $table->string('status', 20)->default('open')->index(); // open | full | in_progress | finished | cancelled
            $table->string('team_mode', 20)->nullable();            // arrival | random | balanced | pelada
            $table->boolean('teams_locked')->default(false);
            $table->string('share_token', 40)->unique();
            $table->decimal('lat', 10, 7);  // denormalizado do venue para busca geográfica
            $table->decimal('lng', 10, 7);
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['lat', 'lng']);
            $table->index(['status', 'starts_at']);
        });

        Schema::create('event_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('guest_name', 80)->nullable(); // avulso sem conta
            $table->string('status', 20)->default('requested')->index(); // requested|approved|confirmed|waitlist|rejected|cancelled
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->unsignedSmallInteger('arrival_order')->nullable();
            $table->unsignedTinyInteger('rating')->default(3); // 1-5, usado no sorteio equilibrado
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
            $table->unique(['event_id', 'arrival_order']);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('color', 9);
            $table->unsignedTinyInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('participant_id')->constrained('event_participants')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['team_id', 'participant_id']);
        });

        Schema::create('rounds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->string('status', 20)->default('open'); // open | closed
            $table->timestamps();
            $table->unique(['event_id', 'number']);
        });

        Schema::create('games', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('round_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('sequence');
            $table->foreignId('home_team_id')->constrained('teams');
            $table->foreignId('away_team_id')->constrained('teams');
            $table->unsignedSmallInteger('home_score')->default(0);
            $table->unsignedSmallInteger('away_score')->default(0);
            $table->string('status', 20)->default('scheduled')->index(); // scheduled | live | finished
            $table->string('result', 10)->nullable(); // home | away | draw
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'sequence']);
        });

        Schema::create('game_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained('teams')->cascadeOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('event_participants')->nullOnDelete();
            $table->foreignId('assist_participant_id')->nullable()->constrained('event_participants')->nullOnDelete();
            $table->string('type', 20); // score | own_goal | highlight | save | card
            $table->unsignedTinyInteger('value')->default(1); // basquete: 1/2/3 pontos
            $table->unsignedSmallInteger('minute')->nullable();
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['game_id', 'type']);
        });

        Schema::create('event_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('payload');
            $table->string('share_token', 40)->unique();
            $table->unsignedInteger('views')->default(0);
            $table->timestamp('generated_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['event_reports', 'game_events', 'games', 'rounds', 'team_members', 'teams', 'event_participants', 'events', 'venues', 'sports'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
