<?php

namespace App\Http\Controllers;

use App\Models\Sport;

class MapController extends Controller
{
    public function __invoke()
    {
        return view('map.index', [
            'sports' => Sport::active()->get(['id', 'slug', 'name', 'emoji', 'color']),
            'center' => [
                'lat' => auth()->user()?->lat ?? -23.5505, // padrão: São Paulo
                'lng' => auth()->user()?->lng ?? -46.6333,
            ],
        ]);
    }
}
