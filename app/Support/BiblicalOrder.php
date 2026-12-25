<?php

namespace App\Support;

use App\Models\Devocional;
use Illuminate\Support\Collection;

/** Orders Bible studies by book, chapter and verse, and links each one to its neighbours. */
class BiblicalOrder
{
    private const BOOKS = [
        'GÉNESIS', 'ÉXODO', 'LEVÍTICO', 'NÚMEROS', 'DEUTERONOMIO',
        'JOSUÉ', 'JUECES', 'RUT', '1 SAMUEL', '2 SAMUEL',
        '1 REYES', '2 REYES', '1 CRÓNICAS', '2 CRÓNICAS', 'ESDRAS',
        'NEHEMÍAS', 'ESTER', 'JOB', 'SALMOS', 'PROVERBIOS',
        'ECLESIASTÉS', 'CANTARES', 'ISAÍAS', 'JEREMÍAS', 'LAMENTACIONES',
        'EZEQUIEL', 'DANIEL', 'OSEAS', 'JOEL', 'AMÓS', 'ABDÍAS',
        'JONÁS', 'MIQUEAS', 'NAHÚM', 'HABACUC', 'SOFONÍAS',
        'HAGEO', 'ZACARÍAS', 'MALAQUÍAS',
        'MATEO', 'MARCOS', 'LUCAS', 'JUAN', 'HECHOS',
        'ROMANOS', '1 CORINTIOS', '2 CORINTIOS', 'GÁLATAS', 'EFESIOS',
        'FILIPENSES', 'COLOSENSES', '1 TESALONICENSES', '2 TESALONICENSES',
        '1 TIMOTEO', '2 TIMOTEO', 'TITO', 'FILEMÓN', 'HEBREOS',
        'SANTIAGO', '1 PEDRO', '2 PEDRO', '1 JUAN', '2 JUAN', '3 JUAN',
        'JUDAS', 'APOCALIPSIS',
    ];

    /** @param  Collection<int, Devocional>  $estudios */
    public static function sort(Collection $estudios): Collection
    {
        $orderMap = array_flip(self::BOOKS);

        return $estudios
            ->sortBy(function ($e) use ($orderMap) {
                $book = strtoupper(trim($e->categoria ?? ''));
                $bookPos = $orderMap[$book] ?? 999;
                [$cap, $ver] = self::parseChapterVerse($e->contenido ?? '');

                return [$bookPos, $cap, $ver];
            })
            ->values();
    }

    public static function navigation(string $id, ?string $currentBook): array
    {
        // Only visible estudios, plus the current one when an admin previews it;
        // sorted by biblical book then chapter:verse
        $allEstudios = Devocional::where('is_devocional', Devocional::TYPE_ESTUDIO)
            ->where(fn ($q) => $q->where('hidden', false)->orWhere('id', $id))
            ->get(['id', 'categoria', 'contenido']);
        $allEstudios = self::sort($allEstudios);

        // Sorted books in biblical order (preserving insertion order from sorted collection)
        $sortedBooks = $allEstudios->pluck('categoria')->unique()->values()->toArray();

        // Studies in current book
        $bookEstudios = $allEstudios->filter(fn ($e) => $e->categoria === $currentBook)->values();
        $bookIds = $bookEstudios->pluck('id')->toArray();
        $posInBook = array_search($id, $bookIds);
        $totalInBook = count($bookIds);

        $isFirstInBook = $posInBook === 0;
        $isLastInBook = $posInBook === $totalInBook - 1;
        $currentBookIdx = array_search($currentBook, $sortedBooks);

        // Prev: within book or jump to first of previous book
        $prevData = null;
        $prevCrossesBook = false;
        if (! $isFirstInBook) {
            $prevData = $bookEstudios[$posInBook - 1];
        } elseif ($currentBookIdx > 0) {
            $prevBook = $sortedBooks[$currentBookIdx - 1];
            $prevData = $allEstudios->first(fn ($e) => $e->categoria === $prevBook);
            $prevCrossesBook = true;
        }

        // Next: within book or jump to first of next book
        $nextData = null;
        $nextCrossesBook = false;
        if (! $isLastInBook) {
            $nextData = $bookEstudios[$posInBook + 1];
        } elseif ($currentBookIdx !== false && $currentBookIdx < count($sortedBooks) - 1) {
            $nextBook = $sortedBooks[$currentBookIdx + 1];
            $nextData = $allEstudios->first(fn ($e) => $e->categoria === $nextBook);
            $nextCrossesBook = true;
        }

        return [
            'prev' => $prevData ? [
                'id' => $prevData->id,
                'categoria' => $prevData->categoria,
                'crosses_book' => $prevCrossesBook,
            ] : null,
            'next' => $nextData ? [
                'id' => $nextData->id,
                'categoria' => $nextData->categoria,
                'crosses_book' => $nextCrossesBook,
            ] : null,
            'current_book' => $currentBook,
            'position_in_book' => $posInBook !== false ? $posInBook + 1 : null,
            'total_in_book' => $totalInBook,
        ];
    }

    private static function parseChapterVerse(string $contenido): array
    {
        if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $contenido, $m)) {
            $h1 = strip_tags($m[1]);
            if (preg_match('/(\d+):\s*(\d+)/', $h1, $ref)) {
                return [(int) $ref[1], (int) $ref[2]];
            }
            if (preg_match('/\b(\d+)\b/', $h1, $ref)) {
                return [(int) $ref[1], 0];
            }
        }

        return [9999, 9999];
    }
}
