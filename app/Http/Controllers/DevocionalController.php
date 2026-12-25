<?php

namespace App\Http\Controllers;

use App\Models\ContentLike;
use App\Models\Devocional;
use App\Models\DevocionalCategory;
use App\Support\BiblicalOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;

/** Public pages and lists. Content management lives in DevocionalAdminController. */
class DevocionalController extends Controller
{
    /**
     * Display a listing of the resource.
     * Soporta: ?sort=latest|likes|views  ?search=texto  ?per_page=16
     */
    public function index(Request $request)
    {
        $request->validate(['search' => 'nullable|string|max:100', 'sort' => 'nullable|string|max:20']);
        $perPage = $this->perPage($request, 16);
        $sort = $request->input('sort', 'latest');
        $search = $request->input('search');

        // ── Base query con filtro de búsqueda ──────────────────────────────
        $base = $this->publicDevocionales();

        if ($search) {
            $base->where(function ($q) use ($search) {
                $q->where('contenido', 'like', "%{$search}%")
                    ->orWhere('categoria', 'like', "%{$search}%")
                    ->orWhere('autor', 'like', "%{$search}%");
            });
        }

        $devocionales = $this->sorted($base, $sort)->paginate($perPage);

        // ── Categorías y autores (cacheados 1 hora) ───────────────────────
        [$categoriasSinSerie, $series] = Cache::remember('devocional-categorias', 3600, function () {
            $categoriasRaw = Devocional::whereNotNull('categoria')
                ->where('categoria', '!=', '')
                ->where('is_devocional', 1)
                ->where('hidden', false)
                ->where('ensenanza_id', '=', null)
                ->selectRaw('categoria, serie, COUNT(*) as count')
                ->groupBy('categoria', 'serie')
                ->get();

            $series = [];
            $categoriasSinSerie = [];
            $descriptionMap = DevocionalCategory::pluck('description', 'name');

            foreach ($categoriasRaw as $row) {
                $categoryData = [
                    'categoria' => $row->categoria,
                    'count' => $row->count,
                    'description' => $descriptionMap[$row->categoria] ?? null,
                ];

                if ($row->serie) {
                    if (! isset($series[$row->serie])) {
                        $series[$row->serie] = ['nombre' => $row->serie, 'categorias' => []];
                    }
                    $series[$row->serie]['categorias'][] = $categoryData;
                } else {
                    $categoriasSinSerie[] = $categoryData;
                }
            }

            return [$categoriasSinSerie, array_values($series)];
        });

        $autores = Cache::remember('devocional-autores', 3600, fn () => Devocional::whereNotNull('autor')
            ->where('autor', '!=', '')
            ->where('is_devocional', 1)
            ->where('hidden', false)
            ->groupBy('autor')
            ->selectRaw('autor, COUNT(*) as count')
            ->get()
        );

        return response()->json([
            'devocionales' => $devocionales,
            'categorias' => $categoriasSinSerie,
            'series' => $series,
            'autores' => $autores,
        ]);
    }

    public function searchCategories(Request $request)
    {
        $perPage = $this->perPage($request, 16);
        $devocionales = $this->sorted($this->publicDevocionales(), 'latest')->paginate($perPage);

        [$todasLasCategorias, $series] = Cache::remember('search-categorias-series', 3600, function () {
            $todasLasCategorias = Devocional::whereNotNull('categoria')
                ->where('categoria', '!=', '')
                ->where('hidden', false)
                ->selectRaw('categoria, COUNT(*) as count')
                ->groupBy('categoria')
                ->get();

            $categoriasRaw = Devocional::whereNotNull('categoria')
                ->where('categoria', '!=', '')
                ->where('hidden', false)
                ->selectRaw('categoria, serie, COUNT(*) as count')
                ->groupBy('categoria', 'serie')
                ->get();

            $series = [];
            $descriptionMap = DevocionalCategory::pluck('description', 'name');
            foreach ($categoriasRaw as $row) {
                if ($row->serie) {
                    if (! isset($series[$row->serie])) {
                        $series[$row->serie] = ['nombre' => $row->serie, 'categorias' => []];
                    }
                    $series[$row->serie]['categorias'][] = [
                        'categoria' => $row->categoria,
                        'count' => $row->count,
                        'description' => $descriptionMap[$row->categoria] ?? null,
                    ];
                }
            }

            return [$this->categoriesWithDescriptions($todasLasCategorias), array_values($series)];
        });

        $autores = Cache::remember('search-autores', 3600, fn () => Devocional::whereNotNull('autor')
            ->where('autor', '!=', '')
            ->where('hidden', false)
            ->groupBy('autor')
            ->selectRaw('autor, COUNT(*) as count')
            ->get()
        );

        return response()->json([
            'devocionales' => $devocionales,
            'categorias' => $todasLasCategorias,
            'series' => $series,
            'autores' => $autores,
        ]);
    }

    public function porCategoria(Request $request, $categoria)
    {
        $perPage = $this->perPage($request, 16);
        $sort = $request->input('sort', 'latest');

        $devocionales = $this->sorted($this->publicDevocionales()->where('categoria', $categoria), $sort)->paginate($perPage);

        return response()->json([
            'devocionales' => $devocionales,
            'categoria' => $categoria,
            'category' => DevocionalCategory::where('name', $categoria)->first(['name', 'description']),
        ]);
    }

    /** Devuelve los últimos 5 devocionales. */
    public function latest()
    {
        $devocionales = $this->publicDevocionales()->orderBy('created_at', 'desc')->take(5)->get();

        return response()->json($devocionales);
    }

    public function estudios()
    {
        $devocionales = Cache::remember('estudios-list', 3600, function () {
            return BiblicalOrder::sort(
                Devocional::where('is_devocional', Devocional::TYPE_ESTUDIO)
                    ->where('hidden', false)
                    ->select('id', 'categoria', 'contenido', 'views_count', 'shares_count', 'created_at')
                    ->get()
            );
        });

        return response()->json($devocionales);
    }

    public function details($id)
    {
        $devocional = Devocional::findOrFail($id);
        $this->abortIfHiddenFromVisitor($devocional);

        $nav = null;
        if ((int) $devocional->is_devocional === Devocional::TYPE_ESTUDIO) {
            $nav = BiblicalOrder::navigation($id, $devocional->categoria);
        }

        return Inertia::render('DevocionalDetailsPage', [
            'devocional' => $devocional,
            'is_devocional' => $devocional->is_devocional,
            'nav' => $nav,

            'meta' => [
                'title' => $devocional->titulo,
                'description' => Str::limit(strip_tags($devocional->contenido), 150),
                'image' => $devocional->imagen,
                'url' => url()->current(),
            ],
        ]);
    }

    /** Visible devotionals that do not belong to a series. */
    private function publicDevocionales(): Builder
    {
        return Devocional::where('is_devocional', Devocional::TYPE_DEVOCIONAL)
            ->where('hidden', false)
            ->whereNull('ensenanza_id');
    }

    /** Selects the columns the list cards need; contenido is truncated because only the title is read from it. */
    private function sorted(Builder $query, ?string $sort): Builder
    {
        $query = $query->select([
            ...array_map(fn ($column) => "devocionals.{$column}", [
                'id', 'imagen', 'categoria', 'autor', 'is_devocional',
                'serie', 'created_at', 'views_count', 'shares_count', 'ensenanza_id',
            ]),
            DB::raw('SUBSTRING(devocionals.contenido, 1, 800) as contenido'),
        ]);

        return match ($sort) {
            'likes' => $query
                ->leftJoin('content_likes', fn ($join) => $join
                    ->on('content_likes.content_id', '=', 'devocionals.id')
                    ->where('content_likes.content_type', '=', ContentLike::TYPE_DEVOCIONAL))
                ->selectRaw('COUNT(content_likes.id) as likes_count')
                ->groupBy('devocionals.id')
                ->orderBy('likes_count', 'desc'),
            'views' => $query->orderBy('views_count', 'desc'),
            'shares' => $query->orderBy('shares_count', 'desc'),
            default => $query->orderBy('devocionals.created_at', 'desc'),
        };
    }

    private function categoriesWithDescriptions($categories)
    {
        $descriptions = DevocionalCategory::whereIn('name', $categories->pluck('categoria')->filter()->unique())
            ->pluck('description', 'name');

        return $categories->map(fn ($category) => [
            'categoria' => $category->categoria,
            'count' => $category->count,
            'description' => $descriptions[$category->categoria] ?? null,
        ]);
    }
}
