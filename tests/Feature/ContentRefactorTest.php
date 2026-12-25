<?php

namespace Tests\Feature;

use App\Models\Devocional;
use App\Models\DevocionalCategory;
use App\Models\User;
use App\Support\AccentInsensitive;
use App\Support\BiblicalOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ContentRefactorTest extends TestCase
{
    use RefreshDatabase;

    private function content(string $category, string $reference, array $extra = []): Devocional
    {
        DevocionalCategory::firstOrCreate(['name' => $category]);

        return Devocional::factory()->create([
            'categoria' => $category,
            'contenido' => "<h1>Estudio {$reference}</h1>",
            'is_devocional' => Devocional::TYPE_ESTUDIO,
            'hidden' => false,
            ...$extra,
        ]);
    }

    public function test_studies_follow_book_chapter_and_verse_order(): void
    {
        $john = $this->content('JUAN', '3:16');
        $laterVerse = $this->content('SALMOS', '23:4');
        $laterChapter = $this->content('SALMOS', '100:1');
        $unknown = $this->content('OTRO', '1:1');
        $first = $this->content('SALMOS', '23:1');

        $ids = array_column($this->getJson('/estudiosbiblicos')->assertOk()->json(), 'id');

        $this->assertSame([$first->id, $laterVerse->id, $laterChapter->id, $john->id, $unknown->id], $ids);
    }

    public function test_study_navigation_crosses_books_and_skips_hidden_studies(): void
    {
        $psalm = $this->content('SALMOS', '23:1');
        $this->content('SALMOS', '24:1', ['hidden' => true]);
        $john = $this->content('JUAN', '3:16');

        $nav = BiblicalOrder::navigation($psalm->id, 'SALMOS');

        $this->assertNull($nav['prev']);
        $this->assertSame(['id' => $john->id, 'categoria' => 'JUAN', 'crosses_book' => true], $nav['next']);
        $this->assertSame([1, 1], [$nav['position_in_book'], $nav['total_in_book']]);
    }

    public function test_lists_sort_the_same_way_in_search_and_category(): void
    {
        $type = ['is_devocional' => Devocional::TYPE_DEVOCIONAL];
        $seen = $this->content('Fe', '1', [...$type, 'created_at' => now()->subDay()]);
        $recent = $this->content('Fe', '2', [...$type, 'created_at' => now()]);
        $seen->forceFill(['views_count' => 9, 'shares_count' => 9])->save();
        $this->content('Fe', '3', [...$type, 'hidden' => true]);

        foreach (['/devocionales-search', '/devocionales/categoria/Fe'] as $url) {
            foreach (['latest' => $recent, 'views' => $seen, 'shares' => $seen] as $sort => $first) {
                $list = $this->getJson("{$url}?sort={$sort}")->assertOk()->json('devocionales.data');
                $this->assertSame($first->id, $list[0]['id'], "{$url} {$sort}");
                $this->assertCount(2, $list);
            }
        }
    }

    public function test_a_new_category_needs_a_description_when_creating_and_updating(): void
    {
        Queue::fake();
        $this->actingAs(User::factory()->admin()->create());
        $existing = $this->content('Fe', '1');
        $data = ['contenido' => '<p>Hola</p>', 'categoria' => 'Nueva', 'autor' => 'Autor', 'is_devocional' => 1];

        $this->postJson('/devocionalesadd', $data)->assertJsonValidationErrors('category_description');
        $this->putJson("/devocionales/{$existing->id}", $data)->assertJsonValidationErrors('category_description');

        $this->postJson('/devocionalesadd', [...$data, 'category_description' => 'Texto'])->assertCreated();
        $this->assertDatabaseHas('devocional_categories', ['name' => 'Nueva', 'description' => 'Texto']);
        $this->putJson("/devocionales/{$existing->id}", $data)->assertOk();
    }

    public function test_the_team_ip_is_read_from_configuration(): void
    {
        Bus::fake();
        config(['services.analytics.work_ips' => '10.0.0.9,127.0.0.1']);
        $study = $this->content('JUAN', '3:16');

        $this->postJson("/devocionales/{$study->id}/view")->assertJson(['is_work_log' => true, 'ip_stored' => '127.0.0.1']);
    }

    public function test_admin_search_pattern_matches_html_entities_and_escapes_symbols(): void
    {
        $this->assertMatchesRegularExpression('/'.AccentInsensitive::regexp('cancion').'/u', 'canci&oacute;n');
        $this->assertSame('\?', AccentInsensitive::regexp('?'));
    }
}
