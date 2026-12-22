<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isOrganizer();
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'sport_id' => ['required', 'integer', 'exists:sports,id'],
            'title' => ['required', 'string', 'min:4', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'rules' => ['nullable', 'string', 'max:3000'],
            'date' => ['required', 'date_format:Y-m-d', $creating ? 'after_or_equal:today' : 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'max_participants' => ['required', 'integer', 'min:2', 'max:200'],
            'players_per_team' => ['required', 'integer', 'min:1', 'max:30'],
            'game_minutes' => ['nullable', 'integer', 'between:1,90'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'pix_key' => ['nullable', 'string', 'max:140'],
            'skill_level' => ['required', 'in:all,beginner,intermediate,advanced'],
            'visibility' => ['required', 'in:public,private'],
            'auto_approve' => ['nullable', 'boolean'],
            'venue_name' => ['required', 'string', 'min:2', 'max:120'],
            'venue_address' => ['nullable', 'string', 'max:255'],
            'venue_city' => ['nullable', 'string', 'max:120'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'lat.required' => 'Marque o local da partida no mapa.',
            'lng.required' => 'Marque o local da partida no mapa.',
            'date.after_or_equal' => 'A data não pode estar no passado.',
        ];
    }

    public function attributes(): array
    {
        return ['sport_id' => 'modalidade', 'title' => 'título', 'date' => 'data', 'start_time' => 'horário de início',
            'max_participants' => 'limite de participantes', 'players_per_team' => 'jogadores por time', 'game_minutes' => 'duração de cada jogo', 'venue_name' => 'nome do local'];
    }
}
