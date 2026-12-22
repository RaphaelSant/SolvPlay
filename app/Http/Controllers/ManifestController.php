<?php

namespace App\Http\Controllers;

/** Manifest do PWA (dinâmico para respeitar a subpasta do app). */
class ManifestController extends Controller
{
    public function __invoke()
    {
        $base = rtrim(route('home'), '/').'/';

        return response()->json([
            'name' => 'SolvPlay — partidas perto de você',
            'short_name' => 'SolvPlay',
            'description' => 'Encontre partidas perto de você, organize, monte times e acompanhe o placar.',
            'lang' => 'pt-BR',
            'id' => $base,
            'start_url' => route('dashboard'),
            'scope' => $base,
            'display' => 'standalone',
            'orientation' => 'portrait',
            'theme_color' => '#0B2D47',
            'background_color' => '#F5F7FA',
            'icons' => [
                ['src' => $base.'icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $base.'icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
                ['src' => $base.'icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ],
            'shortcuts' => [
                ['name' => 'Partidas perto de mim', 'url' => route('home')],
                ['name' => 'Meu painel', 'url' => route('dashboard')],
            ],
        ], 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=86400'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
