<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\ContentLike;
use App\Models\Devocional;
use App\Models\DevocionalView;
use App\Models\Ensenanza;
use App\Models\Visitor;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $stats = Cache::remember('dashboard.stats', 300, function () {
            return [
                'devocionales'   => Devocional::where('is_devocional', 1)->where('hidden', false)->whereNull('ensenanza_id')->count(),
                'estudios'       => Devocional::where('is_devocional', Devocional::TYPE_ESTUDIO)->where('hidden', false)->count(),
                'series'         => Ensenanza::count(),
                'episodios'      => Devocional::where('is_devocional', Devocional::TYPE_SERIE)->where('hidden', false)->whereNotNull('ensenanza_id')->count(),
                'total_vistas'   => DevocionalView::count(),
                'total_likes'    => ContentLike::count(),
                'suscriptores'   => Visitor::has('pushSubscriptions')->count(),
                'ocultos'        => Devocional::where('hidden', true)->count(),
                'este_mes'       => Devocional::where('is_devocional', 1)
                    ->where('hidden', false)
                    ->whereNull('ensenanza_id')
                    ->whereMonth('created_at', now()->month)
                    ->whereYear('created_at', now()->year)
                    ->count(),
            ];
        });

        $recientes = Cache::remember('dashboard.recientes', 120, function () {
            return Devocional::whereIn('is_devocional', [1, 2, 3])
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get(['id', 'contenido', 'categoria', 'is_devocional', 'hidden', 'created_at', 'views_count', 'ensenanza_id'])
                ->map(function ($d) {
                    preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $d->contenido, $m1);
                    preg_match('/<h2[^>]*>(.*?)<\/h2>/is', $d->contenido, $m2);
                    $clean = fn($s) => html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $titulo = isset($m1[1])
                        ? $clean($m1[1])
                        : (isset($m2[1]) ? $clean($m2[1]) : $clean(substr($d->contenido, 0, 60)) . '...');
                    $ensenanza = isset($m2[1]) ? $clean($m2[1]) : null;
                    $tipo = match((int) $d->is_devocional) {
                        Devocional::TYPE_ESTUDIO => 'estudio',
                        Devocional::TYPE_SERIE   => 'episodio',
                        default                              => 'devocional',
                    };
                    return [
                        'id'         => $d->id,
                        'titulo'     => $titulo,
                        'ensenanza'  => $ensenanza,
                        'categoria'  => $d->categoria,
                        'tipo'       => $tipo,
                        'hidden'     => (bool) $d->hidden,
                        'vistas'     => $d->views_count ?? 0,
                        'created_at' => $d->created_at,
                    ];
                });
        });

        $contactMessages = ContactMessage::whereNull('archived_at')->latest()->take(50)->get();

        return Inertia::render('dashboard', compact('stats', 'recientes', 'contactMessages'));
    }
}
