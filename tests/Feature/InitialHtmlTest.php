<?php

namespace Tests\Feature;

use App\Models\Devocional;
use App\Models\Ensenanza;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InitialHtmlTest extends TestCase
{
    use RefreshDatabase;

    /** An almost empty page is reported by search tools as having too little text. */
    private const MIN_WORDS = 80;

    private function content(int $type, string $html, array $extra = []): Devocional
    {
        return Devocional::factory()->create(['is_devocional' => $type, 'contenido' => $html, ...$extra]);
    }

    /** HTML without the JSON that Inertia reads, which also carries the content. */
    private function visibleHtml(string $url): string
    {
        return preg_replace('/ data-page="[^"]*"/', '', $this->get($url)->assertOk()->content());
    }

    private function withoutJavaScript(string $url): string
    {
        preg_match('/<noscript>(.*?)<\/noscript>/s', $this->visibleHtml($url), $match);

        return $match[1] ?? '';
    }

    public function test_content_page_includes_its_text_author_and_date(): void
    {
        $content = $this->content(1, '<h1>La ra&iacute;z</h1><p>Texto <strong>completo</strong>.</p>', [
            'autor' => 'Ana Paz',
            'created_at' => '2026-12-30 08:00:00',
        ]);

        $html = $this->visibleHtml("/devocional/{$content->id}");

        $this->assertStringContainsString('<h1 class="dd-hero__title">LA RAÍZ</h1>', $html);
        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('<p>Texto <strong>completo</strong>.</p>', $html);
        $this->assertStringContainsString('Ana Paz', $html);
        $this->assertStringContainsString('Miércoles, 30 de diciembre de 2026', $html);
    }

    public function test_malicious_content_is_neutralized(): void
    {
        $content = $this->content(1, '<h1>T</h1><p onclick="robar()">Hola</p><script>robar()</script><img src="x" onerror="robar()">', [
            'imagen' => 'https://cdn.example.com/a");}</style><b>.webp',
            'autor' => '<script>robar()</script>',
        ]);

        $html = $this->visibleHtml("/devocional/{$content->id}");

        $this->assertStringContainsString('<p>Hola</p>', $html);
        $this->assertStringNotContainsString('<script>robar()', $html);
        $this->assertStringNotContainsString('onclick="robar', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $this->assertStringNotContainsString('</style><b>', $html);
    }

    public function test_series_episode_links_only_to_visible_neighbours(): void
    {
        $series = Ensenanza::factory()->create();
        [$first, $second, $third] = collect([1, 2, 3])->map(fn (int $day) => $this->content(2, "<h1>S</h1><h2>E{$day}</h2>", [
            'ensenanza_id' => $series->id,
            'created_at' => "2026-12-0{$day} 08:00:00",
            'hidden' => $day === 3,
        ]))->all();

        $html = $this->visibleHtml("/series/{$second->id}");

        $this->assertStringContainsString("href=\"/series/{$first->id}\"", $html);
        $this->assertStringContainsString('<a href="/series" class="dd-back-btn">', $html);
        $this->assertStringNotContainsString("href=\"/series/{$third->id}\"", $html);
    }

    public function test_lists_link_to_every_visible_content_without_javascript(): void
    {
        $series = Ensenanza::factory()->create(['titulo' => 'Procesos']);
        $devotional = $this->content(1, '<h1>La fe</h1>');
        $study = $this->content(3, '<h1>G&eacute;nesis 1:1</h1><h2>El principio</h2>', ['categoria' => 'GÉNESIS']);
        $episode = $this->content(2, '<h1>Serie</h1><h2>Esperar</h2>', ['ensenanza_id' => $series->id]);
        $hidden = [
            $this->content(1, '<h1>Oculto</h1>', ['hidden' => true]),
            $this->content(3, '<h1>Oculto</h1>', ['hidden' => true]),
            $this->content(2, '<h1>Oculto</h1>', ['hidden' => true, 'ensenanza_id' => $series->id]),
        ];

        $pages = [
            '/devocionales' => "<a href=\"/devocional/{$devotional->id}\">LA FE</a>",
            '/estudios' => "<a href=\"/estudio-biblico/{$study->id}\">GÉNESIS 1:1 - EL PRINCIPIO</a>",
            '/series' => "<a href=\"/series/{$episode->id}\">ESPERAR</a>",
        ];

        foreach ($pages as $url => $link) {
            $html = $this->visibleHtml($url);

            $this->assertStringContainsString($link, $html);
            foreach ($hidden as $item) {
                $this->assertStringNotContainsString($item->id, $html);
            }
        }
    }

    public function test_hidden_content_is_not_served_to_visitors(): void
    {
        $content = $this->content(1, '<h1>Oculto</h1><p>Secreto</p>', ['hidden' => true]);

        $this->get("/devocional/{$content->id}")->assertNotFound()->assertDontSee('Secreto');
    }

    public function test_static_pages_include_their_text_and_the_menu_without_javascript(): void
    {
        $pages = [
            '/' => 'Dilo de parte de Dios: devocionales, estudios bíblicos y series cristianas',
            '/about' => 'Dilo de Parte de Dios',
            '/podcast' => 'PodCAF',
            '/recursos' => 'Recursos que transforman tu vida espiritual',
            '/obras' => 'Llamados a servir con amor',
            '/contacto' => '¿Cómo podemos ayudarte?',
            '/content-usage' => 'Términos y Privacidad',
        ];

        foreach ($pages as $url => $heading) {
            $html = $this->withoutJavaScript($url);

            $this->assertStringContainsString("<h1>{$heading}</h1>", $html);
            $this->assertSame(1, substr_count($html, '<h1'), $url);
            $this->assertGreaterThan(self::MIN_WORDS, count(preg_split('/\s+/u', trim(strip_tags($html)))), $url);
            foreach (array_keys($pages) as $target) {
                $this->assertStringContainsString("<a href=\"{$target}\">", $html, "{$url} -> {$target}");
            }
        }
    }

    public function test_content_and_list_pages_link_to_the_static_pages(): void
    {
        $content = $this->content(1, '<h1>FE</h1><p>Texto</p>');

        foreach (["/devocional/{$content->id}", '/devocionales', '/estudios', '/series'] as $url) {
            $this->assertStringContainsString('<a href="/about">', $this->withoutJavaScript($url), $url);
        }
    }

    public function test_private_pages_have_no_initial_html(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('<noscript>', false);
    }
}
