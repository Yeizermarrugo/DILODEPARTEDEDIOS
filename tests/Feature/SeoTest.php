<?php

namespace Tests\Feature;

use App\Jobs\TrackDevocionalView;
use App\Models\Devocional;
use App\Models\Ensenanza;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Stevebauman\Location\Facades\Location;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private const BODY = '<p>La gracia de Dios nos sostiene cada d&iacute;a.</p><p>&nbsp;</p><p>Por eso podemos <strong>confiar</strong>, en &Eacute;l aun cuando todo parece perdido y no vemos la salida.</p>';

    private function content(int $type, string $headings, array $extra = []): Devocional
    {
        return Devocional::factory()->create(['is_devocional' => $type, 'contenido' => $headings.self::BODY, ...$extra]);
    }

    private function title(string $html): string
    {
        preg_match('/<title inertia>(.*?)<\/title>/s', $html, $match);

        return html_entity_decode($match[1] ?? '', ENT_QUOTES);
    }

    /** @return array<int, array<string, mixed>> */
    private function schemas(string $html): array
    {
        preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $html, $matches);

        return array_map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR), $matches[1]);
    }

    public function test_each_content_has_its_own_title(): void
    {
        $series = Ensenanza::factory()->create(['titulo' => 'Procesos']);
        $devotional = $this->content(1, '<h1>&nbsp;</h1><h1>LA RA&Iacute;Z QUE&nbsp;DEBES CAMBIAR</h1>');
        $study = $this->content(3, '<h1>SALMO 5:1-3</h1><h2><strong>SEIS FORMAS</strong></h2>');
        $episode = $this->content(2, '<h1>SERIE: PROCESOS</h1><h2>LA FE</h2>', ['ensenanza_id' => $series->id]);

        $this->assertSame('LA RAÍZ QUE DEBES CAMBIAR | Devocional', $this->title($this->get("/devocional/{$devotional->id}")->assertOk()->content()));
        $this->assertSame('SALMO 5:1-3 - SEIS FORMAS | Estudio bíblico', $this->title($this->get("/estudio-biblico/{$study->id}")->assertOk()->content()));
        $this->assertSame('LA FE | Serie Procesos', $this->title($this->get("/series/{$episode->id}")->assertOk()->content()));
    }

    public function test_content_titles_are_always_in_capitals(): void
    {
        $content = $this->content(1, '<h1>La ra&iacute;z que debes cambiar</h1>');

        $this->assertSame('LA RAÍZ QUE DEBES CAMBIAR | Devocional', $this->title($this->get("/devocional/{$content->id}")->content()));
    }

    public function test_long_titles_drop_the_section_but_keep_the_whole_heading(): void
    {
        $heading = 'CUANDO DIOS GUARDA SILENCIO TAMBIÉN ESTÁ OBRANDO EN TI';
        $content = $this->content(1, "<h1>{$heading}</h1>");

        $this->assertSame($heading, $this->title($this->get("/devocional/{$content->id}")->content()));
    }

    public function test_article_data_includes_the_modified_date_never_before_publication(): void
    {
        $edited = $this->content(1, '<h1>FE</h1>', ['created_at' => '2026-01-01 08:00:00']);
        $scheduled = $this->content(1, '<h1>FE</h1>', ['created_at' => '2026-03-01 08:00:00']);
        Devocional::whereKey([$edited->id, $scheduled->id])->toBase()->update(['updated_at' => '2026-02-01 08:00:00']);

        $dates = fn (Devocional $content): array => array_map(
            fn (string $key) => substr($this->schemas($this->get("/devocional/{$content->id}")->content())[0][$key], 0, 10),
            ['datePublished', 'dateModified'],
        );

        $this->assertSame(['2026-01-01', '2026-02-01'], $dates($edited));
        $this->assertSame(['2026-03-01', '2026-03-01'], $dates($scheduled));
    }

    public function test_description_is_clean_text_without_the_heading(): void
    {
        $content = $this->content(1, '<h1>T&Iacute;TULO</h1>');

        $meta = $this->get("/devocional/{$content->id}")->viewData('page')['props']['meta'];

        $this->assertStringStartsWith('La gracia de Dios nos sostiene cada día. Por eso podemos confiar, en Él', $meta['description']);
        $this->assertLessThanOrEqual(156, mb_strlen($meta['description']));
    }

    public function test_content_without_headings_or_text_falls_back_to_defaults(): void
    {
        $content = Devocional::factory()->create(['contenido' => '<p>Corto</p>', 'imagen' => null, 'autor' => '']);

        $html = $this->get("/devocional/{$content->id}")->assertOk()->content();

        $this->assertSame('Dilo de parte de Dios | Devocional', $this->title($html));
        $this->assertStringContainsString('Plataforma de recursos cristianos', $html);
        $this->assertStringContainsString('assets/img/og-', $html);
        $this->assertSame('Organization', $this->schemas($html)[0]['author']['@type']);
    }

    public function test_article_and_breadcrumb_data_are_valid_and_cannot_close_the_script(): void
    {
        $content = $this->content(1, '<h1>Fe &lt;/script&gt;&lt;script&gt;alert(1)&lt;/script&gt;</h1>', ['autor' => 'Diana López']);

        $html = $this->get("/devocional/{$content->id}")->content();
        [$article, $breadcrumbs] = $this->schemas($html);

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertSame(['Article', 'Diana López'], [$article['@type'], $article['author']['name']]);
        $this->assertSame(url("/devocional/{$content->id}"), $article['mainEntityOfPage']);
        $this->assertSame(['Inicio', 'Devocionales'], array_slice(array_column($breadcrumbs['itemListElement'], 'name'), 0, 2));
    }

    public function test_content_opened_from_another_section_redirects_to_its_own_address(): void
    {
        $study = $this->content(3, '<h1>SALMO 1</h1>');
        $episode = $this->content(2, '<h1>SERIE</h1>');
        $devotional = $this->content(1, '<h1>FE</h1>');
        $hidden = $this->content(3, '<h1>OCULTO</h1>', ['hidden' => true]);

        $this->get("/devocional/{$study->id}")->assertStatus(301)->assertRedirect("/estudio-biblico/{$study->id}");
        $this->get("/series/{$study->id}")->assertStatus(301)->assertRedirect("/estudio-biblico/{$study->id}");
        $this->get("/devocional/{$episode->id}")->assertStatus(301)->assertRedirect("/series/{$episode->id}");
        $this->get("/estudio-biblico/{$devotional->id}")->assertStatus(301)->assertRedirect("/devocional/{$devotional->id}");
        $this->get("/devocional/{$hidden->id}")->assertNotFound();
    }

    public function test_public_pages_have_unique_titles_and_descriptions_in_spanish(): void
    {
        $paths = ['/', '/about', '/devocionales', '/series', '/estudios', '/recursos', '/podcast', '/obras', '/contacto', '/content-usage'];
        $metas = array_map(fn ($path) => $this->get($path)->assertOk()->assertSee('<html lang="es"', false)
            ->assertDontSee('name="robots"', false)->viewData('page')['props']['meta'], $paths);

        $this->assertCount(count($paths), array_unique(array_column($metas, 'title')));
        $this->assertCount(count($paths), array_unique(array_column($metas, 'description')));
        foreach ($metas as $meta) {
            $this->assertLessThanOrEqual(65, mb_strlen($meta['title']), $meta['title']);
            $this->assertLessThanOrEqual(160, mb_strlen($meta['description']), $meta['title']);
        }
        $this->assertSame(['Organization', 'WebSite'], array_column($this->schemas($this->get('/')->content()), '@type'));
    }

    public function test_private_pages_ask_not_to_be_indexed(): void
    {
        $this->get('/login')->assertSee('<meta name="robots" content="noindex">', false);
    }

    public function test_sitemap_lists_contact_and_counters_do_not_change_the_modified_date(): void
    {
        $content = $this->content(1, '<h1>FE</h1>');
        Devocional::whereKey($content->id)->toBase()->update(['updated_at' => '2026-01-01 00:00:00']);

        $this->postJson("/api/share/devocional/{$content->id}")->assertOk();
        Location::shouldReceive('get')->andReturnFalse();
        TrackDevocionalView::dispatchSync($content->id, '127.0.0.0', 'Chrome', 'Linux', true);

        $content->refresh();
        $this->assertSame([1, 1], [(int) $content->shares_count, (int) $content->views_count]);
        $this->assertSame('2026-01-01', $content->updated_at->toDateString());
        Cache::flush();
        $this->get('/sitemap.xml')->assertSee(url('/contacto'))->assertSee('2026-01-01T');
    }

    public function test_content_preloads_a_cover_without_smaller_versions(): void
    {
        $image = 'https://cdn.example.com/imagenes/portada.png';
        $content = $this->content(1, '<h1>PORTADA</h1>', ['imagen' => $image]);

        $this->get("/devocional/{$content->id}")
            ->assertOk()
            ->assertSee('<link rel="preload" as="image" href="'.$image.'" fetchpriority="high">', false);
    }

    public function test_content_without_cover_does_not_preload_an_image(): void
    {
        $content = $this->content(1, '<h1>SIN PORTADA</h1>', ['imagen' => null]);

        $this->get("/devocional/{$content->id}")->assertOk()->assertDontSee('rel="preload" as="image"', false);
    }

    public function test_contact_page_preloads_the_fonts_of_its_hero(): void
    {
        $html = $this->get('/contacto')->assertOk()->content();

        $this->assertSame(3, substr_count($html, 'rel="preload" as="font"'));
        $this->assertStringNotContainsString('rel="preload" as="font"', $this->get('/about')->content());
    }
}
