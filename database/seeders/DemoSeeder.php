<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Enums\ParticipantStatus;
use App\Enums\TeamMode;
use App\Models\Event;
use App\Models\Sport;
use App\Models\User;
use App\Models\Venue;
use App\Services\GameService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Database\Seeder;

/** Dados de demonstração (somente ambiente local). Senha de todos: password1 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        if (User::where('email', 'organizador@solvplay.test')->exists()) {
            return;
        }

        $org = User::factory()->organizer()->create(['name' => 'Carlos Organizador', 'email' => 'organizador@solvplay.test', 'lat' => -23.5614, 'lng' => -46.6559]);
        $player = User::factory()->create(['name' => 'Joana Jogadora', 'email' => 'jogador@solvplay.test', 'lat' => -23.5614, 'lng' => -46.6559]);
        $names = ['Rafael Souza', 'Bruno Lima', 'Diego Alves', 'Felipe Rocha', 'Gustavo Melo', 'Henrique Dias', 'Igor Castro', 'João Pedro',
            'Lucas Martins', 'Mateus Ribeiro', 'Paulo Nunes', 'Renato Gomes', 'Thiago Barros', 'Vinícius Costa', 'André Teixeira'];
        $players = collect($names)->map(fn ($n) => User::factory()->create(['name' => $n]))->prepend($player);

        $spots = [
            ['Arena Paulista Society', 'Rua Augusta, 1500', -23.5580, -46.6610, 'society'],
            ['Quadra do Ibirapuera', 'Av. Pedro Álvares Cabral', -23.5874, -46.6576, 'futsal'],
            ['Praia do Parque Villa-Lobos', 'Av. Prof. Fonseca Rodrigues', -23.5466, -46.7222, 'volei-praia'],
            ['Ginásio Pinheiros', 'Rua dos Pinheiros, 800', -23.5663, -46.6839, 'basquete'],
            ['Centro Esportivo Tatuapé', 'Rua Tuiuti, 500', -23.5403, -46.5763, 'volei'],
            ['Campo do Bom Retiro', 'Rua Prates, 200', -23.5270, -46.6390, 'futebol'],
        ];
        $participation = app(ParticipationService::class);

        foreach ($spots as $i => [$name, $addr, $lat, $lng, $slug]) {
            $sport = Sport::where('slug', $slug)->first();
            $venue = Venue::create(['created_by' => $org->id, 'name' => $name, 'address' => $addr, 'city' => 'São Paulo', 'lat' => $lat, 'lng' => $lng]);
            $event = new Event([
                'sport_id' => $sport->id, 'venue_id' => $venue->id, 'title' => "{$sport->name} de ".['terça', 'quarta', 'quinta', 'sexta', 'sábado', 'domingo'][$i],
                'description' => 'Partida amistosa, nível misto. Traga água e camisa clara e escura.',
                'rules' => "Jogos de 10 minutos ou 2 gols.\nQuem ganha fica.\nSem carrinho.",
                'starts_at' => now()->addDays($i + 1)->setTime(19 + ($i % 3), 0), 'ends_at' => now()->addDays($i + 1)->setTime(21 + ($i % 3), 0),
                'max_participants' => $sport->default_players_per_team * 3, 'players_per_team' => $sport->default_players_per_team,
                'price_cents' => [0, 1500, 0, 2000, 1000, 2500][$i], 'skill_level' => 'all', 'visibility' => 'public',
                'auto_approve' => $i % 2 === 0, 'lat' => $lat, 'lng' => $lng,
            ]);
            $event->organizer_id = $org->id;
            $event->status = EventStatus::Open;
            $event->save();
            foreach ($players->shuffle()->take(min(8, $event->max_participants - 1)) as $p) {
                $participation->request($event, $p);
            }
        }

        // Evento finalizado com jogos, estatísticas e relatório
        $sport = Sport::where('slug', 'futsal')->first();
        $venue = Venue::create(['created_by' => $org->id, 'name' => 'Quadra Vila Madalena', 'address' => 'Rua Harmonia, 300', 'city' => 'São Paulo', 'lat' => -23.5534, 'lng' => -46.6912]);
        $event = new Event([
            'sport_id' => $sport->id, 'venue_id' => $venue->id, 'title' => 'Futsal dos amigos — edição de dezembro',
            'starts_at' => now()->subDays(2)->setTime(20, 0), 'max_participants' => 15, 'players_per_team' => 5,
            'skill_level' => 'all', 'visibility' => 'public', 'auto_approve' => true, 'lat' => $venue->lat, 'lng' => $venue->lng,
        ]);
        $event->organizer_id = $org->id;
        $event->status = EventStatus::Open;
        $event->save();

        $parts = $players->take(15)->map(function ($u) use ($event) {
            return $event->participants()->create(['user_id' => $u->id, 'status' => ParticipantStatus::Confirmed, 'confirmed_at' => now(), 'rating' => random_int(2, 5)]);
        });
        foreach ($parts->shuffle() as $p) {
            $participation->checkIn($p);
        }

        app(TeamBuilderService::class)->build($event, TeamMode::Arrival, 3);
        $games = app(GameService::class);
        $games->lockTeams($event->fresh(), true);

        for ($n = 0; $n < 7; $n++) {
            $game = $games->nextWinnerStays($event->fresh());
            foreach ([$game->home_team_id, $game->away_team_id] as $teamId) {
                $members = $event->teams()->find($teamId)->members()->pluck('event_participants.id')->all();
                for ($g = 0; $g < random_int(0, 3); $g++) {
                    $scorer = $members[array_rand($members)];
                    $others = array_values(array_diff($members, [$scorer]));
                    $games->addPlay($game, ['type' => 'score', 'team_id' => $teamId, 'participant_id' => $scorer,
                        'assist_participant_id' => random_int(0, 1) && $others ? $others[array_rand($others)] : null]);
                }
                if (random_int(0, 4) === 0) {
                    $games->addPlay($game, ['type' => 'save', 'team_id' => $teamId, 'participant_id' => $members[0]]);
                }
            }
            if ($n === 2) {
                $games->addPlay($game, ['type' => 'highlight', 'team_id' => $game->home_team_id,
                    'participant_id' => $event->teams()->find($game->home_team_id)->members()->first()->id, 'note' => 'Gol de bicicleta no ângulo!']);
            }
            $games->finish($game);
        }
        $games->finishEvent($event->fresh());
    }
}
