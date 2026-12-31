<?php

namespace App\Support;

use App\Models\Devocional;
use Illuminate\Support\Str;

/** Title, description and structured data that search engines and link previews receive. */
class Seo
{
    private const BRAND = 'Dilo de parte de Dios';

    private const DEFAULT_DESCRIPTION = 'Plataforma de recursos cristianos para conectar con Dios a través de estudios bíblicos, series temáticas y herramientas de crecimiento espiritual.';

    /** Search results cut longer titles. */
    private const TITLE_LIMIT = 60;

    private const DESCRIPTION_LIMIT = 155;

    private const MIN_DESCRIPTION = 70;

    private const SOCIAL_PROFILES = [
        'https://www.youtube.com/@casadevalientes7',
        'https://www.instagram.com/dilodepartededios',
    ];

    /** path => [title, description]. A null description uses the default one. */
    private const PAGES = [
        '/' => ['Dilo de parte de Dios | Devocionales y estudios bíblicos', 'Devocionales, estudios bíblicos y series cristianas para conocer a Dios, comprender su Palabra y crecer en la fe. Lee y escucha gratis.'],
        'devocionales' => ['Devocionales cristianos | Dilo de parte de Dios', 'Lee devocionales cristianos sobre fe, amor, relaciones, propósito y dirección de Dios. Encuentra la palabra que Él tiene para ti hoy.'],
        'estudios' => ['Estudios bíblicos por libro y capítulo | Dilo de parte de Dios', 'Estudios bíblicos libro por libro y capítulo por capítulo, con explicaciones claras y fundamentadas en la Palabra de Dios para crecer en la fe.'],
        'series' => ['Series de enseñanzas bíblicas | Dilo de parte de Dios', 'Enseñanzas basadas en la Palabra de Dios y organizadas en series, para comprender mejor la fe y vivir conforme a la verdad bíblica.'],
        'recursos' => ['Recursos y libros cristianos | Dilo de parte de Dios', 'Libros, cursos y otros recursos cristianos diseñados para que comprendas y vivas la Palabra de Dios a tu ritmo, reunidos en un solo lugar.'],
        'podcast' => ['PodCAF: Cristo, amor y fitness | Dilo de parte de Dios', 'Conoce PodCAF, un podcast en preparación que une la fe en Cristo, el amor de Dios y el cuidado del cuerpo como templo del Espíritu Santo.'],
        'obras' => ['Obras y donaciones | Dilo de parte de Dios', 'Mira nuestras obras de servicio en acción y descubre cómo puedes apoyar con tu donación la labor de Dilo de parte de Dios.'],
        'about' => ['Quiénes somos | Dilo de parte de Dios', 'Conoce la historia, el equipo y la razón de ser de Dilo de parte de Dios, una plataforma cristiana de formación bíblica.'],
        'contacto' => ['Contacto | Dilo de parte de Dios', 'Escríbenos. Estamos disponibles para acompañarte en tu crecimiento espiritual y responder tus preguntas sobre la fe y la Palabra de Dios.'],
        'content-usage' => ['Uso del contenido y privacidad | Dilo de parte de Dios', 'Consulta las condiciones de uso del contenido, los derechos de autor y la política de privacidad de Dilo de parte de Dios.'],
        'login' => ['Iniciar sesión | Dilo de parte de Dios', null],
        'gracias' => ['Gracias por tu donación | Dilo de parte de Dios', null],
        'dashboard' => ['Dashboard | Dilo de parte de Dios', null],
        'devocionales-edit' => ['Editar devocionales | Dilo de parte de Dios', null],
        'devocionalesAgregar' => ['Agregar devocionales | Dilo de parte de Dios', null],
    ];

    /** @return array<string, mixed> */
    public static function page(string $path): array
    {
        [$title, $description] = self::PAGES[$path] ?? [self::BRAND, null];

        return [
            'title' => $title,
            'description' => $description ?? self::DEFAULT_DESCRIPTION,
            'type' => 'website',
            'schema' => $path === '/' ? [self::organization(), self::website()] : [],
        ];
    }

    /** @return array<string, mixed> */
    public static function content(Devocional $content): array
    {
        $path = $content->publicPath();
        $heading = self::heading($content);
        $description = self::description((string) $content->contenido);

        return [
            'title' => self::title($content, $heading),
            'description' => $description,
            'image' => $content->imagen ?: null,
            'type' => 'article',
            'schema' => [
                self::article($content, $heading, $description, url($path)),
                self::breadcrumbs($content, $heading, url($path)),
            ],
        ];
    }

    /**
     * Studies and series keep the passage or series name in <h1> and the real title in <h2>;
     * devotionals only have <h1>.
     */
    public static function heading(Devocional $content): string
    {
        $h1 = self::firstHeading('h1', (string) $content->contenido);
        $h2 = self::firstHeading('h2', (string) $content->contenido);

        $heading = match ($content->section()) {
            'estudio-biblico' => implode(' - ', array_filter([$h1, $h2])),
            'series' => $h2 ?: $h1,
            default => $h1 ?: $h2,
        };

        // Content titles are always shown in capitals
        return $heading === '' ? self::BRAND : mb_strtoupper($heading);
    }

    public static function firstHeading(string $tag, string $html): string
    {
        preg_match_all("/<{$tag}[^>]*>(.*?)<\/{$tag}>/is", $html, $matches);

        return collect($matches[1])->map(self::plainText(...))->first(fn ($text) => $text !== '') ?? '';
    }

    /** The section is dropped when it does not fit; the heading is never cut. */
    private static function title(Devocional $content, string $heading): string
    {
        $title = $heading.' | '.self::sectionLabel($content);

        return mb_strlen($title) <= self::TITLE_LIMIT ? $title : $heading;
    }

    private static function sectionLabel(Devocional $content): string
    {
        if ($content->section() !== 'series') {
            return $content->section() === 'estudio-biblico' ? 'Estudio bíblico' : 'Devocional';
        }

        $series = trim((string) ($content->ensenanza?->titulo ?: $content->categoria));

        return Str::startsWith(Str::lower($series), 'serie') ? $series : trim("Serie {$series}");
    }

    private static function description(string $html): string
    {
        // Main headings are already in the title
        $text = self::plainText(preg_replace('/<h([12])[^>]*>.*?<\/h\1>/is', ' ', $html) ?? '');

        return mb_strlen($text) >= self::MIN_DESCRIPTION
            ? Str::limit($text, self::DESCRIPTION_LIMIT, '…', preserveWords: true)
            : self::DEFAULT_DESCRIPTION;
    }

    private static function plainText(string $html): string
    {
        // The space keeps the words of adjacent blocks apart; inline tags such as <strong> need none
        $spaced = preg_replace('/<\/?(?:p|div|h[1-6]|li|ul|ol|br|hr|blockquote|table|tr|td|th)\b/i', ' $0', $html) ?? $html;
        $text = html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', $text) ?? '');
    }

    /** @return array<string, mixed> */
    private static function article(Devocional $content, string $heading, string $description, string $url): array
    {
        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'Article',
            'headline' => $heading,
            'description' => $description,
            'image' => $content->imagen ?: null,
            'datePublished' => $content->created_at?->toAtomString(),
            // Scheduled content is last edited before its publication date
            'dateModified' => $content->updated_at?->max($content->created_at)->toAtomString(),
            'author' => $content->autor ? ['@type' => 'Person', 'name' => $content->autor] : self::publisher(),
            'publisher' => self::publisher(),
            'mainEntityOfPage' => $url,
            'inLanguage' => 'es',
        ]);
    }

    /** @return array<string, mixed> */
    private static function breadcrumbs(Devocional $content, string $heading, string $url): array
    {
        [$name, $listPath] = match ($content->section()) {
            'estudio-biblico' => ['Estudios bíblicos', '/estudios'],
            'series' => ['Series', '/series'],
            default => ['Devocionales', '/devocionales'],
        };
        $steps = [['Inicio', url('/')], [$name, url($listPath)], [$heading, $url]];

        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($step, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $step[0],
                'item' => $step[1],
            ], $steps, array_keys($steps)),
        ];
    }

    /** @return array<string, mixed> */
    private static function publisher(): array
    {
        return [
            '@type' => 'Organization',
            'name' => self::BRAND,
            'url' => url('/'),
            'logo' => ['@type' => 'ImageObject', 'url' => asset('icon-512.png')],
        ];
    }

    /** @return array<string, mixed> */
    private static function organization(): array
    {
        return ['@context' => 'https://schema.org', ...self::publisher(), 'sameAs' => self::SOCIAL_PROFILES];
    }

    /** @return array<string, mixed> */
    private static function website(): array
    {
        return ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => self::BRAND, 'url' => url('/'), 'inLanguage' => 'es'];
    }
}
