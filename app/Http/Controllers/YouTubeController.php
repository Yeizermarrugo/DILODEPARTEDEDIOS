<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class YouTubeController extends Controller
{
    public function latestVideos()
    {
        $channelId  = config('services.youtube.channel_id');
        $maxResults = 50;

        $cacheKey = 'yt-clases-latest';

        $videos = Cache::get($cacheKey);

        if (!$videos) {
            try {
                $apiKey  = (string) config('services.youtube.key');
                $url     = "https://www.googleapis.com/youtube/v3/search";

                $response = Http::timeout(8)->withHeaders(['X-goog-api-key' => $apiKey])->get($url, [
                    'order'      => 'date',
                    'part'       => 'snippet',
                    'channelId'  => $channelId,
                    'maxResults' => $maxResults,
                    'type'       => 'video',
                ]);

                if (!$response->successful()) {
                    Log::warning('YouTube API error', ['status' => $response->status(), 'body' => $response->body()]);
                    return $this->emptyResult($cacheKey);
                }

                $data  = $response->json();
                $items = collect($data['items'] ?? [])
                    ->filter(fn ($item) => str_contains(strtoupper(trim($item['snippet']['title'] ?? '')), 'CLASE'))
                    ->take(3)
                    ->values();

                $videos = ['items' => $items, 'pageInfo' => ['totalResults' => $items->count()]];
                Cache::put($cacheKey, $videos, 1800);
            } catch (\Throwable $e) {
                Log::error('YouTube API timeout/error', ['error' => $e->getMessage()]);
                return $this->emptyResult($cacheKey);
            }
        }

        return response()->json($videos);
    }

    /** Recuerda el fallo unos minutos: si no, cada visita esperaría de nuevo a YouTube. */
    private function emptyResult(string $cacheKey)
    {
        $empty = ['items' => [], 'pageInfo' => ['totalResults' => 0]];
        Cache::put($cacheKey, $empty, 300);

        return response()->json($empty);
    }
}