<?php

namespace App\Support;

use App\Models\Devocional;
use App\Models\Ensenanza;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Text and links sent inside the first HTML, for readers that do not run JavaScript
 * (many search engines and AI assistants). React replaces it when it starts.
 */
class InitialHtml
{
    /** Only the title is read from the content of a list item. */
    private const TITLE_EXCERPT = 'SUBSTRING(contenido, 1, 800) as contenido';

    /**
     * @param  array<string, mixed>  $props  Props of DevocionalDetailsPage
     * @return array<string, mixed>
     */
    public static function article(array $props): array
    {
        $content = $props['devocional'];
        $html = (string) ($content['contenido'] ?? '');
        $image = $content['imagen'] ?? null;

        return [
            'title' => mb_strtoupper(Seo::firstHeading('h1', $html) ?: Seo::firstHeading('h2', $html)),
            'body' => self::cleanBody($html),
            'author' => $content['autor'] ?? null,
            'date' => self::longDate($content['created_at'] ?? null),
            'coverStyle' => $image ? self::coverStyle($image) : null,
            'links' => self::neighbours($props),
            'backUrl' => match (true) {
                ($props['like_type'] ?? null) === 'ensenanza' => '/series',
                (int) ($content['is_devocional'] ?? 0) === Devocional::TYPE_ESTUDIO => '/estudios',
                default => '/devocionales',
            },
        ];
    }

    /** @return Collection<int, array{title: string|null, links: Collection<int, array{url: string, title: string}>}>|null */
    public static function lists(string $component): ?Collection
    {
        return match ($component) {
            'Devocionals' => collect([['title' => null, 'links' => self::devotionals()]]),
            'Estudios' => self::studies(),
            'Enseñanzas' => self::series(),
            default => null,
        };
    }

    /** The page title already shows the <h1>, and there must be only one. */
    private static function cleanBody(string $html): string
    {
        return trim(preg_replace('/<h1[^>]*>.*?<\/h1>/is', '', ContentSanitizer::clean($html)) ?? '');
    }

    private static function longDate(mixed $date): ?string
    {
        return $date
            ? ucfirst(Carbon::parse($date)->timezone(config('app.timezone'))->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY'))
            : null;
    }

    /** CSS variables: the stylesheet picks the phone or the full cover, and only that one is downloaded. */
    private static function coverStyle(string $image): string
    {
        $url = fn (string $src): string => 'url("'.addcslashes($src, "\"\\\n\r").'")';

        return '--cover: '.$url($image).'; --cover-phone: '.$url(ImageVariants::path($image, ImageVariants::MEDIUM) ?? $image);
    }

    /**
     * @param  array<string, mixed>  $props
     * @return array<int, array{url: string, label: string}>
     */
    private static function neighbours(array $props): array
    {
        $nav = $props['nav'] ?? $props['series_nav'] ?? null;
        $path = isset($props['series_nav']) ? '/series/' : '/estudio-biblico/';

        return collect(['prev' => 'Anterior', 'next' => 'Siguiente'])
            ->filter(fn (string $label, string $side) => isset($nav[$side]) && ($nav[$side]['visible'] ?? true))
            ->map(fn (string $label, string $side) => ['url' => $path.$nav[$side]['id'], 'label' => $label])
            ->values()
            ->all();
    }

    private static function devotionals(): Collection
    {
        return Devocional::where('is_devocional', Devocional::TYPE_DEVOCIONAL)
            ->where('hidden', false)
            ->whereNull('ensenanza_id')
            ->latest()
            ->select('id', 'is_devocional', 'ensenanza_id')
            ->selectRaw(self::TITLE_EXCERPT)
            ->get()
            ->map(self::link(...));
    }

    private static function studies(): Collection
    {
        $studies = Devocional::where('is_devocional', Devocional::TYPE_ESTUDIO)
            ->where('hidden', false)
            ->select('id', 'is_devocional', 'ensenanza_id', 'categoria')
            ->selectRaw(self::TITLE_EXCERPT)
            ->get();

        return BiblicalOrder::sort($studies)
            ->groupBy('categoria')
            ->map(fn (Collection $book, string $name) => ['title' => $name, 'links' => $book->map(self::link(...))])
            ->values();
    }

    private static function series(): Collection
    {
        return Ensenanza::latest()
            ->with(['devocionales' => fn ($query) => $query
                ->where('is_devocional', Devocional::TYPE_SERIE)
                ->where('hidden', false)
                ->select('id', 'is_devocional', 'ensenanza_id', 'created_at')
                ->selectRaw(self::TITLE_EXCERPT)
                ->oldest()])
            ->get(['id', 'titulo'])
            ->filter(fn (Ensenanza $series) => $series->devocionales->isNotEmpty())
            ->map(fn (Ensenanza $series) => ['title' => $series->titulo, 'links' => $series->devocionales->map(self::link(...))])
            ->values();
    }

    /** @return array{url: string, title: string} */
    private static function link(Devocional $content): array
    {
        return ['url' => $content->publicPath(), 'title' => Seo::heading($content)];
    }
}
