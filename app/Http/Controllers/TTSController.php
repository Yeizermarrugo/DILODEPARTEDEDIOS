<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateDevocionalAudio;
use App\Models\Devocional;
use App\Services\TextToSpeechService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TTSController extends Controller
{
    /**
     * Solo sirve audio de contenido publicado. No acepta texto del cliente:
     * cada síntesis consume cuota de Azure.
     */
    public function voiceRss(Request $request, TextToSpeechService $tts)
    {
        $data = $request->validate([
            'content_id' => 'required|string|max:36',
            'lang' => 'nullable|string|max:10',
            'v' => 'nullable|string|max:60',
            'r' => 'nullable|integer',
        ]);

        $lang = $data['lang'] ?? 'es-CO';
        $voice = $data['v'] ?? 'es-CO-SalomeNeural';
        $devocional = Devocional::where('hidden', false)->find($data['content_id']);

        if (! $devocional) {
            return response('Contenido no encontrado', 404);
        }

        try {
            $payload = $tts->cachedFromHtmlWithTimings($devocional->contenido ?? '', $lang, $voice, (int) ($data['r'] ?? 0));

            if ($payload === null) {
                GenerateDevocionalAudio::dispatchIfNotInProgress($devocional->id, $lang, $voice);

                return response()->json([
                    'ready' => false,
                    'message' => 'Audio en preparación. Intenta de nuevo en unos minutos.',
                ], 202);
            }
        } catch (\Throwable $exception) {
            Log::error('TTS generation failed', ['message' => $exception->getMessage(), 'class' => get_class($exception)]);

            return response('No se pudo generar el audio. Intenta de nuevo más tarde.', 500);
        }

        return response()->json($payload);
    }

    public function voices(Request $request, TextToSpeechService $tts)
    {
        return response()->json($tts->voices((string) $request->string('lang', 'es-CO')));
    }
}
