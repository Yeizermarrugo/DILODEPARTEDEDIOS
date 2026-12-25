<?php

namespace App\Http\Controllers;

use App\Jobs\GenerateDevocionalAudio;
use App\Models\Devocional;
use App\Models\DevocionalCategory;
use App\Services\TextToSpeechService;
use App\Support\AccentInsensitive;
use App\Support\ContentSanitizer;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Throwable;

/** Content management for the panel. The public pages live in DevocionalController. */
class DevocionalAdminController extends Controller
{
    private const MESSAGES = ['autor.required' => 'El autor es obligatorio.'];

    public function adminIndex(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100']);
        $perPage = $this->perPage($request, 50, 100);
        $search = $request->input('search');
        $categoria = $request->input('categoria');
        $autor = $request->input('autor');

        // Base query con filtros comunes
        $baseQuery = Devocional::query();

        if ($search) {
            $words = array_filter(array_map('trim', explode(' ', $search)));
            foreach ($words as $word) {
                $like = "%{$word}%";
                $pattern = AccentInsensitive::regexp($word);
                $baseQuery->where(function ($q) use ($pattern, $like) {
                    // contenido stored with HTML entities (HTMLPurifier) → REGEXP match
                    $q->whereRaw('REGEXP_LIKE(contenido, ?, "i")', [$pattern])
                        ->orWhereRaw('categoria COLLATE utf8mb4_0900_ai_ci LIKE ?', [$like])
                        ->orWhereRaw('autor COLLATE utf8mb4_0900_ai_ci LIKE ?', [$like]);
                });
            }
        }

        if ($categoria) {
            $baseQuery->where('categoria', $categoria);
        }

        if ($autor) {
            $baseQuery->where('autor', $autor);
        }

        // Clonar la query base para cada grupo
        $devocionales = (clone $baseQuery)
            ->where('is_devocional', Devocional::TYPE_DEVOCIONAL)
            ->where('hidden', false)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'devocionales_page')
            ->withQueryString();

        $estudios = (clone $baseQuery)
            ->where('is_devocional', Devocional::TYPE_ESTUDIO)
            ->where('hidden', false)
            ->orderBy('categoria', 'asc')
            ->orderBy('created_at', 'asc')
            ->paginate($perPage, ['*'], 'estudios_page')
            ->withQueryString();

        $series = (clone $baseQuery)
            ->where('is_devocional', Devocional::TYPE_SERIE)
            ->where('hidden', false)
            ->orderBy('ensenanza_id', 'asc')
            ->orderBy('created_at', 'asc')
            ->paginate($perPage, ['*'], 'series_page')
            ->withQueryString();

        $ocultos = (clone $baseQuery)
            ->where('hidden', true)
            ->orderBy('created_at', 'desc')
            ->paginate($perPage, ['*'], 'ocultos_page')
            ->withQueryString();

        $categorias = Devocional::whereNotNull('categoria')
            ->where('categoria', '!=', '')
            ->groupBy('categoria')
            ->selectRaw('categoria, COUNT(*) as count')
            ->get();

        $autores = Devocional::whereNotNull('autor')
            ->where('autor', '!=', '')
            ->groupBy('autor')
            ->selectRaw('autor, COUNT(*) as count')
            ->get();

        return Inertia::render('Edit', [
            'devocionales' => $devocionales,
            'estudios' => $estudios,
            'series' => $series,
            'ocultos' => $ocultos,
            'categorias' => $categorias,
            'autores' => $autores,
            'filters' => [
                'search' => $search,
                'categoria' => $categoria,
                'autor' => $autor,
            ],
        ]);
    }

    public function showJson($id)
    {
        $devocional = Devocional::findOrFail($id);

        return response()->json($devocional);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate($this->rules('nullable|string'), self::MESSAGES);

        if ($error = $this->missingCategoryDescription($validated['categoria'], $validated['category_description'] ?? null)) {
            return $error;
        }

        try {
            // Category + row in one transaction: a failed insert no longer leaves an orphan category.
            $devocional = DB::transaction(function () use ($validated) {
                $this->syncCategory($validated['categoria'], $validated['category_description'] ?? null);

                // Creamos el registro usando SOLO los campos que existen en la DB
                return Devocional::create([
                    'contenido' => ContentSanitizer::clean($validated['contenido']),
                    'categoria' => $validated['categoria'],
                    'imagen' => $validated['imagen'] ?? null,
                    'autor' => $validated['autor'],
                    'is_devocional' => $validated['is_devocional'],
                    'hidden' => $validated['hidden'] ?? false,
                    'serie' => $validated['serie'] ?? null,
                    'created_at' => ($validated['created_at'] ?? null) ?: now(),
                    'pdf' => $validated['pdf'] ?? null,
                    'instagram' => $validated['instagram'] ?? null,
                    'tiktok' => $validated['tiktok'] ?? null,
                    'ensenanza_id' => $validated['ensenanza_id'] ?? null,
                ]);
            });
        } catch (Throwable $e) {
            return $this->saveErrorResponse($e, 'guardar');
        }

        $warnings = [];
        $this->runAfterSave('Limpiar caché', $devocional->id, fn () => $this->forgetCategoryCaches(), $warnings);
        $this->runAfterSave('Encolar audio', $devocional->id, fn () => $this->queueAudioIfVisible($devocional), $warnings);

        return response()->json([
            'message' => '¡Guardado con éxito!',
            'devocional' => $devocional,
            'warnings' => $warnings,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $devocional = Devocional::findOrFail($id);

        // permite que imagen venga null o string; si viene vacía, conservamos la anterior
        $request->validate($this->rules('nullable|string|url'), self::MESSAGES);

        $categoryName = $request->input('categoria');
        if ($error = $this->missingCategoryDescription($categoryName, $request->input('category_description'))) {
            return $error;
        }

        $createdAt = $request->input('created_at');
        $previousContenido = (string) $devocional->contenido;
        $previousHidden = (bool) $devocional->hidden;
        $newContenido = ContentSanitizer::clean($request->input('contenido'));

        try {
            DB::transaction(function () use ($request, $devocional, $categoryName, $createdAt, $newContenido) {
                $this->syncCategory($categoryName, $request->input('category_description'));

                $devocional->update([
                    'contenido' => $newContenido,
                    'categoria' => $request->input('categoria'),
                    'imagen' => $request->input('imagen') ?: $devocional->imagen,
                    'autor' => $request->input('autor'),
                    'is_devocional' => $request->input('is_devocional'),
                    'hidden' => $request->boolean('hidden', false),
                    'serie' => $request->input('serie'),
                    'created_at' => $createdAt
                        ? Carbon::createFromFormat('Y-m-d\TH:i', $createdAt)->format('Y-m-d H:i:s')
                        : $devocional->created_at,
                    'pdf' => $request->input('pdf'),
                    'instagram' => $request->input('instagram'),
                    'tiktok' => $request->input('tiktok'),
                    'ensenanza_id' => $request->input('ensenanza_id'),
                ]);
            });
        } catch (Throwable $e) {
            return $this->saveErrorResponse($e, 'actualizar');
        }

        $warnings = [];
        $this->runAfterSave('Limpiar caché', $devocional->id, fn () => $this->forgetCategoryCaches(), $warnings);
        if (! $previousHidden && $previousContenido !== $newContenido) {
            $this->runAfterSave('Borrar audio anterior', $devocional->id, fn () => $this->deleteAudioForContent($previousContenido), $warnings);
        }
        $this->runAfterSave('Encolar audio', $devocional->id, fn () => $this->queueAudioIfVisible($devocional), $warnings);

        return response()->json([
            'message' => 'Devocional actualizado correctamente',
            'devocional' => $devocional,
            'warnings' => $warnings,
        ]);
    }

    public function toggleHidden(Request $request, $id)
    {
        $devocional = Devocional::findOrFail($id);
        $devocional->update(['hidden' => $request->boolean('hidden')]);

        $this->forgetCategoryCaches();
        $this->queueAudioIfVisible($devocional);

        return response()->json([
            'hidden' => $devocional->hidden,
        ]);
    }

    /** @return array<string, string> */
    private function rules(string $imageRule): array
    {
        return [
            'contenido' => 'required|string',
            'categoria' => 'required|string',
            'imagen' => $imageRule,
            'autor' => 'required|string|max:255',
            'is_devocional' => 'required|integer|in:1,2,3',
            'hidden' => 'boolean',
            'serie' => 'nullable|string|max:255',
            'created_at' => 'nullable|date',
            'pdf' => 'nullable|string|max:255',
            'instagram' => 'nullable|string|max:255',
            'tiktok' => 'nullable|string|max:255',
            'ensenanza_id' => 'nullable|uuid|exists:ensenanzas,id',
            'category_description' => 'nullable|string|max:1000',
        ];
    }

    private function missingCategoryDescription(string $category, ?string $description): ?JsonResponse
    {
        if (trim((string) $description) !== '' || DevocionalCategory::where('name', $category)->exists()) {
            return null;
        }

        return response()->json([
            'message' => 'La descripción de la nueva categoría es obligatoria.',
            'errors' => [
                'category_description' => ['La descripción de la nueva categoría es obligatoria.'],
            ],
        ], 422);
    }

    private function syncCategory(string $name, ?string $description = null): void
    {
        $name = trim($name);
        if ($name === '') {
            return;
        }

        $category = DevocionalCategory::firstOrNew(['name' => $name]);
        if ($description !== null && trim($description) !== '') {
            $category->description = trim($description);
        }
        $category->save();
    }

    private function forgetCategoryCaches(): void
    {
        Cache::forget('devocional-categorias');
        Cache::forget('devocional-autores');
        Cache::forget('search-categorias-series');
        Cache::forget('search-autores');
        Cache::forget('estudios-list');
    }

    private function queueAudioIfVisible(Devocional $devocional): void
    {
        if (! $devocional->hidden) {
            GenerateDevocionalAudio::dispatchIfNotInProgress($devocional->id);
        }
    }

    private function deleteAudioForContent(string $html): void
    {
        app(TextToSpeechService::class)->deleteForHtml($html);
    }

    /**
     * Runs a post-save step (cache, audio queue, S3 cleanup) without letting it
     * turn an already-saved request into a 500. Failures are logged and returned
     * as warnings so the admin knows the content was saved but a step failed.
     *
     * @param  array<int, string>  $warnings
     */
    private function runAfterSave(string $step, string $devocionalId, callable $callback, array &$warnings): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            Log::error("Devocional post-save step failed: {$step}", [
                'devocional_id' => $devocionalId,
                'exception' => $e,
            ]);
            $warnings[] = "{$step}: {$e->getMessage()}";
        }
    }

    /**
     * Turns a failed insert/update into a 500 response that says what went wrong
     * instead of a generic "Server Error".
     */
    private function saveErrorResponse(Throwable $e, string $action): JsonResponse
    {
        Log::error("Devocional {$action} failed", ['exception' => $e]);

        $message = "No se pudo {$action} el contenido.";

        if ($e instanceof QueryException) {
            $driverCode = $e->errorInfo[1] ?? null;
            $detail = $e->errorInfo[2] ?? '';

            $message .= match ($driverCode) {
                1048 => preg_match("/Column '([^']+)'/", $detail, $m)
                    ? " El campo '{$m[1]}' es obligatorio."
                    : ' Falta un campo obligatorio.',
                1062 => ' Ya existe un registro con ese valor único.',
                1406 => preg_match("/column '([^']+)'/", $detail, $m)
                    ? " El valor del campo '{$m[1]}' es demasiado largo."
                    : ' Un valor es demasiado largo.',
                1452 => ' La serie/categoría relacionada no existe.',
                default => " Error de base de datos ({$driverCode}): {$detail}",
            };
        } else {
            $message .= ' '.class_basename($e).': '.$e->getMessage();
        }

        return response()->json(['message' => $message], 500);
    }
}
