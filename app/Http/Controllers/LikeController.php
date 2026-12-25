<?php

namespace App\Http\Controllers;

use App\Models\ContentLike;
use App\Models\Devocional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

class LikeController extends Controller
{
    private const MAX_TOGGLES_PER_HOUR = 60;

    private array $validTypes = [
        ContentLike::TYPE_DEVOCIONAL,
        ContentLike::TYPE_ESTUDIO,
        ContentLike::TYPE_ENSENANZA,
    ];

    // GET /api/likes/{type}/{id}
    public function show(Request $request, string $type, string $id): JsonResponse
    {
        if (!in_array($type, $this->validTypes)) {
            return response()->json(['error' => 'Tipo inválido'], 422);
        }

        $hash  = $this->getVisitorHash($request, $id, $type);
        $total = ContentLike::forContent($type, $id)->count();
        $liked = ContentLike::forContent($type, $id)->where('visitor_hash', $hash)->exists();

        return response()->json(['total' => $total, 'liked' => $liked]);
    }

    // POST /api/likes/{type}/{id}
    public function toggle(Request $request, string $type, string $id): JsonResponse
    {
        if (!in_array($type, $this->validTypes)) {
            return response()->json(['error' => 'Tipo inválido'], 422);
        }

        abort_unless(Devocional::where('hidden', false)->whereKey($id)->exists(), 404);

        // La cookie la controla el cliente; el tope por IP frena los likes inventados.
        // Amplio a propósito: una iglesia entera puede compartir la misma conexión.
        $allowed = RateLimiter::attempt(
            'like-content|'.$id.'|'.$request->ip(),
            self::MAX_TOGGLES_PER_HOUR,
            fn () => true,
            3600
        );
        abort_unless((bool) $allowed, 429);

        $visitorUuid = $request->cookie('visitor_id') ?? (string) Str::uuid();
        $hash        = $this->buildHash($visitorUuid, $id, $type);
        $ipSegment   = IpUtils::anonymize($request->ip());

        $existing = ContentLike::forContent($type, $id)->where('visitor_hash', $hash)->first();

        if ($existing) {
            $existing->delete();
            $liked = false;
        } else {
            try {
                ContentLike::create([
                    'content_id'   => $id,
                    'content_type' => $type,
                    'visitor_hash' => $hash,
                    'ip_segment'   => $ipSegment,
                    'created_at'   => now(),
                ]);
                $liked = true;
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                $liked = true; // race condition: ya existía
            }
        }

        $total    = ContentLike::forContent($type, $id)->count();
        $response = response()->json(['liked' => $liked, 'total' => $total]);

        // Si no tenía cookie, se la asignamos ahora
        if (!$request->cookie('visitor_id')) {
            $response->cookie('visitor_id', $visitorUuid, 60 * 24 * 365, '/', null, true, true, false, 'Lax');
        }

        return $response;
    }

    private function getVisitorHash(Request $request, string $id, string $type): string
    {
        $uuid = $request->cookie('visitor_id') ?? 'no-cookie-' . Str::random(16);
        return $this->buildHash($uuid, $id, $type);
    }

    private function buildHash(string $uuid, string $id, string $type): string
    {
        return hash('sha256', $uuid . '|' . $id . '|' . $type);
    }
}