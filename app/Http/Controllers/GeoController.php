<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Proxy para o Nominatim (OpenStreetMap). Centraliza o User-Agent exigido pela
 * política de uso, aplica cache e evita expor o IP do usuário ao serviço externo.
 */
class GeoController extends Controller
{
    private const BASE = 'https://nominatim.openstreetmap.org';

    public function search(Request $request)
    {
        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:160']])['q']);

        $results = Cache::remember('geo.s.'.md5(mb_strtolower($q)), now()->addDays(7), function () use ($q) {
            $res = Http::withHeaders(['User-Agent' => 'SolvPlay/1.0 (+'.config('app.url').')'])->timeout(8)
                ->get(self::BASE.'/search', ['q' => $q, 'format' => 'jsonv2', 'limit' => 6, 'countrycodes' => 'br', 'addressdetails' => 1, 'accept-language' => 'pt-BR']);

            return $res->successful() ? collect($res->json())->map(fn ($r) => [
                'label' => $r['display_name'],
                'name' => $r['name'] ?: strtok($r['display_name'], ','),
                'city' => $r['address']['city'] ?? $r['address']['town'] ?? $r['address']['village'] ?? null,
                'lat' => (float) $r['lat'],
                'lng' => (float) $r['lon'],
            ])->all() : [];
        });

        return response()->json($results);
    }

    public function reverse(Request $request)
    {
        $d = $request->validate(['lat' => ['required', 'numeric', 'between:-90,90'], 'lng' => ['required', 'numeric', 'between:-180,180']]);
        $lat = round((float) $d['lat'], 5);
        $lng = round((float) $d['lng'], 5);

        $r = Cache::remember("geo.r.{$lat}.{$lng}", now()->addDays(30), function () use ($lat, $lng) {
            $res = Http::withHeaders(['User-Agent' => 'SolvPlay/1.0 (+'.config('app.url').')'])->timeout(8)
                ->get(self::BASE.'/reverse', ['lat' => $lat, 'lon' => $lng, 'format' => 'jsonv2', 'accept-language' => 'pt-BR']);
            if (! $res->successful()) {
                return null;
            }
            $j = $res->json();
            $a = $j['address'] ?? [];

            return [
                'label' => $j['display_name'] ?? null,
                'address' => trim(($a['road'] ?? '').' '.($a['house_number'] ?? '').(isset($a['suburb']) ? ', '.$a['suburb'] : '')),
                'city' => $a['city'] ?? $a['town'] ?? $a['village'] ?? null,
                'name' => $j['name'] ?? null,
            ];
        });

        return response()->json($r ?? (object) []);
    }
}
