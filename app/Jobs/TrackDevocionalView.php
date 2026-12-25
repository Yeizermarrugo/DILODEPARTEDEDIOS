<?php

namespace App\Jobs;

use App\Models\Devocional;
use App\Models\DevocionalView;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Stevebauman\Location\Facades\Location;
use Symfony\Component\HttpFoundation\IpUtils;

class TrackDevocionalView implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 10;

    public function __construct(
        private string $devocionalId,
        private string $ipToSave,
        private string $browser,
        private string $platform,
        private bool   $isWorkIp,
    ) {}

    public function handle(): void
    {
        // Al servicio externo solo llega la IP sin la parte que identifica al lector
        $loc = Location::get(IpUtils::anonymize($this->ipToSave));

        $view = new DevocionalView();
        $view->timestamps     = false;
        $view->devocional_id  = $this->devocionalId;
        $view->ip_address     = $this->ipToSave;
        $view->country        = $loc ? $loc->countryName : 'Desconocido';
        $view->city           = $loc ? $loc->cityName    : 'Desconocida';
        $view->browser        = $this->browser;
        $view->platform       = $this->platform;
        $view->accepted_terms = true;
        $view->created_at     = now();
        $view->updated_at     = now();
        $view->save();

        $shouldIncrement = false;

        if ($this->isWorkIp) {
            $shouldIncrement = true;
        } else {
            $dayCheck = DevocionalView::where('devocional_id', $this->devocionalId)
                ->where('ip_address', $this->ipToSave)
                ->where('created_at', '>', now()->subDay())
                ->count();

            if ($dayCheck === 1) {
                $shouldIncrement = true;
            }
        }

        if ($shouldIncrement) {
            // Counting is not editing: updated_at feeds the sitemap
            Devocional::where('id', $this->devocionalId)->toBase()->increment('views_count');
            Cache::forget('estudios-list');
        }
    }
}
